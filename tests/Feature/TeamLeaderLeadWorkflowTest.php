<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Lead;
use App\Models\LeadSiteVisitTask;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeamLeaderLeadWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_team_leader_can_sign_in_and_view_all_leads_but_not_the_admin_dashboard(): void
    {
        $leader = User::factory()->create(['role' => 'team_leader']);
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $assignedLead = $this->createLead($owner, $employee, '9876543210', 'Assigned lead');
        $unassignedLead = $this->createLead($owner, null, '9876543211', 'Unassigned lead');

        $this->post(route('login.submit'), [
            'email' => $leader->email,
            'password' => 'password',
        ])->assertRedirect(route('leads.dashboard'));

        $this->get(route('leads.index'))
            ->assertOk()
            ->assertSee($assignedLead->lead_name)
            ->assertSee($unassignedLead->lead_name);

        $this->get(route('dashboard'))->assertForbidden();
    }

    public function test_team_leader_can_save_and_look_up_a_phone_number_outside_the_indian_mobile_format(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $leader = User::factory()->create(['role' => 'team_leader']);
        $lead = $this->createLead($owner, null, '9876543210', 'Imported lead');

        $this->actingAs($leader)
            ->put(route('leads.update', $lead), [
                'lead_name' => 'Imported lead',
                'mobile_number' => '+91 1226547896',
                'location' => 'Coimbatore',
                'requirement' => 'Residential plot',
                'project_category' => 'Plots',
            ])
            ->assertRedirect(route('leads.show', $lead))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'mobile_number' => '1226547896',
            'normalized_mobile' => '1226547896',
        ]);

        $this->getJson(route('bookings.lookup', ['phone' => '+91 1226547896']))
            ->assertOk()
            ->assertJsonPath('lead_name', 'Imported lead');
    }

    public function test_completed_site_visits_are_all_for_team_leader_and_owner_but_only_assigned_for_employee(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $leader = User::factory()->create(['role' => 'team_leader']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $otherEmployeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $otherEmployee = $this->createEmployee($otherEmployeeUser);
        $lead = $this->createLead($owner, $employee, '9876543220', 'Employee completed visit');
        $otherLead = $this->createLead($owner, $otherEmployee, '9876543221', 'Other completed visit');

        LeadSiteVisitTask::query()->create([
            'lead_id' => $lead->id,
            'employee_id' => $employee->id,
            'assigned_to' => $leader->id,
            'visit_date' => '2026-12-01',
            'status' => 'success',
            'details' => 'First visit',
            'requested_by' => $employeeUser->id,
            'completed_by' => $leader->id,
            'completed_at' => now(),
        ]);
        LeadSiteVisitTask::query()->create([
            'lead_id' => $otherLead->id,
            'employee_id' => $otherEmployee->id,
            'assigned_to' => $leader->id,
            'visit_date' => '2026-12-02',
            'status' => 'failed',
            'details' => 'Second visit',
            'requested_by' => $otherEmployeeUser->id,
            'completed_by' => $leader->id,
            'completed_at' => now(),
        ]);

        $this->actingAs($leader)
            ->get(route('leads.completed-site-visits'))
            ->assertOk()
            ->assertSee('Employee completed visit')
            ->assertSee('Other completed visit');

        $this->actingAs($employeeUser)
            ->get(route('leads.completed-site-visits'))
            ->assertOk()
            ->assertSee('Employee completed visit')
            ->assertDontSee('Other completed visit');

        $this->actingAs($owner)
            ->get(route('leads.completed-site-visits'))
            ->assertOk()
            ->assertSee('Employee completed visit')
            ->assertSee('Other completed visit');
    }

    public function test_site_visit_task_migration_preserves_existing_employee_and_team_leader_assignments(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $leader = User::factory()->create(['role' => 'team_leader']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $lead = $this->createLead($owner, $employee, '9876543219', 'Migrated visit lead');
        $migration = require database_path('migrations/2026_12_01_000002_reassign_site_visit_tasks_to_team_leaders.php');

        $migration->down();
        $taskId = DB::table('lead_site_visit_tasks')->insertGetId([
            'lead_id' => $lead->id,
            'assigned_to' => $employee->id,
            'visit_date' => '2026-12-03',
            'status' => 'done',
            'details' => 'Legacy details',
            'assigned_by' => $leader->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $migration->up();

        $this->assertDatabaseHas('lead_site_visit_tasks', [
            'id' => $taskId,
            'employee_id' => $employee->id,
            'assigned_to' => $leader->id,
            'requested_by' => $employeeUser->id,
            'status' => 'success',
        ]);
    }

    public function test_employee_sees_team_leader_field_changes_first_and_mobile_values_stay_masked(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $leader = User::factory()->create(['role' => 'team_leader']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $changedLead = $this->createLead($owner, $employee, '9876543212', 'Changed lead');
        $otherLead = $this->createLead($owner, $employee, '9876543213', 'Other lead');

        $this->actingAs($leader)
            ->put(route('leads.update', $changedLead), [
                'lead_name' => 'Updated lead name',
                'mobile_number' => '9876543214',
                'location' => 'Chennai',
                'requirement' => 'Villa plot',
                'project_category' => 'Villa',
            ])
            ->assertRedirect(route('leads.show', $changedLead))
            ->assertSessionHasNoErrors();

        $this->actingAs($employeeUser)
            ->get(route('leads.tl-updates'))
            ->assertOk()
            ->assertSee('Updated lead name')
            ->assertSee('Location')
            ->assertSee('Coimbatore')
            ->assertSee('Chennai')
            ->assertSee('******3212')
            ->assertSee('******3214')
            ->assertDontSee('9876543212')
            ->assertDontSee('9876543214');

        $this->get(route('leads.index'))
            ->assertOk()
            ->assertSeeInOrder(['Updated lead name', $otherLead->lead_name])
            ->assertSee('Updated / site visit — priority');
    }

    public function test_site_visit_tasks_are_prioritized_for_team_leader_and_assigned_employee(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00'));
        $owner = User::factory()->create(['role' => 'owner']);
        $leader = User::factory()->create(['role' => 'team_leader']);
        $otherLeader = User::factory()->create(['role' => 'team_leader']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $otherEmployeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $otherEmployee = $this->createEmployee($otherEmployeeUser);
        $this->createEmployee($leader);
        $this->createEmployee($otherLeader);
        $otherLead = $this->createLead($owner, $employee, '9876543215', 'Other lead');
        $doneLead = $this->createLead($owner, $employee, '9876543216', 'Done visit lead');
        $failedLead = $this->createLead($owner, $employee, '9876543217', 'Failed visit lead');
        $privateLead = $this->createLead($owner, $otherEmployee, '9876543218', 'Private employee lead');

        $this->actingAs($employeeUser)
            ->post(route('leads.site-visit-tasks.store', $doneLead), [
                'assigned_to' => $leader->id,
                'visit_date' => '2026-12-03',
                'details' => 'Visit the customer',
            ])
            ->assertRedirect(route('leads.show', $doneLead))
            ->assertSessionHasNoErrors();
        $this->post(route('leads.site-visit-tasks.store', $failedLead), [
            'assigned_to' => $otherLeader->id,
            'visit_date' => '2026-12-03',
            'details' => 'Second visit request',
        ])
            ->assertRedirect(route('leads.show', $failedLead))
            ->assertSessionHasNoErrors();
        $this->post(route('leads.site-visit-tasks.store', $privateLead), [
            'assigned_to' => $leader->id,
            'visit_date' => '2026-12-03',
        ])->assertForbidden();
        $this->post(route('leads.site-visits.store', $doneLead), [
            'visit_date' => '2026-12-01',
        ])->assertForbidden();

        $this->assertDatabaseHas('lead_site_visit_tasks', [
            'lead_id' => $doneLead->id,
            'employee_id' => $employee->id,
            'assigned_to' => $leader->id,
            'requested_by' => $employeeUser->id,
            'status' => 'assigned',
        ]);
        $this->get(route('leads.show', $doneLead))
            ->assertOk()
            ->assertSee('Waiting for the Team Leader to update the visit result.')
            ->assertSee($leader->name);

        $this->get(route('leads.index'))
            ->assertOk()
            ->assertSee($doneLead->lead_name)
            ->assertSee('Assigned');
        $this->actingAs($leader)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSeeInOrder([$doneLead->lead_name, $failedLead->lead_name]);
        $this->get(route('leads.show', $doneLead))
            ->assertOk()
            ->assertSee('Save outcome');

        $doneTask = LeadSiteVisitTask::query()->where('lead_id', $doneLead->id)->firstOrFail();
        $failedTask = LeadSiteVisitTask::query()->where('lead_id', $failedLead->id)->firstOrFail();
        $this->actingAs($employeeUser)
            ->patch(route('leads.site-visit-tasks.update', [$doneLead, $doneTask]), ['status' => 'success'])
            ->assertForbidden();
        $this->actingAs($otherLeader)
            ->patch(route('leads.site-visit-tasks.update', [$doneLead, $doneTask]), ['status' => 'success'])
            ->assertForbidden();

        $this->actingAs($leader)
            ->from(route('leads.show', $doneLead))
            ->patch(route('leads.site-visit-tasks.update', [$doneLead, $doneTask]), ['status' => 'success'])
            ->assertRedirect(route('leads.show', $doneLead))
            ->assertSessionHasErrors('status');

        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00'));
        $this->actingAs($leader)
            ->patch(route('leads.site-visit-tasks.update', [$doneLead, $doneTask]), [
                'status' => 'success',
                'outcome_notes' => 'Customer visited.',
            ])->assertRedirect(route('leads.show', $doneLead));
        $this->actingAs($otherLeader)
            ->patch(route('leads.site-visit-tasks.update', [$failedLead, $failedTask]), [
                'status' => 'failed',
                'outcome_notes' => 'Customer was unavailable.',
            ])->assertRedirect(route('leads.show', $failedLead));

        $this->assertSame(
            '2026-12-03',
            SiteVisit::query()->where('lead_id', $doneLead->id)->firstOrFail()->visit_date->toDateString()
        );
        $this->assertDatabaseMissing('site_visits', ['lead_id' => $failedLead->id]);

        $this->actingAs($employeeUser)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSeeInOrder([$failedLead->lead_name, $doneLead->lead_name, $otherLead->lead_name])
            ->assertDontSee($privateLead->lead_name)
            ->assertSee('Success')
            ->assertSee('Failed');

        $this->get(route('leads.tl-updates'))
            ->assertOk()
            ->assertSee('Site visit result')
            ->assertSee('Success')
            ->assertSee('Failed');
        $this->get(route('leads.show', $privateLead))->assertForbidden();
    }

    private function createEmployee(User $user): Employee
    {
        return Employee::query()->create([
            'employee_code' => 'EMP'.$user->id,
            'name' => $user->name,
            'email' => $user->email,
            'department' => 'Sales',
            'designation' => 'Sales Executive',
            'joining_date' => today()->toDateString(),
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
