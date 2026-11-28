<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\Attendance\OfficeAttendanceRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $date = $request->query('date', now()->toDateString());
        $records = Attendance::with('employee')->whereDate('attendance_date', $date)->latest()->paginate(20)->withQueryString();
        return view('attendance.index', compact('records', 'date'));
    }

    public function create(Request $request): View
    {
        $officeAttendance = $request->routeIs('new-attendance.*');
        $defaults = $officeAttendance ? $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]) : [];
        $record = new Attendance([
            'employee_id' => $defaults['employee_id'] ?? null,
            'attendance_date' => $defaults['date'] ?? null,
        ]);

        return view('attendance.form', [
            'record' => $record,
            'employees' => Employee::when(! $officeAttendance, fn ($query) => $query->where('employment_status', 'Active'))->orderBy('name')->get(),
            'editing' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Attendance());
    }

    public function edit(Attendance $attendance): View
    {
        return view('attendance.form', ['record' => $attendance, 'employees' => Employee::orderBy('name')->get(), 'editing' => true]);
    }

    public function update(Request $request, Attendance $attendance): RedirectResponse
    {
        return $this->save($request, $attendance);
    }

    public function destroy(Request $request, Attendance $attendance): RedirectResponse
    {
        $attendance->delete();

        if ($request->routeIs('new-attendance.*')) {
            return $this->returnToIndex($request, [
                'employee_id' => $attendance->employee_id,
                'attendance_date' => $attendance->attendance_date->toDateString(),
            ])->with('success', 'Attendance record deleted.');
        }

        return back()->with('success', 'Attendance record deleted.');
    }

    private function returnToIndex(Request $request, array $data): RedirectResponse
    {
        if ($request->routeIs('new-attendance.*')) {
            return redirect()->route('new-attendance.index', [
                'employee_id' => $data['employee_id'],
                'month' => substr($data['attendance_date'], 0, 7),
            ]);
        }

        return redirect()->route('attendance.index', ['date' => $data['attendance_date']]);
    }

    private function save(Request $request, Attendance $attendance): RedirectResponse
    {
        $officeAttendance = $request->routeIs('new-attendance.*');
        $data = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'attendance_date' => ['required', $officeAttendance ? 'date_format:Y-m-d' : 'date'],
            'check_in' => [
                'nullable', 'date_format:H:i',
                Rule::requiredIf($officeAttendance && in_array($request->input('status'), OfficeAttendanceRules::WORKED_STATUSES, true)),
            ],
            'check_out' => ['nullable', 'date_format:H:i', 'after:check_in'],
            'status' => ['required', Rule::in(['Present', 'Late', 'Absent', 'Half Day', 'Leave', 'Permission', 'Casual Leave', 'Week Off', 'Holiday'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $employee = Employee::findOrFail($data['employee_id']);
        $date = CarbonImmutable::parse($data['attendance_date'])->startOfDay();
        if ($officeAttendance && $date->lt($employee->joining_date)) {
            throw ValidationException::withMessages(['attendance_date' => 'Attendance cannot be recorded before the employee’s joining date.']);
        }
        $duplicate = $employee->attendanceRecords()->whereDate('attendance_date', $date->toDateString())
            ->when($attendance->exists, fn ($query) => $query->where('id', '!=', $attendance->id))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['attendance_date' => 'Attendance has already been recorded for this employee and date.']);
        }
        if (in_array($data['status'], ['Present', 'Late'], true) && ! empty($data['check_in'])) {
            $data['status'] = OfficeAttendanceRules::arrivalStatus($data['check_in'], $date);
        }
        $data['attendance_date'] = $date->toDateString();
        $message = $attendance->exists ? 'Attendance updated.' : 'Attendance saved.';
        try {
            $attendance->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['attendance_date' => 'Attendance has already been recorded for this employee and date.']);
        }

        return $this->returnToIndex($request, $data)->with('success', $message);
    }
}
