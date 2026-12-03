<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Lead;
use App\Models\LeadSiteVisitTask;
use App\Services\Leads\LeadActions;
use App\Services\Leads\LeadData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeadSiteVisitTaskController extends Controller
{
    public function create(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['employee', 'owner', 'admin', 'team_leader'], true), 403);

        return view('leads.site-visits.create');
    }

    public function storeByMobile(Request $request)
    {
        abort_unless($request->user()->role === 'employee', 403);
        $data = $request->validate([
            'mobile_number' => ['required', 'string', 'max:25'],
            'visit_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);

        $normalizedMobile = LeadData::normalizePhone($data['mobile_number']);
        $employee = Employee::query()
            ->where('email', $request->user()->email)
            ->where('employment_status', 'Active')
            ->firstOrFail();
        $lead = Lead::query()
            ->where('normalized_mobile', $normalizedMobile)
            ->where('assigned_to', $employee->id)
            ->first();

        throw_if(! $lead, ValidationException::withMessages([
            'mobile_number' => 'No lead assigned to you was found with this mobile number.',
        ]));

        $teamLeader = \App\Models\User::query()
            ->where('role', 'team_leader')
            ->whereIn('email', Employee::query()->where('employment_status', 'Active')->select('email'))
            ->orderBy('name')
            ->first();

        throw_if(! $teamLeader, ValidationException::withMessages([
            'mobile_number' => 'No active Team Leader is available.',
        ]));

        if ($lead->siteVisitTasks()->where('status', 'assigned')->exists()) {
            throw ValidationException::withMessages([
                'mobile_number' => 'This lead already has an active site visit.',
            ]);
        }

        DB::transaction(function () use ($request, $lead, $employee, $teamLeader, $data) {
            $task = $lead->siteVisitTasks()->create([
                'employee_id' => $employee->id,
                'assigned_to' => $teamLeader->id,
                'visit_date' => $data['visit_date'],
                'details' => $data['details'] ?? null,
                'requested_by' => $request->user()->id,
            ]);
            LeadActions::audit($request->user(), 'site_visit_requested', $lead, [
                'task_id' => $task->id,
                'employee_id' => $employee->id,
                'team_leader_id' => $teamLeader->id,
                'visit_date' => $task->visit_date->toDateString(),
            ]);
        }, 3);

        return redirect()->route('leads.completed-site-visits')->with('success', 'Site visit sent to the Team Leader.');
    }
    public function store(Request $request, Lead $lead)
    {
        Gate::authorize('requestSiteVisitTask', $lead);
        $data = $request->validate([
            'assigned_to' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('role', 'team_leader')
                    ->whereIn('email', Employee::query()->where('employment_status', 'Active')->select('email'))),
            ],
            'visit_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $lead, $data) {
            $lockedLead = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('requestSiteVisitTask', $lockedLead);
            $employee = $lockedLead->employee;
            if (! $employee || $employee->email !== $request->user()->email || $employee->employment_status !== 'Active') {
                throw ValidationException::withMessages([
                    'site_visit' => 'Only the employee assigned to this lead can request a site visit.',
                ]);
            }

            if ($lockedLead->siteVisitTasks()->where('status', 'assigned')->exists()) {
                throw ValidationException::withMessages([
                    'site_visit' => 'This lead already has a site visit assigned.',
                ]);
            }

            $task = $lockedLead->siteVisitTasks()->create([
                'employee_id' => $employee->id,
                'assigned_to' => (int) $data['assigned_to'],
                'visit_date' => $data['visit_date'],
                'details' => $data['details'] ?? null,
                'requested_by' => $request->user()->id,
            ]);

            LeadActions::audit($request->user(), 'site_visit_requested', $lockedLead, [
                'task_id' => $task->id,
                'employee_id' => $task->employee_id,
                'team_leader_id' => $task->assigned_to,
                'visit_date' => $task->visit_date->toDateString(),
            ]);
        }, 3);

        return redirect()->route('leads.show', $lead)->with('success', 'Site visit request sent to the Team Leader.');
    }

    public function update(Request $request, Lead $lead, LeadSiteVisitTask $task)
    {
        abort_unless($task->lead_id === $lead->id, 404);
        Gate::authorize('completeSiteVisitTask', [$lead, $task]);
        $data = $request->validate([
            'status' => ['required', Rule::in(['success', 'failed'])],
            'outcome_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $lead, $task, $data) {
            $lockedLead = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();
            $lockedTask = LeadSiteVisitTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedTask->lead_id === $lockedLead->id, 404);
            Gate::authorize('completeSiteVisitTask', [$lockedLead, $lockedTask]);

            if ($lockedTask->status !== 'assigned') {
                throw ValidationException::withMessages([
                    'status' => 'This site visit has already been completed.',
                ]);
            }

            if ($data['status'] === 'success' && $lockedTask->visit_date->isFuture()) {
                throw ValidationException::withMessages([
                    'status' => 'A site visit cannot be marked successful before its scheduled date.',
                ]);
            }

            $lockedTask->update([
                'status' => $data['status'],
                'outcome_notes' => $data['outcome_notes'] ?? null,
                'completed_by' => $request->user()->id,
                'completed_at' => now(),
            ]);

            if ($data['status'] === 'success') {
                $details = trim(collect([$lockedTask->details, $lockedTask->outcome_notes])
                    ->filter()
                    ->implode("\n"));
                $lockedLead->siteVisits()->create([
                    'visit_date' => $lockedTask->visit_date->toDateString(),
                    'details' => $details !== '' ? $details : null,
                    'created_by' => $request->user()->id,
                ]);
            }

            LeadActions::audit($request->user(), 'site_visit_'.$data['status'], $lockedLead, [
                'task_id' => $lockedTask->id,
                'employee_id' => $lockedTask->employee_id,
                'visit_date' => $lockedTask->visit_date->toDateString(),
                'outcome_notes' => $lockedTask->outcome_notes,
                'changes' => [
                    'site_visit_status' => [
                        'from' => 'Assigned',
                        'to' => ucfirst($data['status']),
                    ],
                ],
            ]);
        }, 3);

        return redirect()->route('leads.show', $lead)->with(
            'success',
            $data['status'] === 'success' ? 'Site visit marked successful.' : 'Site visit marked failed.'
        );
    }
}
