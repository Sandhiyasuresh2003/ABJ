<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\SalaryAdvance;
use App\Models\User;
use App\Services\Attendance\OfficeAttendanceReport;
use App\Services\Salary\SalaryCalculator;
use App\Services\Salary\SalaryExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class NewAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-28 15:00:00', 'Asia/Kolkata'));
    }

    public function test_attendance_is_classified_at_the_reporting_time_and_employees_see_only_their_records(): void
    {
        $employee = $this->employee('One');
        $other = $this->employee('Two');
        $account = User::factory()->create(['role' => 'employee', 'email' => $employee->email]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('new-attendance.create', ['employee_id' => $employee->id, 'date' => '2026-08-03']))
            ->assertOk()->assertSee('value="2026-08-03"', false);
        foreach ([
            '2026-08-02' => ['10:30', 'Present'],
            '2026-08-09' => ['10:31', 'Late'],
            '2026-08-03' => ['10:00', 'Present'],
            '2026-08-04' => ['10:01', 'Late'],
        ] as $date => [$time, $expectedStatus]) {
            $this->post(route('new-attendance.store'), [
                'employee_id' => $employee->id,
                'attendance_date' => $date,
                'check_in' => $time,
                'status' => 'Present',
            ])->assertRedirect(route('new-attendance.index', ['employee_id' => $employee->id, 'month' => '2026-08']));
            $record = $employee->attendanceRecords()->whereDate('attendance_date', $date)->sole();
            $this->assertSame($expectedStatus, $record->status);
        }
        $this->get(route('new-attendance.index', ['employee_id' => $employee->id, 'month' => '2026-08']))
            ->assertOk()->assertSee(route('new-attendance.edit', $record));
        $this->from(route('new-attendance.create'))->post(route('new-attendance.store'), [
            'employee_id' => $employee->id,
            'attendance_date' => '2026-08-04',
            'check_in' => '10:01',
            'status' => 'Present',
        ])->assertSessionHasErrors('attendance_date');

        $other->attendanceRecords()->create(['attendance_date' => '2026-08-04', 'check_in' => '11:42', 'status' => 'Present']);
        $this->actingAs($account)
            ->get(route('employee.new-attendance', ['month' => '2026-08', 'employee_id' => $other->id]))
            ->assertOk()->assertSee('10:01')->assertDontSee('11:42');
        $this->get(route('new-attendance.index'))->assertForbidden();
    }

    public function test_sunday_extra_pay_and_paid_week_off_can_span_salary_months(): void
    {
        $employee = $this->employee('Pay');
        $employee->salaryConfigurations()->create([
            'effective_month' => '2026-07-01', 'basic_salary' => 31000,
        ]);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-07-31', 'status' => 'Week Off']);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-02', 'status' => 'Late', 'check_in' => '10:30']);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-09', 'status' => 'Permission', 'check_in' => '10:31']);
        $employee->permissionRequests()->create([
            'permission_date' => '2026-08-09', 'start_time' => '10:30', 'end_time' => '11:00',
            'reason' => 'Appointment', 'status' => 'Approved',
        ]);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-04', 'status' => 'Casual Leave']);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-05', 'status' => 'Leave']);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-06', 'status' => 'Leave']);
        $employee->leaveRequests()->create([
            'leave_type' => 'Casual Leave', 'start_date' => '2026-08-04', 'end_date' => '2026-08-05',
            'reason' => 'Personal', 'status' => 'Approved',
        ]);
        $employee->leaveRequests()->create([
            'leave_type' => 'Sick Leave', 'start_date' => '2026-08-06', 'end_date' => '2026-08-06',
            'reason' => 'Sick', 'status' => 'Approved',
        ]);
        $employee->leaveRequests()->create([
            'leave_type' => 'Casual Leave', 'start_date' => '2026-09-01', 'end_date' => '2026-09-01',
            'reason' => 'Personal', 'status' => 'Approved',
        ]);

        $calculator = app(SalaryCalculator::class);
        $july = $calculator->calculate($employee, '2026-07');
        $august = $calculator->calculate($employee, '2026-08');
        $september = $calculator->calculate($employee, '2026-09');
        $this->assertSame(1, $july['paid_week_off_days']);
        $this->assertSame(0, $july['deductions']['week_off']);
        $this->assertSame(103333, $august['sunday_incentive']);
        $this->assertSame(['2026-08-02' => '2026-07-31'], $august['sundays_with_week_off']);
        $this->assertSame(0, $august['late_arrivals']);
        $days = collect($august['days'])->keyBy('date');
        $this->assertSame('Present', $days['2026-08-02']['status']);
        $this->assertFalse($days['2026-08-09']['late']);
        $this->assertTrue($days['2026-08-09']['approved_permission']);
        $this->assertSame(2, $august['cl_used']);
        $this->assertSame(2, $august['unpaid_leave_days']);
        $this->assertSame(103333, $august['deductions']['excess_cl']);
        $this->assertSame(103333, $august['deductions']['unpaid_leave']);
        $this->assertSame(['2026-08-09'], $august['weekly_offs_due']);
        $this->assertSame(0, $september['deductions']['excess_cl']);
    }

    public function test_monthly_working_days_count_the_schedule_and_attendance_separately(): void
    {
        $employee = $this->employee('Schedule');
        $employee->update(['joining_date' => '2026-08-15']);
        $employee->salaryConfigurations()->create(['effective_month' => '2026-08-01', 'basic_salary' => 31000]);

        foreach ([
            '2026-08-03' => ['Present', '10:00'],
            '2026-08-15' => ['Holiday', null],
            '2026-08-17' => ['Half Day', '10:00'],
            '2026-08-18' => ['Absent', null],
            '2026-08-19' => ['Casual Leave', null],
            '2026-08-22' => ['Week Off', null],
            '2026-08-23' => ['Present', '10:30'],
        ] as $date => [$status, $checkIn]) {
            $employee->attendanceRecords()->create([
                'attendance_date' => $date, 'status' => $status, 'check_in' => $checkIn,
            ]);
        }

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('new-attendance.index', ['employee_id' => $employee->id, 'month' => '2026-08']))
            ->assertOk()
            ->assertViewHas('report', fn ($report) => $report['working_days'] === 30 && $report['scheduled_working_days'] === 13 && $report['present_days'] === 1.5)
            ->assertSee('Total working days')
            ->assertSee('Days worked');
        $this->get(route('salary.index', ['month' => '2026-08']))
            ->assertOk()
            ->assertSee('Total working days')
            ->assertDontSee('Manage attendance / Week Off')
            ->assertSee('<p class="text-xs text-slate-500">Total Monthly Salary (INR)</p><p class="mt-2 text-2xl font-bold">31,000.00</p>', false);

        $snapshot = app(SalaryCalculator::class)->calculate($employee, '2026-08');
        $summary = app(SalaryExport::class)->summary($snapshot);
        $this->assertSame(30, $summary['Total working days']);
        $this->assertSame(13, $summary['Scheduled workdays']);
        $this->assertSame(1.5, $summary['Days worked']);
        $this->assertSame(17, $summary['Eligible calendar days']);
        $this->assertSame(6, $snapshot['recorded_days']);
        $this->assertSame(620000, $snapshot['earned_basic']);
    }

    public function test_salary_dashboard_shows_sunday_extra_pay_only_in_employee_rows(): void
    {
        $employee = $this->employee('Sunday Allowance');
        $employee->salaryConfigurations()->create(['effective_month' => '2026-08-01', 'basic_salary' => 500]);
        foreach (['2026-08-02', '2026-08-09', '2026-08-16'] as $date) {
            $employee->attendanceRecords()->create(['attendance_date' => $date, 'status' => 'Present', 'check_in' => '10:30']);
        }

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('salary.index', ['month' => '2026-08']))
            ->assertOk()
            ->assertSee('Sunday extra pay')
            ->assertSee('<p class="text-xs text-slate-500">Total Sunday Allowance (INR)</p><p class="mt-2 text-2xl font-bold">50.00</p>', false)
            ->assertDontSee('Payable Sunday Allowance')
            ->assertDontSee('Total Employees')
            ->assertDontSee('Employees Present Today');
    }

    public function test_monthly_payroll_summarizes_late_unpaid_leave_and_all_monthly_advances(): void
    {
        $employee = $this->employee('Payroll Summary');
        $employee->salaryConfigurations()->create(['effective_month' => '2026-08-01', 'basic_salary' => 31000]);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-03', 'status' => 'Late', 'check_in' => '10:30']);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-04', 'status' => 'Late', 'check_in' => '10:30']);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-05', 'status' => 'Leave']);
        foreach (['2026-08-06', '2026-08-07', '2026-08-08'] as $date) {
            $employee->attendanceRecords()->create(['attendance_date' => $date, 'status' => 'Casual Leave']);
        }
        $admin = User::factory()->create(['role' => 'admin']);
        $unconfiguredEmployee = $this->employee('Advance Only');
        SalaryAdvance::create([
            'employee_id' => $employee->id, 'advance_date' => '2026-08-10',
            'amount' => 2000, 'reason' => 'August advance', 'created_by' => $admin->id,
        ]);
        SalaryAdvance::create([
            'employee_id' => $unconfiguredEmployee->id, 'advance_date' => '2026-08-15',
            'amount' => 500, 'reason' => 'Advance without salary configuration', 'created_by' => $admin->id,
        ]);
        SalaryAdvance::create([
            'employee_id' => $unconfiguredEmployee->id, 'advance_date' => '2026-09-15',
            'amount' => 900, 'reason' => 'Different month', 'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('salary.index', ['month' => '2026-08']))
            ->assertOk()
            ->assertSee('<p class="text-xs text-slate-500">Total Late Deduction (INR)</p><p class="mt-2 text-2xl font-bold">1,033.33</p>', false)
            ->assertSee('<p class="text-xs text-slate-500">Total Unpaid Leave Deduction (INR)</p><p class="mt-2 text-2xl font-bold">3,100.00</p>', false)
            ->assertSee('<p class="text-xs text-slate-500">Salary Advances Given (INR)</p><p class="mt-2 text-2xl font-bold">2,500.00</p>', false);
    }

    public function test_salary_advances_are_monthly_deductions_and_can_be_recorded_from_payroll(): void
    {
        $employee = $this->employee('Advance');
        $employee->salaryConfigurations()->create(['effective_month' => '2026-07-01', 'basic_salary' => 31000]);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-11-02', 'check_in' => '10:00', 'status' => 'Present']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('salary.advances', ['month' => '2026-11']))
            ->assertOk()->assertSee('Record an advance')->assertSee($employee->name);
        $this->from(route('salary.advances', ['month' => '2026-11']))->post(route('salary.advances.store'), [
            'month' => '2026-11', 'employee_id' => $employee->id, 'advance_date' => '2026-12-01',
            'amount' => 500, 'reason' => 'Emergency advance',
        ])->assertSessionHasErrors('advance_date');
        $this->post(route('salary.advances.store'), [
            'month' => '2026-11', 'employee_id' => $employee->id, 'advance_date' => '2026-11-15',
            'amount' => 500, 'reason' => 'Emergency advance',
        ])->assertRedirect(route('salary.advances', ['month' => '2026-11', 'employee_id' => $employee->id]));

        $advance = SalaryAdvance::firstOrFail();
        $this->assertSame('2026-11-15', $advance->advance_date->toDateString());
        $this->assertSame('500.00', $advance->amount);
        $statement = app(SalaryCalculator::class)->calculate($employee, '2026-11');
        $otherMonth = app(SalaryCalculator::class)->calculate($employee, '2026-10');
        $this->assertSame(50000, $statement['advance_total']);
        $this->assertSame(50000, $statement['deductions']['advance']);
        $this->assertSame(53333, $statement['payable_salary']);
        $this->assertSame(0, $otherMonth['advance_total']);
        $this->assertEquals(500, app(SalaryExport::class)->summary($statement)['Salary advances (INR)']);
        $this->assertDatabaseHas('salary_audits', ['employee_id' => $employee->id, 'action' => 'advance']);
        $this->get(route('salary.index', ['month' => '2026-11']))->assertOk()->assertSee('Advances (INR)')->assertSee('500.00');
        $this->get(route('new-attendance.index', ['employee_id' => $employee->id, 'month' => '2026-11']))
            ->assertOk()->assertSee('Salary advance received (INR)')->assertSee('500.00');
        $this->get(route('new-attendance.print', ['employee' => $employee, 'month' => '2026-11']))
            ->assertOk()->assertSee('Salary advance')->assertSee('500.00');

        $this->delete(route('salary.advances.destroy', $advance))->assertRedirect(route('salary.advances', ['month' => '2026-11', 'employee_id' => $employee->id]));
        $this->assertDatabaseMissing('salary_advances', ['id' => $advance->id]);
        $this->assertDatabaseHas('salary_audits', ['employee_id' => $employee->id, 'action' => 'advance_removed']);
    }

    public function test_original_salary_can_be_set_from_attendance_and_same_week_off_removes_sunday_extra_pay(): void
    {
        $employee = $this->employee('Salary');
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create(['role' => 'employee', 'email' => $employee->email]);
        $month = '2026-08';
        $attendanceUrl = route('new-attendance.index', ['employee_id' => $employee->id, 'month' => $month]);
        $configureUrl = route('salary.configure', ['employee' => $employee, 'month' => $month, 'from' => 'attendance']);
        $this->actingAs($admin)->get($attendanceUrl)->assertOk()->assertSee('Set original salary');
        $this->get($configureUrl)->assertOk()->assertSee('Original monthly salary');
        $this->post(route('salary.configuration.save', ['employee' => $employee, 'from' => 'attendance']), [
            'month' => $month, 'basic_salary' => 30000, 'working_minutes' => 480,
            'status' => 'Active', 'reason' => 'Original salary',
        ])->assertRedirect($attendanceUrl);
        $this->assertDatabaseHas('salary_configurations', ['employee_id' => $employee->id, 'basic_salary' => 30000, 'fixed_divisor' => 30]);

        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-09', 'status' => 'Present', 'check_in' => '10:30']);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-10', 'status' => 'Absent']);
        $this->get($attendanceUrl)->assertOk()->assertViewHas('salary', fn ($salary) => $salary['daily_salary'] === 1000.0
            && $salary['sunday_incentive'] === 100000 && $salary['payable_salary'] === 200000);

        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-08', 'status' => 'Week Off']);
        $this->get($attendanceUrl)->assertOk()->assertViewHas('salary', fn ($salary) => $salary['sunday_incentive'] === 0
            && $salary['paid_week_off_days'] === 1 && $salary['payable_salary'] === 200000);
        $this->actingAs($account)->get(route('employee.new-attendance', ['month' => $month]))
            ->assertOk()->assertDontSee('Original monthly salary')->assertDontSee('Payable salary');
    }

    public function test_print_report_combines_attendance_and_salary_and_uses_finalized_values(): void
    {
        $employee = $this->employee('Print');
        $month = '2026-08';
        $employee->salaryConfigurations()->create(['effective_month' => '2026-08-01', 'basic_salary' => 30000]);
        $record = $employee->attendanceRecords()->create([
            'attendance_date' => '2026-08-09', 'status' => 'Present', 'check_in' => '10:30', 'check_out' => '18:00',
        ]);
        $employee->attendanceRecords()->create(['attendance_date' => '2026-08-10', 'status' => 'Absent']);
        $printUrl = route('new-attendance.print', ['employee' => $employee, 'month' => $month]);

        $this->actingAs(User::factory()->create(['role' => 'owner']));
        $this->get(route('new-attendance.index', ['employee_id' => $employee->id, 'month' => $month]))
            ->assertOk()->assertSee('Print attendance & salary')->assertSee($printUrl);
        $this->get($printUrl)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeInOrder(['August 2026', 'Salary preview', 'Salary calculation', 'Original monthly salary', '30,000.00',
                'Sunday extra pay', '1,000.00', 'Absence', '−1,000.00', 'Payable salary', '2,000.00', 'Daily attendance',
                'Sun, 09 Aug', '10:30', '18:00'])
            ->assertSee('onclick="window.print()"', false)
            ->assertSee('@media print', false);

        $employee->salaryStatements()->create([
            'salary_month' => '2026-08-01',
            'status' => 'Finalized',
            'snapshot' => app(SalaryCalculator::class)->calculate($employee, $month),
        ]);
        $record->update(['check_in' => '11:42']);
        $this->get($printUrl)->assertOk()->assertSee('Finalized statement')->assertSee('10:30')->assertDontSee('11:42');

        $account = User::factory()->create(['role' => 'employee', 'email' => $employee->email]);
        $this->actingAs($account)->get($printUrl)->assertForbidden();
    }

    public function test_print_report_still_shows_attendance_without_salary_configuration(): void
    {
        $employee = $this->employee('Unconfigured');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('new-attendance.print', ['employee' => $employee, 'month' => '2026-08']))
            ->assertOk()->assertSee('An active salary configuration is required')->assertSee('Daily attendance')
            ->assertDontSee('Payable salary');
    }

    public function test_salary_uses_only_recorded_entries_through_today_and_deducts_each_complete_pair_of_lates(): void
    {
        $employee = $this->employee('Cutoff');
        $month = '2026-11';
        $employee->salaryConfigurations()->create(['effective_month' => '2026-11-01', 'basic_salary' => 30000]);
        $calculator = app(SalaryCalculator::class);
        $this->assertSame(0, $calculator->calculate($employee, $month)['payable_salary']);

        foreach ([
            '2026-11-02' => '10:01',
            '2026-11-04' => '10:04',
            '2026-11-06' => '10:06',
            '2026-11-28' => '09:50',
            '2026-11-29' => '10:55',
            '2026-11-30' => '11:55',
        ] as $date => $checkIn) {
            $employee->attendanceRecords()->create([
                'attendance_date' => $date, 'status' => 'Present', 'check_in' => $checkIn,
            ]);
        }
        $employee->leaveRequests()->create([
            'leave_type' => 'Casual Leave', 'start_date' => '2026-11-05', 'end_date' => '2026-11-05',
            'reason' => 'Personal', 'status' => 'Approved',
        ]);

        $salary = $calculator->calculate($employee, $month);
        $this->assertSame('2026-11-28', $salary['calculated_through']);
        $this->assertSame(4, $salary['recorded_days']);
        $this->assertSame(400000, $salary['earned_basic']);
        $this->assertSame(3, $salary['late_arrivals']);
        $this->assertSame(1, $salary['deduction_units']['late']);
        $this->assertSame(100000, $salary['deductions']['late']);
        $this->assertSame(0, $salary['cl_used']);
        $this->assertSame(0, $salary['sunday_incentive']);
        $this->assertSame(300000, $salary['payable_salary']);

        $employee->attendanceRecords()->create(['attendance_date' => '2026-11-27', 'status' => 'Late', 'check_in' => '10:15']);
        $summary = app(SalaryExport::class)->summary($calculator->calculate($employee, $month));
        $this->assertSame(4, $summary['Late arrivals']);
        $this->assertSame(2, $summary['Late deduction days']);
        $this->assertEquals(2000, $summary['Late deduction (INR)']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('new-attendance.index', ['employee_id' => $employee->id, 'month' => $month]))
            ->assertOk()->assertSee('Calculated from 5 attendance entries')->assertSee('4 late arrivals')
            ->assertSee('₹2,000.00');
        $this->get(route('new-attendance.print', ['employee' => $employee, 'month' => $month]))
            ->assertOk()->assertSeeInOrder(['Late deduction', '−2,000.00', 'Late arrivals'])
            ->assertSee('Sat, 28 Nov')->assertDontSee('10:55')->assertDontSee('11:55');
    }

    public function test_approved_permissions_use_the_monthly_allowance_without_reducing_payable_salary(): void
    {
        $employee = $this->employee('PermissionPay');
        $month = '2026-11';
        $employee->salaryConfigurations()->create([
            'effective_month' => '2026-11-01', 'basic_salary' => 30000, 'working_minutes' => 480,
        ]);
        foreach ([
            '2026-11-23' => ['Present', '10:00'],
            '2026-11-24' => ['Permission', '10:00'],
            '2026-11-26' => ['Absent', null],
            '2026-11-30' => ['Present', '10:00'],
        ] as $date => [$status, $checkIn]) {
            $employee->attendanceRecords()->create(['attendance_date' => $date, 'status' => $status, 'check_in' => $checkIn]);
        }
        foreach ([
            ['2026-11-23', '14:00', '14:30', 'Approved'],
            ['2026-11-24', '15:00', '15:30', 'Approved'],
            ['2026-11-24', '16:00', '16:30', 'Pending'],
            ['2026-11-26', '14:00', '14:30', 'Approved'],
            ['2026-11-27', '14:00', '14:30', 'Rejected'],
            ['2026-11-30', '14:00', '14:30', 'Approved'],
        ] as [$date, $start, $end, $status]) {
            $employee->permissionRequests()->create([
                'permission_date' => $date, 'start_time' => $start, 'end_time' => $end,
                'reason' => 'Appointment', 'status' => $status,
            ]);
        }

        $salary = app(SalaryCalculator::class)->calculate($employee, $month);
        $this->assertSame(4, $salary['permission_count']);
        $this->assertSame(0, $salary['permission_balance']);
        $this->assertSame(['2026-11-23' => 30, '2026-11-24' => 30], $salary['permission_minutes_by_date']);
        $this->assertArrayNotHasKey('permission', $salary['deductions']);
        $this->assertSame(100000, $salary['total_deductions']);
        $this->assertSame(200000, $salary['payable_salary']);
        $this->assertSame([], $salary['conflicts']);
        $summary = app(SalaryExport::class)->summary($salary);
        $this->assertSame(4, $summary['Approved permissions']);
        $this->assertArrayNotHasKey('Permission deduction (INR)', $summary);

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('new-attendance.index', ['employee_id' => $employee->id, 'month' => $month]))
            ->assertOk()->assertSee('Approved permission · 30 min')->assertDontSee('Permission deduction');
        $this->get(route('new-attendance.print', ['employee' => $employee, 'month' => $month]))
            ->assertOk()->assertSeeInOrder(['Payable salary', '2,000.00', 'Approved permissions', '4 · 120 min'])
            ->assertDontSee('Permission deduction');

        $employee->permissionRequests()->create([
            'permission_date' => '2026-11-23', 'start_time' => '16:00', 'end_time' => '16:30',
            'reason' => 'Second appointment', 'status' => 'Approved',
        ]);
        $salary = app(SalaryCalculator::class)->calculate($employee, $month);
        $this->assertSame(120, $salary['permission_used']);
        $this->assertSame(0, $salary['permission_balance']);
        $this->assertSame(200000, $salary['payable_salary']);
    }

    public function test_late_count_follows_permission_review_status_and_only_excuses_covered_arrivals(): void
    {
        Mail::fake();
        $employee = $this->employee('LateReview');
        $month = '2026-11';
        $employee->salaryConfigurations()->create([
            'effective_month' => '2026-11-01', 'basic_salary' => 30000, 'working_minutes' => 480,
        ]);
        foreach ([
            '2026-11-02' => 'Late',
            '2026-11-03' => 'Late',
            '2026-11-04' => 'Permission',
            '2026-11-05' => 'Late',
            '2026-11-06' => 'Late',
        ] as $date => $status) {
            $employee->attendanceRecords()->create(['attendance_date' => $date, 'status' => $status, 'check_in' => '10:15']);
        }
        foreach ([
            '2026-11-02' => ['Approved', '10:00', '10:30'],
            '2026-11-03' => ['Pending', '10:00', '10:30'],
            '2026-11-04' => ['Rejected', '10:00', '10:30'],
            '2026-11-06' => ['Approved', '14:00', '14:30'],
        ] as $date => [$status, $start, $end]) {
            $employee->permissionRequests()->create([
                'permission_date' => $date, 'start_time' => $start, 'end_time' => $end,
                'reason' => 'Appointment', 'status' => $status,
            ]);
        }
        $pending = $employee->permissionRequests()->where('status', 'Pending')->sole();
        $calculator = app(SalaryCalculator::class);
        $salary = $calculator->calculate($employee, $month);
        $days = collect($salary['days'])->keyBy('date');
        $this->assertSame('Permission', $days['2026-11-02']['status']);
        $this->assertSame('Permission Pending', $days['2026-11-03']['status']);
        $this->assertSame('Late', $days['2026-11-04']['status']);
        $this->assertTrue($days['2026-11-06']['late']);
        $this->assertSame([], $salary['conflicts']);
        $this->assertSame(3, $salary['late_arrivals']);
        $this->assertSame(100000, $salary['deductions']['late']);
        $this->assertSame(60, $salary['permission_used']);

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('new-attendance.print', ['employee' => $employee, 'month' => $month]))
            ->assertOk()->assertSee('Permission Pending');
        $this->patch(route('permissions.status', $pending), ['status' => 'Rejected'])->assertSessionHasNoErrors();
        $salary = $calculator->calculate($employee, $month);
        $this->assertSame(4, $salary['late_arrivals']);
        $this->assertSame(200000, $salary['deductions']['late']);
        $this->assertSame(60, $salary['permission_used']);

        $this->patch(route('permissions.status', $pending), ['status' => 'Approved'])->assertSessionHasNoErrors();
        $salary = $calculator->calculate($employee, $month);
        $this->assertSame(3, $salary['late_arrivals']);
        $this->assertSame(100000, $salary['deductions']['late']);
        $this->assertSame(90, $salary['permission_used']);
    }

    public function test_permission_limits_apply_to_submission_approval_and_signed_review(): void
    {
        Mail::fake();
        $employee = $this->employee('Time');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->from(route('permissions.create'))->post(route('permissions.store'), [
            'employee_id' => $employee->id, 'permission_date' => '2026-08-03',
            'start_time' => '10:00', 'end_time' => '10:29', 'reason' => 'Appointment',
        ])->assertSessionHasErrors('end_time');
        $this->from(route('permissions.create'))->post(route('permissions.store'), [
            'employee_id' => $employee->id, 'permission_date' => '2026-08-03',
            'start_time' => '10:00', 'end_time' => '12:01', 'reason' => 'Appointment',
        ])->assertSessionHasErrors('end_time');
        $this->post(route('permissions.store'), [
            'employee_id' => $employee->id, 'permission_date' => '2026-09-03',
            'start_time' => '10:00', 'end_time' => '12:00', 'reason' => 'Appointment',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('permission_requests', [
            'employee_id' => $employee->id,
            'permission_date' => '2026-09-03 00:00:00',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'status' => 'Pending',
        ]);
        $twoHourPermission = $employee->permissionRequests()->whereDate('permission_date', '2026-09-03')->latest('id')->firstOrFail();
        $this->patch(route('permissions.status', $twoHourPermission), ['status' => 'Approved'])
            ->assertSessionHasNoErrors();
        $this->assertSame(120, $twoHourPermission->refresh()->duration_minutes);

        foreach (['03', '04', '05', '31', '07'] as $day) {
            $permission = $employee->permissionRequests()->create([
                'permission_date' => '2026-08-'.$day, 'start_time' => '10:00', 'end_time' => '10:30',
                'reason' => 'Appointment', 'status' => 'Pending',
            ]);
            $response = $this->patch(route('permissions.status', $permission), ['status' => 'Approved']);
            if ($day === '07') {
                $response->assertSessionHasErrors('status');
                $url = URL::signedRoute('requests.review', ['kind' => 'permission', 'id' => $permission->id, 'decision' => 'approve']);
                $this->post($url)->assertOk()->assertSee('120-minute permission allowance');
                $this->assertSame('Pending', $permission->refresh()->status);
            } else {
                $response->assertSessionHasNoErrors();
                $this->assertSame('Approved', $permission->refresh()->status);
            }
        }

        $report = app(OfficeAttendanceReport::class)->build($employee, '2026-08');
        $this->assertSame(120, $report['permission_used']);
        $this->assertSame(0, $report['permission_balance']);
        $this->assertSame(0, app(OfficeAttendanceReport::class)->build($employee, '2026-09')['permission_balance']);
    }

    private function employee(string $name): Employee
    {
        return Employee::create([
            'employee_code' => $name, 'name' => $name, 'email' => strtolower($name).'@example.com',
            'phone' => '1234567890', 'department' => 'Office', 'designation' => 'Staff',
            'joining_date' => '2026-07-01', 'employment_status' => 'Active',
        ]);
    }
}
