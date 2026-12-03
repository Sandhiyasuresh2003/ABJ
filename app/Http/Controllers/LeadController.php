<?php

namespace App\Http\Controllers;

use App\Http\Requests\Leads\FollowupRequest;
use App\Http\Requests\Leads\LeadFilterRequest;
use App\Http\Requests\Leads\SaveLeadRequest;
use App\Models\Employee;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadAudit;
use App\Models\LeadFollowup;
use App\Models\LeadSiteVisitTask;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\Leads\LeadActions;
use App\Services\Leads\LeadData;
use App\Services\Leads\LeadQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeadController extends Controller
{
    public function dashboard(Request $request)
    {
        Gate::authorize('viewAny', Lead::class);
        $base = Lead::visibleTo($request->user());
        LeadActions::audit($request->user(), 'dashboard_viewed');

        $currentMonth = Carbon::now(config('app.timezone'))->startOfMonth();
        $months = collect(range(5, 0))->map(fn (int $monthsAgo) => $currentMonth->copy()->subMonths($monthsAgo));
        $siteVisitCounts = $this->monthlyCounts(
            SiteVisit::query()->whereHas('lead', fn (Builder $query) => $query->visibleTo($request->user())),
            'visit_date',
            $months
        );
        $bookingCounts = $this->monthlyCounts((clone $base), 'booked_at', $months);
        $monthlyActivity = $months->values()->map(fn (Carbon $month, int $index) => [
            'label' => $month->format('M Y'),
            'site_visits' => (int) ($siteVisitCounts->{'month_'.$index} ?? 0),
            'booked_clients' => (int) ($bookingCounts->{'month_'.$index} ?? 0),
        ]);
        $siteVisitsTotal = (int) $monthlyActivity->sum('site_visits');
        $bookedClientsTotal = (int) $monthlyActivity->sum('booked_clients');
        $chartMax = max(1, (int) $monthlyActivity->max(fn (array $month) => max($month['site_visits'], $month['booked_clients'])));

        return view('leads.dashboard', [
            'total' => (clone $base)->count(),
            'wanted' => (clone $base)->where('status', 'Active')->count(),
            'unwanted' => (clone $base)->where('status', 'Inactive')->count(),
            'recent' => (clone $base)->with(['employee', 'lastFollowup'])->latest()->limit(5)->get(),
            'monthlyActivity' => $monthlyActivity,
            'siteVisitsTotal' => $siteVisitsTotal,
            'bookedClientsTotal' => $bookedClientsTotal,
            'chartMax' => $chartMax,
        ]);
    }

    private function monthlyCounts(Builder $query, string $column, Collection $months): object
    {
        $selects = [];
        $bindings = [];

        foreach ($months as $index => $month) {
            $nextMonth = $month->copy()->addMonth();
            $selects[] = "SUM(CASE WHEN {$column} >= ? AND {$column} < ? THEN 1 ELSE 0 END) AS month_{$index}";
            $bindings[] = $month->toDateString();
            $bindings[] = $nextMonth->toDateString();
        }

        return $query
            ->where($column, '>=', $months->first()->toDateString())
            ->where($column, '<', $months->last()->copy()->addMonth()->toDateString())
            ->selectRaw(implode(', ', $selects), $bindings)
            ->first();
    }

    public function index(LeadFilterRequest $request, LeadQuery $query)
    {
        $filters = $request->validated();
        LeadActions::audit($request->user(), 'list_viewed');

        return view('leads.index', [
            'leads' => $query->build($request->user(), $filters)->paginate(10)->withQueryString(),
            'filters' => $filters,
            'nextFollowups' => $query->build($request->user(), $filters)
                ->whereHas('followups', fn (Builder $followup) => $followup->whereNotNull('next_followup_at'))
                ->with(['employee', 'lastFollowup'])
                ->get()
                ->filter(fn (Lead $lead) => $lead->lastFollowup?->next_followup_at)
                ->sortBy(fn (Lead $lead) => $lead->lastFollowup->next_followup_at)
                ->take(100)
                ->values(),
        ]);
    }

    public function bulkDestroy(Request $request)
    {
        Gate::authorize('bulkDelete', Lead::class);
        $data = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1', 'max:100'],
            'lead_ids.*' => ['required', 'integer', 'distinct', 'exists:leads,id'],
        ]);
        $leadIds = array_map('intval', $data['lead_ids']);

        DB::transaction(function () use ($leadIds, $request) {
            $leads = Lead::query()
                ->whereIn('id', $leadIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($leads->count() !== count($leadIds)) {
                throw ValidationException::withMessages(['lead_ids' => 'One or more selected leads no longer exist.']);
            }

            LeadFollowup::query()->whereIn('lead_id', $leadIds)->delete();
            LeadAssignment::query()->whereIn('lead_id', $leadIds)->delete();
            SiteVisit::query()->whereIn('lead_id', $leadIds)->delete();
            LeadSiteVisitTask::query()->whereIn('lead_id', $leadIds)->delete();
            LeadAudit::query()->whereIn('lead_id', $leadIds)->delete();
            Lead::query()->whereIn('id', $leadIds)->delete();

            LeadActions::audit($request->user(), 'bulk_deleted', null, ['lead_ids' => $leadIds]);
        }, 3);

        return redirect()->route('leads.index')
            ->with('success', count($leadIds).' leads and their related history were permanently deleted.');
    }

    public function completedSiteVisits(Request $request)
    {
        Gate::authorize('viewAny', Lead::class);

        $tasks = LeadSiteVisitTask::query()
            ->with(['lead.employee', 'employee', 'teamLeader', 'completer'])
            ->whereIn('status', ['success', 'failed'])
            ->when($request->user()->role === 'employee', function (Builder $query) use ($request) {
                $employeeIds = Employee::query()
                    ->where('email', $request->user()->email)
                    ->where('employment_status', 'Active')
                    ->select('id');
                $query->whereIn('employee_id', $employeeIds);
            })
            ->latest('completed_at')
            ->latest('id')
            ->paginate(20, ['*'], 'task_page');

        $manualVisits = SiteVisit::query()
            ->with(['lead.employee', 'creator'])
            ->whereHas('lead', fn (Builder $query) => $query->visibleTo($request->user()))
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('lead_site_visit_tasks')
                    ->whereColumn('lead_site_visit_tasks.lead_id', 'site_visits.lead_id')
                    ->whereColumn('lead_site_visit_tasks.visit_date', 'site_visits.visit_date')
                    ->where('lead_site_visit_tasks.status', 'success');
            })
            ->latest('visit_date')
            ->latest('id')
            ->paginate(20, ['*'], 'manual_page');

        $assignedTasks = LeadSiteVisitTask::query()
            ->with(['lead.employee', 'employee', 'teamLeader', 'requester'])
            ->where('status', 'assigned')
            ->when($request->user()->role === 'employee', function (Builder $query) use ($request) {
                $employeeIds = Employee::query()
                    ->where('email', $request->user()->email)
                    ->where('employment_status', 'Active')
                    ->select('id');
                $query->whereIn('employee_id', $employeeIds);
            })
            ->when($request->user()->role === 'team_leader', fn (Builder $query) => $query->where('assigned_to', $request->user()->id))
            ->orderBy('visit_date')
            ->paginate(20, ['*'], 'assigned_page');

        LeadActions::audit($request->user(), 'completed_site_visits_viewed');

        return view('leads.completed-site-visits', [
            'tasks' => $tasks,
            'manualVisits' => $manualVisits,
            'assignedTasks' => $assignedTasks,
        ]);
    }

    public function tlUpdates(Request $request)
    {
        abort_unless($request->user()->role === 'employee', 403);
        Gate::authorize('viewAny', Lead::class);
        LeadActions::audit($request->user(), 'tl_updates_viewed');

        $audits = LeadAudit::query()
            ->whereIn('lead_id', Lead::visibleTo($request->user())->select('id'))
            ->whereIn('event', ['updated', 'status_changed', 'assigned', 'site_visit_success', 'site_visit_failed'])
            ->whereNotNull('metadata->changes')
            ->whereHas('actor', fn ($query) => $query->where('role', 'team_leader'))
            ->with(['actor', 'lead.employee'])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('leads.tl-updates', compact('audits'));
    }

    public function create()
    {
        Gate::authorize('create', Lead::class);

        return view('leads.form', ['lead' => new Lead, 'editing' => false]);
    }

    public function store(SaveLeadRequest $request, LeadActions $actions)
    {
        $data = $request->safe()->only(array_keys(LeadData::rules()));
        if ($request->user()->role === 'employee') {
            $employee = Employee::query()
                ->where('email', $request->user()->email)
                ->where('employment_status', 'Active')
                ->first();
            if (! $employee) {
                throw ValidationException::withMessages([
                    'employee' => 'An active employee profile is required to create a lead.',
                ]);
            }
            $data['assigned_to'] = $employee->id;
        }

        try {
            $lead = $actions->create($request->user(), $data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['mobile_number' => 'This mobile number already belongs to a lead.']);
        }

        return redirect()->route('leads.show', $lead)->with('success', 'Lead created.');
    }

    public function show(Request $request, Lead $lead)
    {
        Gate::authorize('view', $lead);
        LeadActions::audit($request->user(), 'viewed', $lead);
        $employee = $request->user()->role === 'employee'
            ? Employee::query()->where('email', $request->user()->email)->where('employment_status', 'Active')->first()
            : null;
        $siteVisitTasks = $lead->siteVisitTasks()->with(['employee', 'teamLeader', 'requester', 'completer']);
        if ($request->user()->role === 'employee') {
            $siteVisitTasks->where('employee_id', $employee?->id ?? 0);
        } elseif ($request->user()->role === 'team_leader') {
            $siteVisitTasks->where('assigned_to', $request->user()->id);
        }
        $activeSiteVisitTask = (clone $siteVisitTasks)
            ->where('status', 'assigned')
            ->latest('id')
            ->first();

        return view('leads.show', [
            'lead' => $lead->load(['employee', 'creator', 'lastFollowup', 'bookedBy']),
            'followups' => $lead->followups()->with('creator')->orderBy('followup_at')->orderBy('id')->paginate(15, ['*'], 'followup_page')->withQueryString(),
            'siteVisits' => $lead->siteVisits()->with('creator')->orderByDesc('visit_date')->orderByDesc('id')->paginate(10, ['*'], 'site_visit_page')->withQueryString(),
            'siteVisitTasks' => $siteVisitTasks->latest('id')->paginate(10, ['*'], 'site_visit_task_page')->withQueryString(),
            'activeSiteVisitTask' => $activeSiteVisitTask,
            'teamLeaders' => $request->user()->role === 'employee'
                ? User::query()->where('role', 'team_leader')
                    ->whereIn('email', Employee::query()->where('employment_status', 'Active')->select('email'))
                    ->orderBy('name')
                    ->get()
                : collect(),
            'assignments' => $lead->assignments()->with(['previousEmployee', 'newEmployee', 'actor'])->latest('id')->paginate(10, ['*'], 'assignment_page')->withQueryString(),
            'audits' => $lead->audits()->with('actor')->latest('id')->paginate(10, ['*'], 'audit_page')->withQueryString(),
        ]);
    }

    public function followupHistory(Request $request, Lead $lead)
    {
        Gate::authorize('view', $lead);
        LeadActions::audit($request->user(), 'followups_viewed', $lead);

        return view('leads.followups.index', [
            'lead' => $lead->load('employee'),
            'requirementEntries' => LeadData::datedRequirementEntries($lead->requirement ?? ''),
            'followups' => $lead->followups()->with('creator')->latest('followup_at')->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function edit(Lead $lead)
    {
        Gate::authorize('update', $lead);

        return view('leads.form', ['lead' => $lead, 'editing' => true]);
    }

    public function update(SaveLeadRequest $request, Lead $lead)
    {
        try {
            DB::transaction(function () use ($request, $lead) {
                $locked = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('update', $locked);
                $data = $request->safe()->only($request->user()->role === 'employee' ? ['lead_name', 'location', 'requirement', 'project_category'] : array_keys(LeadData::rules()));
                if (isset($data['mobile_number'])) {
                    $data['normalized_mobile'] = $data['mobile_number'];
                }
                $changes = [];
                foreach ($data as $field => $value) {
                    if ($field === 'normalized_mobile') {
                        continue;
                    }
                    $previous = $locked->getAttribute($field);
                    if ((string) ($previous ?? '') === (string) ($value ?? '')) {
                        continue;
                    }
                    $changes[$field] = [
                        'from' => $field === 'mobile_number' ? $this->maskMobile((string) $previous) : ($previous ?? ''),
                        'to' => $field === 'mobile_number' ? $this->maskMobile((string) $value) : ($value ?? ''),
                    ];
                }
                $locked->update($data);
                if ($changes) {
                    LeadActions::audit($request->user(), 'updated', $locked, [
                        'fields' => array_keys($changes),
                        'changes' => $changes,
                    ]);
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['mobile_number' => 'This mobile number already belongs to a lead.']);
        }

        return redirect()->route('leads.show', $lead)->with('success', 'Lead updated.');
    }

    public function assignment(Lead $lead)
    {
        Gate::authorize('assign', $lead);
        LeadActions::audit(request()->user(), 'assignment_viewed', $lead);

        return view('leads.assign', ['lead' => $lead->load('employee'), 'employees' => LeadData::eligibleEmployees()->orderBy('name')->get()]);
    }

    public function assign(Request $request, Lead $lead, LeadActions $actions)
    {
        Gate::authorize('assign', $lead);
        $data = $request->validate(['assigned_to' => LeadData::assignmentRules(), 'reason' => ['nullable', 'string', 'max:1000']]);
        $actions->assign($request->user(), $lead, isset($data['assigned_to']) ? (int) $data['assigned_to'] : null, $data['reason'] ?? null);

        return redirect()->route('leads.show', $lead)->with('success', 'Assignment saved.');
    }

    public function status(Request $request, Lead $lead)
    {
        Gate::authorize('status', $lead);
        $data = $request->validate(['status' => ['required', Rule::in(['Active', 'Inactive'])], 'reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $lead, $data) {
            $locked = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('status', $locked);
            $previous = $locked->status;
            if ($previous === $data['status']) {
                return;
            }
            $locked->update(['status' => $data['status']]);
            LeadActions::audit($request->user(), 'status_changed', $locked, [
                'from' => $previous,
                'to' => $data['status'],
                'reason' => $data['reason'],
                'changes' => ['status' => ['from' => $previous, 'to' => $data['status']]],
            ]);
        }, 3);

        return redirect()->route('leads.show', $lead)->with('success', 'Lead status saved.');
    }

    public function followup(Lead $lead)
    {
        Gate::authorize('followup', $lead);

        return view('leads.followup', compact('lead'));
    }

    public function quickFollowup(Request $request, Lead $lead)
    {
        Gate::authorize('followup', $lead);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(LeadFollowup::OUTCOMES)],
            'remarks' => ['nullable', 'string', 'max:3000'],
            'next_followup_at' => [
                'nullable',
                Rule::requiredIf(fn () => in_array($request->input('outcome'), LeadFollowup::NEXT_FOLLOWUP_OUTCOMES, true)),
                'prohibited_unless:outcome,RNR,Busy,Another Call',
                'date',
                'after:now',
            ],
        ]);

        DB::transaction(function () use ($request, $lead, $data) {
            $locked = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('followup', $locked);
            $followup = $locked->followups()->create([
                'outcome' => $data['outcome'],
                'remarks' => $data['remarks'] ?? null,
                'followup_at' => now(),
                'next_followup_at' => $data['next_followup_at'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            LeadActions::audit($request->user(), 'followup_added', $locked, [
                'followup_id' => $followup->id,
                'outcome' => $followup->outcome,
            ]);
        }, 3);

        return redirect()->route('leads.index')->with('success', 'Next follow-up date saved.');
    }

    public function storeFollowup(FollowupRequest $request, Lead $lead)
    {
        DB::transaction(function () use ($request, $lead) {
            $locked = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('followup', $locked);
            $followup = $locked->followups()->create(array_merge($request->safe()->only(['outcome', 'remarks', 'followup_at', 'next_followup_at']), ['created_by' => $request->user()->id]));
            LeadActions::audit($request->user(), 'followup_added', $locked, ['followup_id' => $followup->id, 'outcome' => $followup->outcome]);
        }, 3);

        return redirect()->route('leads.show', $lead)->with('success', 'Follow-up added to history.');
    }

    public function export(LeadFilterRequest $request, LeadQuery $query)
    {
        Gate::authorize('export', Lead::class);
        $filters = $request->validated();
        $count = $query->build($request->user(), $filters)->count();
        abort_if($count > 10000, 422, 'Narrow the filters to export at most 10,000 leads.');
        LeadActions::audit($request->user(), 'exported', null, ['count' => $count]);

        return response()->streamDownload(function () use ($request, $query, $filters) {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['Lead Name', 'Mobile Number', 'Project Category', 'Location', 'Requirement', 'Assigned Employee', 'Status'], ',', '"', '');
            foreach ($query->build($request->user(), $filters)->lazy(200) as $lead) {
                fputcsv($output, array_map([LeadData::class, 'safeCsv'], [(string) ($lead->lead_name ?? ''), $lead->displayMobile($request->user()), $lead->project_category, $lead->location, $lead->requirement, $lead->employee?->name ?? '', $lead->status]), ',', '"', '');
            }
            fclose($output);
        }, 'abj-leads.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function maskMobile(string $mobile): string
    {
        $normalized = LeadData::normalizePhone($mobile);

        return str_repeat('*', max(0, strlen($normalized) - 4)).substr($normalized, -4);
    }
}
