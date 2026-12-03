<?php

namespace App\Services\Attendance;

use App\Models\Employee;
use App\Models\PermissionRequest;
use Carbon\CarbonImmutable;

class OfficeAttendanceReport
{
    public function build(Employee $employee, string $month): array
    {
        $start = CarbonImmutable::parse($month.'-01');
        $end = $start->endOfMonth()->startOfDay();
        $from = $start->max(CarbonImmutable::parse($employee->joining_date)->startOfDay());
        $today = CarbonImmutable::today('Asia/Kolkata')->toDateString();
        $calculatedThrough = min($today, $end->toDateString());
        // Include adjacent dates so that a Monday–Sunday week can span two months.
        $weekStart = $from->startOfWeek(CarbonImmutable::MONDAY)->max($employee->joining_date);
        $weekEnd = $end->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();
        $records = $employee->attendanceRecords()
            ->whereDate('attendance_date', '>=', $weekStart->toDateString())
            ->whereDate('attendance_date', '<=', $weekEnd->toDateString())
            ->get()->keyBy(fn ($record) => $record->attendance_date->toDateString());
        $leaves = $employee->leaveRequests()
            ->whereDate('start_date', '<=', $weekEnd->toDateString())
            ->whereDate('end_date', '>=', $weekStart->toDateString())
            ->get();
        $permissions = $employee->permissionRequests()
            ->whereDate('permission_date', '>=', $from->toDateString())
            ->whereDate('permission_date', '<=', $end->toDateString())
            ->orderBy('permission_date')->orderBy('start_time')->orderBy('id')->get();
        $pendingPermissions = $permissions->where('status', 'Pending')
            ->groupBy(fn (PermissionRequest $permission) => $permission->permission_date->toDateString());

        $leaveTypes = [];
        foreach ($leaves->where('status', 'Approved') as $leave) {
            $first = $weekStart->max($leave->start_date);
            $last = $weekEnd->min($leave->end_date);
            for ($date = $first; $date->lessThanOrEqualTo($last); $date = $date->addDay()) {
                $leaveTypes[$date->toDateString()][$leave->leave_type] = true;
            }
        }

        $permissionUsed = 0;
        $permissionCount = 0;
        $acceptedPermissions = [];
        $conflicts = [];
        foreach ($permissions->where('status', 'Approved') as $permission) {
            $key = $permission->permission_date->toDateString();
            $minutes = $permission->duration_minutes;
            if ($minutes < OfficeAttendanceRules::MIN_PERMISSION_MINUTES || $minutes > OfficeAttendanceRules::MAX_PERMISSION_MINUTES
                || $permissionUsed + $minutes > OfficeAttendanceRules::MONTHLY_PERMISSION_MINUTES) {
                $conflicts[] = $key.' · Approved permission exceeds the office limits.';
                continue;
            }
            $permissionUsed += $minutes;
            $permissionCount++;
            $acceptedPermissions[$key][] = $permission;
        }

        $weeklyOffs = [];
        $sundaysWorked = [];
        foreach ($records as $key => $record) {
            if ($key > $today) {
                continue;
            }
            if ($record->attendance_date->isSunday() && ! isset($leaveTypes[$key]) && $record->check_in
                && in_array($record->status, OfficeAttendanceRules::WORKED_STATUSES, true)) {
                $sundaysWorked[$key] = $record->status === 'Half Day' ? 0.5 : 1;
            }
            if ($record->status === 'Week Off' && ! $record->attendance_date->isSunday() && ! isset($leaveTypes[$key])) {
                $sunday = CarbonImmutable::instance($record->attendance_date)->endOfWeek(CarbonImmutable::SUNDAY)->toDateString();
                $weeklyOffs[$sunday][] = $key;
            }
        }
        $paidWeeklyOffs = [];
        $sundaysWithWeekOff = [];
        $weeklyOffsDue = [];
        foreach (array_keys($sundaysWorked) as $sunday) {
            $candidates = $weeklyOffs[$sunday] ?? [];
            sort($candidates);
            if ($candidates !== []) {
                $paidWeeklyOffs[$candidates[0]] = true;
                $sundaysWithWeekOff[$sunday] = $candidates[0];
            } elseif ($sunday >= $from->toDateString() && $sunday <= $end->toDateString()) {
                $weeklyOffsDue[] = $sunday;
            }
        }

        $counts = array_fill_keys([
            'scheduled_working_days', 'present_days', 'sunday_attendance', 'sundays', 'late_arrivals', 'cl_used',
            'week_off_days', 'paid_week_off_days', 'absent_days', 'missing_days', 'unpaid_leave_days',
        ], 0);
        $deductions = array_fill_keys(['week_off', 'excess_cl', 'late', 'absence', 'half_day', 'unpaid_leave'], 0);
        $days = [];
        $recordedAttendance = [];
        $permissionMinutesByDate = [];
        $sundayExtraUnits = 0;

        for ($date = $from; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            $key = $date->toDateString();
            $record = $records->get($key);
            $status = $record?->status;
            $includedInPayroll = $record !== null && $key <= $calculatedThrough;
            $worked = $includedInPayroll && in_array($status, OfficeAttendanceRules::WORKED_STATUSES, true);
            $arrivalStatus = $worked && $record->check_in ? OfficeAttendanceRules::arrivalStatus($record->check_in, $date) : null;
            $approvedForDate = $acceptedPermissions[$key] ?? [];
            $pendingForDate = $pendingPermissions->get($key);
            $late = $arrivalStatus === 'Late';
            $approvedPermission = $worked && $approvedForDate !== [];
            $coveredArrivalStatus = null;
            if ($late) {
                $reportingTime = OfficeAttendanceRules::reportingTime($date);
                if ($this->coversArrival($approvedForDate, $reportingTime, $record->check_in)) {
                    $coveredArrivalStatus = 'Permission';
                } elseif ($this->coversArrival($pendingForDate ?? [], $reportingTime, $record->check_in)) {
                    $coveredArrivalStatus = 'Permission Pending';
                }
                $late = $coveredArrivalStatus === null;
            }
            $approvedLeave = $includedInPayroll ? ($leaveTypes[$key] ?? []) : [];
            $casualLeave = isset($approvedLeave['Casual Leave']) || $status === 'Casual Leave';
            $counts['sundays'] += (int) $date->isSunday();
            if ($date->isSunday() ? isset($sundaysWorked[$key]) : ! in_array($status, ['Holiday', 'Week Off'], true)) {
                $counts['scheduled_working_days']++;
            }
            $deduction = null;
            $units = 0;

            if ($approvedLeave && $record && ! in_array($status, ['Casual Leave', 'Leave'], true)) {
                $conflicts[] = $key.' · Attendance conflicts with approved leave.';
            }
            if (count($approvedLeave) > 1 || ($status === 'Casual Leave' && $approvedLeave && ! isset($approvedLeave['Casual Leave']))) {
                $conflicts[] = $key.' · Conflicting leave types.';
            }
            if ($worked && ! $record->check_in) {
                $conflicts[] = $key.' · Check-in time required.';
            }
            if ($includedInPayroll && $status === 'Permission' && ! $late && ! $approvedPermission && ! $pendingForDate) {
                $conflicts[] = $key.' · Permission attendance requires a pending or approved request for this date.';
            }

            if ($key > $calculatedThrough) {
                $status ??= $date->isSunday() ? 'Sunday Off' : 'Upcoming';
            } elseif ($casualLeave) {
                $status = 'Casual Leave';
                if (++$counts['cl_used'] > OfficeAttendanceRules::MONTHLY_CASUAL_LEAVE) {
                    $status = 'Unpaid Leave';
                    $deduction = 'excess_cl';
                    $units = 1;
                }
            } elseif ($approvedLeave || $status === 'Leave') {
                $status = 'Unpaid Leave';
                $deduction = 'unpaid_leave';
                $units = 1;
            } elseif ($status === 'Week Off') {
                $counts['week_off_days']++;
                if (isset($paidWeeklyOffs[$key]) || $date->isSunday()) {
                    $counts['paid_week_off_days']++;
                    $status = 'Paid Week Off';
                } else {
                    $deduction = 'week_off';
                    $units = 1;
                }
            } elseif ($status === 'Absent') {
                $counts['absent_days']++;
                $deduction = 'absence';
                $units = 1;
            } elseif ($worked) {
                $counts['present_days'] += $status === 'Half Day' ? 0.5 : 1;
                $counts['late_arrivals'] += (int) $late;
                if ($approvedPermission && $record->check_in) {
                    $permissionMinutesByDate[$key] = $this->permissionMinutes($approvedForDate);
                }
                if ($status !== 'Half Day' && $arrivalStatus !== null) {
                    $status = match (true) {
                        $coveredArrivalStatus !== null => $coveredArrivalStatus,
                        $late => 'Late',
                        $status === 'Permission' && ! $approvedPermission && $pendingForDate !== null => 'Permission Pending',
                        $status === 'Permission' => 'Permission',
                        default => 'Present',
                    };
                }
                if ($status === 'Half Day') {
                    $deduction = 'half_day';
                    $units = 0.5;
                }
                if (isset($sundaysWorked[$key])) {
                    $counts['sunday_attendance']++;
                    if (! isset($sundaysWithWeekOff[$key])) {
                        $sundayExtraUnits += $sundaysWorked[$key] * (OfficeAttendanceRules::SUNDAY_PAY_MULTIPLIER - 1);
                    }
                }
            } elseif ($status === null && $date->isSunday()) {
                $status = 'Sunday Off';
            } elseif ($status !== 'Holiday') {
                $counts['missing_days']++;
                $status = 'Missing';
            }

            $counts['unpaid_leave_days'] += (int) ($includedInPayroll && $status === 'Unpaid Leave');
            if ($deduction !== null) {
                $deductions[$deduction] += $units;
            }
            $day = [
                'date' => $key, 'status' => $status, 'check_in' => $record?->check_in,
                'check_out' => $record?->check_out, 'sunday' => $date->isSunday(), 'late' => (bool) $late,
                'approved_permission' => $approvedPermission, 'deduction' => $deduction, 'deduction_units' => $units,
            ];
            $days[] = $day;
            if ($includedInPayroll) {
                $recordedAttendance[] = $day;
            }
        }

        $deductions['late'] = intdiv($counts['late_arrivals'], OfficeAttendanceRules::LATE_ARRIVALS_PER_DEDUCTION_DAY);

        return $counts + [
            'working_days' => OfficeAttendanceRules::MONTHLY_SALARY_DAYS,
            'days' => $days, 'records' => $records, 'deduction_units' => $deductions, 'conflicts' => $conflicts,
            'recorded_attendance' => $recordedAttendance, 'recorded_days' => count($recordedAttendance),
            'calculated_through' => $calculatedThrough,
            'sunday_extra_units' => $sundayExtraUnits, 'sundays_worked' => $sundaysWorked, 'weekly_offs_due' => $weeklyOffsDue,
            'sundays_with_week_off' => $sundaysWithWeekOff,
            'permission_allowance' => OfficeAttendanceRules::MONTHLY_PERMISSION_MINUTES, 'permission_used' => $permissionUsed,
            'permission_count' => $permissionCount, 'permission_minutes_by_date' => $permissionMinutesByDate,
            'permission_balance' => OfficeAttendanceRules::MONTHLY_PERMISSION_MINUTES - $permissionUsed,
            'cl_allowance' => OfficeAttendanceRules::MONTHLY_CASUAL_LEAVE,
            'cl_balance' => max(0, OfficeAttendanceRules::MONTHLY_CASUAL_LEAVE - $counts['cl_used']),
            'permissions' => $permissions->toArray(),
            'leaves' => $leaves->filter(fn ($leave) => $leave->start_date->lte($end) && $leave->end_date->gte($from))->values()->toArray(),
        ];
    }

    /** @param iterable<PermissionRequest> $permissions */
    private function coversArrival(iterable $permissions, string $reportingTime, string $checkIn): bool
    {
        $checkInTime = substr($checkIn, 0, 5);
        foreach ($permissions as $permission) {
            if ($permission->duration_minutes >= OfficeAttendanceRules::MIN_PERMISSION_MINUTES && $permission->duration_minutes <= OfficeAttendanceRules::MAX_PERMISSION_MINUTES
                && substr($permission->start_time, 0, 5) <= $reportingTime
                && substr($permission->end_time, 0, 5) >= $checkInTime) {
                return true;
            }
        }

        return false;
    }

    /** @param list<PermissionRequest> $permissions */
    private function permissionMinutes(array $permissions): int
    {
        usort($permissions, fn ($first, $second) => $first->start_time <=> $second->start_time);
        $total = 0;
        $coveredUntil = 0;
        foreach ($permissions as $permission) {
            [$hour, $minute] = explode(':', $permission->start_time);
            $start = (int) $hour * 60 + (int) $minute;
            $end = $start + $permission->duration_minutes;
            $total += max(0, $end - max($start, $coveredUntil));
            $coveredUntil = max($end, $coveredUntil);
        }

        return $total;
    }
}
