<?php

namespace App\Services\Leads;

use App\Models\Employee;
use App\Models\Lead;
use App\Models\LeadAudit;
use App\Models\LeadSiteVisitTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LeadQuery
{
    public function build(User $user, array $filters): Builder
    {
        $query = Lead::visibleTo($user);
        if (($mobile = $filters['mobile'] ?? null) && in_array('mobile', config('leads.permissions.'.$user->role, []), true)) {
            $query->where('normalized_mobile', 'like', '%'.LeadData::normalizePhone($mobile).'%');
        }
        if (($filters['assigned_to'] ?? '') !== '') {
            $query->where('assigned_to', $filters['assigned_to']);
        }
        if (($filters['project_category'] ?? '') !== '') {
            $query->where('project_category', $filters['project_category']);
        }
        if ($text = $filters['text'] ?? null) {
            $query->where(function (Builder $q) use ($text) {
                $q->whereHas('lastFollowup', fn (Builder $followup) => $followup->where('outcome', 'like', '%'.$text.'%'))
                    ->orWhere('requirement', 'like', '%'.$text.'%');
            });
        }

        $siteVisitTaskStatus = LeadSiteVisitTask::query()
            ->select('status')
            ->whereColumn('lead_id', 'leads.id')
            ->latest('id')
            ->limit(1);
        $latestSiteVisitTaskConstraints = fn (Builder $taskQuery) => null;
        if ($user->role === 'team_leader') {
            $siteVisitTaskStatus->where('assigned_to', $user->id);
            $latestSiteVisitTaskConstraints = fn (Builder $taskQuery) => $taskQuery->where('assigned_to', $user->id);
        } elseif ($user->role === 'employee') {
            $siteVisitTaskStatus->whereColumn('employee_id', 'leads.assigned_to');
            $employeeIds = Employee::query()->select('id')->where('email', $user->email);
            $latestSiteVisitTaskConstraints = fn (Builder $taskQuery) => $taskQuery->whereIn('employee_id', $employeeIds);
        }

        $query->with(['employee', 'lastFollowup'])
            ->with(['latestSiteVisitTask' => $latestSiteVisitTaskConstraints])
            ->with('latestSiteVisitTask.teamLeader')
            ->addSelect(['latest_site_visit_status' => $siteVisitTaskStatus]);

        if ($user->role === 'team_leader') {
            $query->orderByRaw("CASE WHEN latest_site_visit_status = 'assigned' THEN 0 ELSE 1 END");
        } elseif ($user->role === 'employee') {
            $query->addSelect([
                'latest_tl_update_at' => LeadAudit::query()
                    ->select('created_at')
                    ->whereColumn('lead_id', 'leads.id')
                    ->whereIn('event', ['updated', 'status_changed', 'assigned', 'site_visit_success', 'site_visit_failed'])
                    ->whereIn('user_id', User::query()->select('id')->where('role', 'team_leader'))
                    ->latest('id')
                    ->limit(1),
            ])->orderByRaw(
                "CASE WHEN latest_tl_update_at IS NOT NULL OR latest_site_visit_status IN ('success', 'failed') THEN 0 ELSE 1 END"
            )->orderByDesc('latest_tl_update_at');
        }

        return $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');
    }
}
