<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\Lead;
use App\Models\LeadSiteVisitTask;
use App\Models\User;

class LeadPolicy
{
    public function permitted(User $user, string $permission): bool
    {
        return in_array($permission, config('leads.permissions.'.$user->role, []), true);
    }

    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'owner', 'team_leader', 'employee'], true);
    }

    public function view(User $user, Lead $lead): bool
    {
        return Lead::visibleTo($user)->whereKey($lead->id)->exists();
    }

    public function create(User $user): bool
    {
        return $this->permitted($user, 'create');
    }

    public function import(User $user): bool
    {
        return $this->permitted($user, 'import');
    }

    public function history(User $user): bool
    {
        return $this->permitted($user, 'history');
    }

    public function export(User $user): bool
    {
        return $this->permitted($user, 'export');
    }

    public function viewBookings(User $user): bool
    {
        return in_array($user->role, ['admin', 'owner', 'team_leader'], true)
            && $this->permitted($user, 'book');
    }

    public function update(User $user, Lead $lead): bool
    {
        return $this->view($user, $lead)
            && ($this->permitted($user, 'edit') || ($user->role === 'owner' && $this->permitted($user, 'edit_contact')));
    }

    public function bulkDelete(User $user): bool
    {
        return $user->role === 'owner';
    }

    public function assign(User $user, Lead $lead): bool
    {
        return $this->view($user, $lead) && $this->permitted($user, 'assign');
    }

    public function status(User $user, Lead $lead): bool
    {
        return $this->view($user, $lead) && $this->permitted($user, 'status');
    }

    public function followup(User $user, Lead $lead): bool
    {
        return $this->view($user, $lead) && $this->permitted($user, 'followup');
    }

    public function siteVisit(User $user, Lead $lead): bool
    {
        return $this->view($user, $lead) && $this->permitted($user, 'site_visit');
    }

    public function requestSiteVisitTask(User $user, Lead $lead): bool
    {
        return $this->view($user, $lead) && $this->permitted($user, 'site_visit_task_request');
    }

    public function completeSiteVisitTask(User $user, Lead $lead, LeadSiteVisitTask $task): bool
    {
        return $user->role === 'team_leader'
            && (int) $task->assigned_to === $user->id
            && (int) $task->lead_id === $lead->id
            && Employee::query()->where('email', $user->email)->where('employment_status', 'Active')->exists()
            && $this->view($user, $lead)
            && $this->permitted($user, 'site_visit_task');
    }

    public function book(User $user, Lead $lead): bool
    {
        return $this->view($user, $lead) && $this->permitted($user, 'book');
    }

    public function viewMobile(User $user, Lead $lead): bool
    {
        if (! $this->view($user, $lead)) {
            return false;
        }

        return $user->role === 'employee' || $this->permitted($user, 'mobile');
    }
}
