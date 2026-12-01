<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BookingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_owner_and_team_leader_can_find_a_lead_by_phone_and_create_its_booking(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-13 12:00:00'));
        $owner = User::factory()->create(['role' => 'owner']);
        $leader = User::factory()->create(['role' => 'team_leader']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $lead = $this->createLead($owner, $employee, '9876543210', 'Booking lead');

        $this->actingAs($owner)
            ->getJson(route('bookings.lookup', ['phone' => '+91 9876543210']))
            ->assertOk()
            ->assertJsonPath('lead_name', 'Booking lead')
            ->assertJsonPath('employee_name', $employee->name)
            ->assertJsonPath('already_booked', false);

        $this->actingAs($leader)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('Create a booking');

        $this->post(route('bookings.store'), [
            'phone' => '9876543210',
            'booked_at' => today()->toDateString(),
        ])
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'booked_at' => today()->startOfDay()->toDateTimeString(),
            'booked_by' => $leader->id,
            'assigned_to' => $employee->id,
        ]);
        $this->get(route('bookings.index'))
            ->assertOk()
            ->assertSee('Booking lead')
            ->assertSee($employee->name);
    }

    public function test_booking_cannot_be_recorded_twice_and_employees_cannot_create_or_manage_bookings(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-13 12:00:00'));
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $lead = $this->createLead($owner, $employee, '9876543211', 'Already booked lead');
        $lead->update(['booked_at' => today()->toDateString(), 'booked_by' => $owner->id]);

        $this->actingAs($owner)
            ->from(route('bookings.index'))
            ->post(route('bookings.store'), [
                'phone' => $lead->mobile_number,
                'booked_at' => today()->toDateString(),
            ])
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHasErrors('booked_at');

        $this->actingAs($employeeUser)
            ->get(route('bookings.index'))
            ->assertForbidden();
        $this->post(route('bookings.store'), [
            'phone' => $lead->mobile_number,
            'booked_at' => today()->toDateString(),
        ])->assertForbidden();
        $this->post(route('leads.book', $lead), [
            'booked_at' => today()->toDateString(),
        ])->assertForbidden();
    }

    public function test_employee_sees_only_own_bookings_from_the_current_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-13 12:00:00'));
        $owner = User::factory()->create(['role' => 'owner']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $otherEmployeeUser = User::factory()->create(['role' => 'employee']);
        $employee = $this->createEmployee($employeeUser);
        $otherEmployee = $this->createEmployee($otherEmployeeUser);

        $thisMonth = $this->createLead($owner, $employee, '9876543212', 'My November booking');
        $lastMonth = $this->createLead($owner, $employee, '9876543213', 'My October booking');
        $otherBooking = $this->createLead($owner, $otherEmployee, '9876543214', 'Other employee booking');
        $monthEnd = $this->createLead($owner, $employee, '9876543215', 'My month-end booking');
        $this->recordBooking($thisMonth, $owner, '2026-11-05');
        $this->recordBooking($lastMonth, $owner, '2026-10-25');
        $this->recordBooking($otherBooking, $owner, '2026-11-06');
        $this->recordBooking($monthEnd, $owner, '2026-11-30');

        $this->actingAs($employeeUser)
            ->get(route('employee.bookings'))
            ->assertOk()
            ->assertSee('My November booking')
            ->assertSee('My month-end booking')
            ->assertDontSee('My October booking')
            ->assertDontSee('Other employee booking');

        $this->get(route('employee.workspace'))
            ->assertOk()
            ->assertSee('My bookings this month')
            ->assertSee('>2</p>', false);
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

    private function createLead(User $creator, Employee $employee, string $mobile, string $name): Lead
    {
        return Lead::query()->create([
            'lead_name' => $name,
            'mobile_number' => $mobile,
            'normalized_mobile' => $mobile,
            'location' => 'Coimbatore',
            'requirement' => 'Residential plot',
            'project_category' => 'Plots',
            'assigned_to' => $employee->id,
            'status' => 'Active',
            'created_by' => $creator->id,
        ]);
    }

    private function recordBooking(Lead $lead, User $user, string $date): void
    {
        $lead->update(['booked_at' => $date, 'booked_by' => $user->id]);
    }
}
