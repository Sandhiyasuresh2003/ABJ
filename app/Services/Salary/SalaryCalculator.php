<?php

namespace App\Services\Salary;

use App\Models\Employee;
use App\Models\SalaryAdvance;
use App\Models\SalaryConfiguration;
use App\Services\Attendance\OfficeAttendanceReport;
use App\Services\Attendance\OfficeAttendanceRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class SalaryCalculator
{
    public function __construct(private OfficeAttendanceReport $attendance) {}

    public function calculate(Employee $employee, string $month, float $otherDeductions = 0, ?array $attendanceReport = null): array
    {
        $start = CarbonImmutable::parse($month.'-01');
        $end = $start->endOfMonth()->startOfDay();
        $config = SalaryConfiguration::where('employee_id', $employee->id)
            ->whereDate('effective_month', '<=', $start->toDateString())
            ->latest('effective_month')->first();
        if (! $config || $config->status !== 'Active') {
            throw ValidationException::withMessages(['salary' => 'An active salary configuration is required for '.$employee->name.' in '.$month.'.']);
        }

        $from = $start->max($employee->joining_date);
        if ($from->greaterThan($end)) {
            throw ValidationException::withMessages(['salary' => 'Employee has not joined in this month.']);
        }
        $divisor = OfficeAttendanceRules::MONTHLY_SALARY_DAYS;
        if (! $config->working_minutes) {
            throw ValidationException::withMessages(['salary' => 'Working minutes must be positive.']);
        }

        // Calculate monetary amounts in paise and round each category once.
        $basic = (int) round((float) $config->basic_salary * 100);
        $daily = $basic / $divisor;
        $perMinute = $daily / $config->working_minutes;
        $eligibleDays = (int) $from->diffInDays($end) + 1;
        $report = $attendanceReport ?? $this->attendance->build($employee, $month);
        $earnedBasic = (int) round($daily * min($report['recorded_days'], $divisor));
        $deductions = array_map(fn ($units) => (int) round($units * $daily), $report['deduction_units']);
        $deductions['other'] = (int) round($otherDeductions * 100);
        $advanceTotal = $this->sumAdvances($employee, $start, $end);
        $deductions['advance'] = $advanceTotal;
        $total = array_sum($deductions);
        $sundayBonus = (int) round($report['sunday_extra_units'] * $daily);

        return array_merge(Arr::except($report, ['records', 'sundays_worked', 'recorded_attendance']), [
            'days' => $report['recorded_attendance'],
            'employee' => $employee->only(['id', 'employee_code', 'name', 'department', 'designation', 'joining_date']),
            'month' => $month,
            'configuration' => array_replace(Arr::except($config->toArray(), ['sunday_incentive', 'late_charge_minutes']), [
                'reporting_time' => OfficeAttendanceRules::REPORTING_TIME,
                'sunday_reporting_time' => OfficeAttendanceRules::SUNDAY_REPORTING_TIME,
                'permission_minutes' => OfficeAttendanceRules::MONTHLY_PERMISSION_MINUTES,
                'cl_allowance' => OfficeAttendanceRules::MONTHLY_CASUAL_LEAVE,
                'cl_period' => 'monthly',
                'divisor_method' => 'fixed',
                'fixed_divisor' => $divisor,
                'late_arrivals_per_deduction_day' => OfficeAttendanceRules::LATE_ARRIVALS_PER_DEDUCTION_DAY,
                'sunday_pay_multiplier' => OfficeAttendanceRules::SUNDAY_PAY_MULTIPLIER,
            ]),
            'divisor' => $divisor, 'basic_salary' => $basic, 'earned_basic' => $earnedBasic,
            'eligible_days' => $eligibleDays,
            'daily_salary' => round($daily / 100, 6), 'per_minute_salary' => round($perMinute / 100, 6),
            'sunday_incentive' => $sundayBonus, 'cl_prior_used' => 0,
            'deductions' => $deductions, 'total_deductions' => $total,
            'advance_total' => $advanceTotal,
            'payable_salary' => max(0, $earnedBasic + $sundayBonus - $total),
            'calculated_at' => now()->toIso8601String(), 'calculation_version' => 9,
        ]);
    }

    public function advanceTotal(Employee $employee, string $month): int
    {
        $start = CarbonImmutable::parse($month.'-01');

        return $this->sumAdvances($employee, $start, $start->endOfMonth()->startOfDay());
    }

    private function sumAdvances(Employee $employee, CarbonImmutable $start, CarbonImmutable $end): int
    {
        return (int) SalaryAdvance::where('employee_id', $employee->id)
            ->whereBetween('advance_date', [$start->toDateString(), $end->toDateString()])
            ->get(['amount'])
            ->sum(fn ($advance) => (int) round((float) $advance->amount * 100));
    }
}
