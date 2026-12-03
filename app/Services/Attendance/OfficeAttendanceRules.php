<?php

namespace App\Services\Attendance;

use App\Models\Employee;
use App\Models\PermissionRequest;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class OfficeAttendanceRules
{
    public const REPORTING_TIME = '10:00';
    public const SUNDAY_REPORTING_TIME = '10:30';
    public const MONTHLY_PERMISSION_MINUTES = 120;
    public const MIN_PERMISSION_MINUTES = 30;
    public const MAX_PERMISSION_MINUTES = 120;
    public const MONTHLY_CASUAL_LEAVE = 1;
    public const MONTHLY_SALARY_DAYS = 30;
    public const LATE_ARRIVALS_PER_DEDUCTION_DAY = 2;
    public const SUNDAY_PAY_MULTIPLIER = 2;
    public const WORKED_STATUSES = ['Present', 'Late', 'Permission', 'Half Day'];

    public static function reportingTime(CarbonInterface $date): string
    {
        return $date->isSunday() ? self::SUNDAY_REPORTING_TIME : self::REPORTING_TIME;
    }

    public static function arrivalStatus(string $checkIn, CarbonInterface $date): string
    {
        return substr($checkIn, 0, 5) > self::reportingTime($date) ? 'Late' : 'Present';
    }

    public function validatePermissionDuration(PermissionRequest $permission): void
    {
        if ($permission->duration_minutes < self::MIN_PERMISSION_MINUTES || $permission->duration_minutes > self::MAX_PERMISSION_MINUTES) {
            throw ValidationException::withMessages([
                'end_time' => 'A permission request must be between '.self::MIN_PERMISSION_MINUTES.' and '.self::MAX_PERMISSION_MINUTES.' minutes.',
            ]);
        }
    }

    // The caller holds the employee row lock until the approval or approved edit is committed.
    public function validatePermissionApproval(Employee $employee, PermissionRequest $permission): void
    {
        $this->validatePermissionDuration($permission);
        $month = CarbonImmutable::instance($permission->permission_date)->startOfMonth();
        $approvedMinutes = $employee->permissionRequests()
            ->where('status', 'Approved')
            ->whereDate('permission_date', '>=', $month->toDateString())
            ->whereDate('permission_date', '<=', $month->endOfMonth()->toDateString())
            ->when($permission->exists, fn ($query) => $query->where('id', '!=', $permission->id))
            ->get()
            ->sum('duration_minutes');

        if ($approvedMinutes + $permission->duration_minutes > self::MONTHLY_PERMISSION_MINUTES) {
            throw ValidationException::withMessages([
                'status' => 'This request exceeds the employee’s '.self::MONTHLY_PERMISSION_MINUTES.'-minute permission allowance for the month.',
            ]);
        }
    }
}
