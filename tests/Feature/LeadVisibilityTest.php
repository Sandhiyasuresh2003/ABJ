<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadAudit;
use App\Models\LeadFollowup;
use App\Models\LeadSiteVisitTask;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_only_sees_leads_assigned_to_their_employee_profile(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $otherEmployeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $otherEmployee = $this->createEmployee($otherEmployeeUser);

        $assignedLead = $this->createLead($owner, $employee, '9876543210', 'Assigned to this employee');
        $otherLead = $this->createLead($owner, $otherEmployee, '9876543211', 'Assigned to another employee');
        $unassignedLead = $this->createLead($owner, null, '9876543212', 'Unassigned lead');

        $this->actingAs($employeeUser)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('My assigned leads')
            ->assertSee($assignedLead->lead_name)
            ->assertDontSee($otherLead->lead_name)
            ->assertDontSee($unassignedLead->lead_name);

        $this->get(route('leads.show', $assignedLead))->assertOk();
        $this->get(route('leads.show', $otherLead))->assertForbidden();
        $this->get(route('leads.show', $unassignedLead))->assertForbidden();
    }

    public function test_owner_can_see_and_open_all_leads(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);

        $assignedLead = $this->createLead($owner, $employee, '9876543213', 'Assigned lead');
        $unassignedLead = $this->createLead($owner, null, '9876543214', 'Unassigned lead');

        $this->actingAs($owner)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('All leads')
            ->assertSee($assignedLead->lead_name)
            ->assertSee($unassignedLead->lead_name);

        $this->get(route('leads.show', $assignedLead))->assertOk();
        $this->get(route('leads.show', $unassignedLead))->assertOk();
    }

    public function test_employee_can_see_full_mobile_number_for_assigned_leads(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $lead = $this->createLead($owner, $employee, '9876543216', 'Assigned lead');

        $this->actingAs($employeeUser)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('9876543216');

        $this->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee('9876543216');
    }

    public function test_negative_followup_outcomes_highlight_assigned_leads(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $lead = $this->createLead($owner, $employee, '9876543217', 'Negative lead');
        LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'outcome' => 'Wrong Enquiry',
            'followup_at' => now(),
            'created_by' => $employeeUser->id,
        ]);

        $this->actingAs($employeeUser)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Wrong Enquiry')
            ->assertSee('bg-rose-100', false);
    }

    public function test_next_followup_date_is_shown_in_the_leads_table(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $lead = $this->createLead($owner, null, '9876543218', 'Scheduled follow-up lead');

        LeadFollowup::query()->create([
            'lead_id' => $lead->id,
            'outcome' => 'Another Call',
            'followup_at' => now(),
            'next_followup_at' => now()->addDay()->setTime(14, 30),
            'created_by' => $owner->id,
        ]);

        $this->actingAs($owner)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Next follow-up')
            ->assertSee(now()->addDay()->format('d M Y'))
            ->assertSee(now()->addDay()->setTime(14, 30)->format('h:i A'));
    }

    public function test_mobile_filter_matches_partial_numbers(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $this->createLead($owner, null, '9876543210', 'Partial match lead');
        $this->createLead($owner, null, '9123456789', 'Other lead');

        $this->actingAs($owner)
            ->get(route('leads.index', ['mobile' => '6543']))
            ->assertOk()
            ->assertSee('Partial match lead')
            ->assertDontSee('Other lead');
    }

    public function test_admin_can_change_lead_status_from_the_leads_table(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lead = $this->createLead($admin, null, '9876543219', 'Status change lead');

        $this->actingAs($admin)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Wanted')
            ->assertSee('Unwanted')
            ->assertSee('Save status');

        $this->patch(route('leads.status', $lead), [
            'status' => 'Inactive',
            'reason' => 'Updated from leads table',
        ])->assertRedirect(route('leads.show', $lead));

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'status' => 'Inactive']);
        $this->get(route('leads.index'))->assertSee('border-rose-300 bg-rose-100 text-rose-800', false);
    }

    public function test_owner_can_update_lead_name_and_mobile_without_editing_other_fields(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $lead = $this->createLead($owner, null, '9876543219', 'Existing lead name');

        $this->actingAs($owner)
            ->get(route('leads.edit', $lead))
            ->assertOk()
            ->assertSee('Lead name (optional)')
            ->assertSee('Mobile number *')
            ->assertDontSee('Project category *');

        $this->put(route('leads.update', $lead), [
            'lead_name' => '',
            'mobile_number' => '9876543200',
        ])->assertRedirect(route('leads.show', $lead));

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'lead_name' => null,
            'mobile_number' => '9876543200',
            'normalized_mobile' => '9876543200',
        ]);
        $this->get(route('leads.export'))->assertOk();
    }

    public function test_employee_can_add_a_name_to_an_existing_assigned_lead(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $lead = $this->createLead($owner, $employee, '9876543218', 'Imported lead');

        $this->actingAs($employeeUser)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Edit lead');

        $this->get(route('leads.edit', $lead))
            ->assertOk()
            ->assertSee('Lead name (optional)')
            ->assertSee('value="Imported lead"', false)
            ->assertSee('Mobile number:');

        $this->put(route('leads.update', $lead), [
            'lead_name' => 'Client name',
            'location' => 'Coimbatore',
            'requirement' => 'Residential plot',
            'project_category' => 'Plots',
        ])->assertRedirect(route('leads.show', $lead));

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'lead_name' => 'Client name',
            'mobile_number' => '9876543218',
        ]);
    }

    public function test_owner_can_bulk_delete_selected_leads_and_related_history_only(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $teamLeader = User::factory()->create(['role' => 'team_leader']);
        $lead = $this->createLead($owner, $employee, '9876543240', 'Selected for deletion');
        $secondDeletedLead = $this->createLead($owner, null, '9876543243', 'Also selected for deletion');
        $untouchedLead = $this->createLead($owner, null, '9876543241', 'Keep this lead');

        $lead->followups()->create([
            'outcome' => 'RNR',
            'followup_at' => now(),
            'created_by' => $owner->id,
        ]);
        LeadAssignment::query()->create([
            'lead_id' => $lead->id,
            'new_employee_id' => $employee->id,
            'assigned_by' => $owner->id,
        ]);
        SiteVisit::query()->create([
            'lead_id' => $lead->id,
            'visit_date' => today(),
            'details' => 'Completed visit',
            'created_by' => $owner->id,
        ]);
        LeadSiteVisitTask::query()->create([
            'lead_id' => $lead->id,
            'employee_id' => $employee->id,
            'assigned_to' => $teamLeader->id,
            'visit_date' => today(),
            'status' => 'success',
            'requested_by' => $employeeUser->id,
        ]);
        LeadAudit::query()->create([
            'lead_id' => $lead->id,
            'user_id' => $owner->id,
            'event' => 'updated',
            'metadata' => ['fields' => ['location']],
        ]);

        $this->actingAs($owner)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Select all leads on this page')
            ->assertSee('Delete selected leads');

        $this->delete(route('leads.bulk-destroy'), ['lead_ids' => [$lead->id, $secondDeletedLead->id]])
            ->assertRedirect(route('leads.index'));

        $this->assertDatabaseMissing('leads', ['id' => $lead->id]);
        $this->assertDatabaseMissing('leads', ['id' => $secondDeletedLead->id]);
        $this->assertDatabaseHas('leads', ['id' => $untouchedLead->id]);
        $this->assertDatabaseMissing('lead_followups', ['lead_id' => $lead->id]);
        $this->assertDatabaseMissing('lead_assignments', ['lead_id' => $lead->id]);
        $this->assertDatabaseMissing('site_visits', ['lead_id' => $lead->id]);
        $this->assertDatabaseMissing('lead_site_visit_tasks', ['lead_id' => $lead->id]);
        $this->assertDatabaseMissing('lead_audits', ['lead_id' => $lead->id]);
        $this->assertDatabaseHas('lead_audits', ['lead_id' => null, 'event' => 'bulk_deleted']);
    }

    public function test_non_owners_cannot_bulk_delete_leads(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lead = $this->createLead($admin, null, '9876543242', 'Protected lead');

        $this->actingAs($admin)
            ->delete(route('leads.bulk-destroy'), ['lead_ids' => [$lead->id]])
            ->assertForbidden();

        $this->assertDatabaseHas('leads', ['id' => $lead->id]);
    }

    public function test_employee_can_edit_status_for_an_assigned_lead_from_the_table(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $lead = $this->createLead($owner, $employee, '9876543220', 'Employee status lead');

        $this->actingAs($employeeUser)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Save status')
            ->assertSee('name="status"', false);

        $this->patch(route('leads.status', $lead), [
            'status' => 'Inactive',
            'reason' => 'Updated from leads table',
        ])->assertRedirect(route('leads.show', $lead));

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'status' => 'Inactive']);
    }

    public function test_employee_can_create_a_lead_and_it_is_assigned_to_their_profile(): void
    {
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);

        $this->actingAs($employeeUser)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('New lead');

        $this->get(route('leads.create'))->assertOk();

        $this->post(route('leads.store'), [
            'mobile_number' => '9876543221',
            'location' => 'Coimbatore',
            'requirement' => 'Residential plot',
            'project_category' => 'Plots',
        ])->assertRedirect();

        $this->assertDatabaseHas('leads', [
            'normalized_mobile' => '9876543221',
            'lead_name' => null,
            'assigned_to' => $employee->id,
            'created_by' => $employeeUser->id,
        ]);
    }

    public function test_wanted_followups_are_ordered_by_next_date_and_fresh_tab_only_has_unfollowed_leads(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $earlierLead = $this->createLead($owner, null, '9876543231', 'Earlier follow-up lead');
        $laterLead = $this->createLead($owner, null, '9876543232', 'Later follow-up lead');
        $unwantedLead = $this->createLead($owner, null, '9876543233', 'Unwanted follow-up lead');
        $freshLead = $this->createLead($owner, null, '9876543234', 'Fresh lead');

        foreach ([
            [$earlierLead, now()->addDay()],
            [$laterLead, now()->addDays(3)],
            [$unwantedLead, now()->addDays(5)],
        ] as [$lead, $nextFollowup]) {
            $lead->update(['status' => $lead === $unwantedLead ? 'Inactive' : 'Active']);
            LeadFollowup::query()->create([
                'lead_id' => $lead->id,
                'outcome' => 'Another Call',
                'followup_at' => now(),
                'next_followup_at' => $nextFollowup,
                'created_by' => $owner->id,
            ]);
        }

        $followupsResponse = $this->actingAs($owner)
            ->get(route('leads.index', ['tab' => 'followups']))
            ->assertOk()
            ->assertSee('Earlier follow-up lead')
            ->assertSee('Later follow-up lead')
            ->assertDontSee('Unwanted follow-up lead');
        self::assertTrue(
            strpos($followupsResponse->getContent(), 'Later follow-up lead')
                < strpos($followupsResponse->getContent(), 'Earlier follow-up lead'),
            'Leads with the furthest next follow-up date should appear first.',
        );

        $this->get(route('leads.index', ['tab' => 'fresh']))
            ->assertOk()
            ->assertSee('Fresh lead')
            ->assertDontSee('Earlier follow-up lead');
    }

    public function test_project_category_is_free_text_for_lead_entry_and_filtering(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('leads.create'))
            ->assertOk()
            ->assertSee('<input id="project-category" class="field" name="project_category" maxlength="100"', false)
            ->assertDontSee('<select id="project-category"', false);

        $this->post(route('leads.store'), [
            'lead_name' => 'Custom Category Lead',
            'mobile_number' => '9876543215',
            'location' => 'Coimbatore',
            'requirement' => 'Warehouse site',
            'project_category' => 'Coastal Farm Community',
        ])->assertRedirect();

        $this->assertDatabaseHas('leads', [
            'normalized_mobile' => '9876543215',
            'project_category' => 'Coastal Farm Community',
        ]);
        $this->get(route('leads.index', ['project_category' => 'Coastal Farm Community']))
            ->assertOk()
            ->assertSee('Custom Category Lead');
    }

    private function createEmployee(User $user): Employee
    {
        return Employee::query()->create([
            'employee_code' => 'EMP'.$user->id,
            'name' => $user->name,
            'email' => $user->email,
            'department' => 'Sales',
            'designation' => 'Sales Executive',
            'joining_date' => now()->toDateString(),
            'employment_status' => 'Active',
        ]);
    }

    private function createLead(User $creator, ?Employee $employee, string $mobile, string $name): Lead
    {
        return Lead::query()->create([
            'lead_name' => $name,
            'mobile_number' => $mobile,
            'normalized_mobile' => $mobile,
            'location' => 'Coimbatore',
            'requirement' => 'Residential plot',
            'project_category' => 'Plots',
            'assigned_to' => $employee?->id,
            'status' => 'Active',
            'created_by' => $creator->id,
        ]);
    }
}
