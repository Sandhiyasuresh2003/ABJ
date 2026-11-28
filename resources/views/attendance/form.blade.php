@extends('layouts.app')
@php
    $officeAttendance = request()->routeIs('new-attendance.*');
    $routePrefix = $officeAttendance ? 'new-attendance' : 'attendance';
    $employeeId = old('employee_id', $record->employee_id);
    $date = old('attendance_date', $record->attendance_date?->toDateString() ?? now($officeAttendance ? 'Asia/Kolkata' : null)->toDateString());
    $indexFilters = $officeAttendance ? array_filter(['employee_id' => $employeeId, 'month' => substr($date, 0, 7)]) : [];
@endphp
@section('title', $editing ? 'Edit attendance' : 'Record attendance')
@section('breadcrumb', $officeAttendance ? 'New Attendance' : 'Attendance')
@section('heading', $editing ? 'Edit attendance' : 'Record attendance')

@section('content')
<div class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-5 shadow-soft sm:p-8">
    <form method="POST" action="{{ $editing ? route($routePrefix.'.update', $record) : route($routePrefix.'.store') }}">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <label class="text-sm font-semibold sm:col-span-2">Employee *
                <select class="field mt-1.5" name="employee_id" required>
                    <option value="">Select employee</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected($employeeId == $employee->id)>{{ $employee->employee_code }} — {{ $employee->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-semibold">Date *
                <input class="field mt-1.5" type="date" name="attendance_date" value="{{ $date }}" required>
            </label>
            <label class="text-sm font-semibold">Status *
                <select class="field mt-1.5" name="status" required>
                    @foreach (['Present', 'Late', 'Absent', 'Half Day', 'Leave', 'Permission', 'Casual Leave', 'Week Off', 'Holiday'] as $status)
                        <option @selected(old('status', $record->status ?? 'Present') === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-semibold">Check-in time
                <input class="field mt-1.5" type="time" name="check_in" value="{{ old('check_in', substr($record->check_in ?? '', 0, 5)) }}">
                @if ($officeAttendance)
                    <span class="mt-1 block text-xs font-normal text-slate-500">Required for worked days. Reporting time is 10:30 AM on Sundays and 10:00 AM Monday through Saturday.</span>
                @endif
            </label>
            <label class="text-sm font-semibold">Check-out time
                <input class="field mt-1.5" type="time" name="check_out" value="{{ old('check_out', substr($record->check_out ?? '', 0, 5)) }}">
            </label>
            <label class="text-sm font-semibold sm:col-span-2">Notes
                <textarea class="field mt-1.5" rows="3" name="notes" maxlength="1000">{{ old('notes', $record->notes) }}</textarea>
            </label>
        </div>
        <div class="mt-6 flex justify-end gap-3">
            <a class="btn btn-light" href="{{ route($routePrefix.'.index', $indexFilters) }}">Cancel</a>
            <button class="btn btn-primary">Save attendance</button>
        </div>
    </form>
</div>
@endsection
