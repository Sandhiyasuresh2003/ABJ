@extends('layouts.app')
@section('title', 'New Attendance')
@section('breadcrumb', 'New Attendance')
@section('heading', 'New Attendance')

@section('content')
@php
    $today = now('Asia/Kolkata')->toDateString();
@endphp
<form method="GET" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-soft">
    @if ($managing)
        <label class="text-sm font-semibold">
            Employee
            <select name="employee_id" class="field mt-1">
                @foreach ($employees as $option)
                    <option value="{{ $option->id }}" @selected($option->id === $employee?->id)>{{ $option->name }} ({{ $option->employee_code }})</option>
                @endforeach
            </select>
        </label>
    @endif
    <label class="text-sm font-semibold">
        Month
        <input type="month" name="month" value="{{ $month }}" class="field mt-1" required>
    </label>
    <button class="btn btn-light">View month</button>
    @if ($managing && $employee)
        <a class="btn btn-light sm:ml-auto" href="{{ route('new-attendance.print', ['employee' => $employee, 'month' => $month]) }}">Print attendance &amp; salary</a>
        <a class="btn btn-primary" href="{{ route('new-attendance.create', [
            'employee_id' => $employee->id,
            'date' => $month === substr($today, 0, 7) ? $today : $month.'-01',
        ]) }}">Record attendance</a>
    @endif
</form>

@if ($report && $report['days'])
    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4">
        @foreach ([
            'Total working days (salary basis)' => $report['working_days'],
            'Scheduled workdays' => $report['scheduled_working_days'],
            'Days worked' => $report['present_days'],
            'Late arrivals' => $report['late_arrivals'],
            'Approved permissions' => $report['permission_count'].' · '.$report['permission_used'].' min',
            'Permission remaining' => $report['permission_balance'].' of '.$report['permission_allowance'].' min',
            'Paid casual leave left' => $report['cl_balance'].' day',
            'Unpaid leave' => $report['unpaid_leave_days'],
            'Sundays worked' => $report['sunday_attendance'],
            'Salary advance received (INR)' => number_format($advanceTotal / 100, 2),
        ] as $label => $value)
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-soft">
                <p class="text-xs font-medium text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-xl font-bold text-navy-950">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    @if ($managing)
        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-soft">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-bold text-navy-950">{{ $statement?->status === 'Finalized' ? 'Finalized salary' : 'Salary preview' }}</h2>
                <a class="btn btn-light" href="{{ route('salary.configure', ['employee' => $employee, 'month' => $month, 'from' => 'attendance']) }}">
                    {{ $salary ? 'Edit original salary' : 'Set original salary' }}
                </a>
            </div>
            @if ($salary)
                <dl class="mt-4 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
                    @foreach ([
                        'Original monthly salary' => $salary['basic_salary'] / 100,
                        'Daily salary' => $salary['daily_salary'],
                        'Earned basic salary' => $salary['earned_basic'] / 100,
                        'Sunday extra pay' => $salary['sunday_incentive'] / 100,
                        'Late deduction' => ($salary['deductions']['late'] ?? 0) / 100,
                        ...(isset($salary['deductions']['permission']) ? ['Permission deduction' => $salary['deductions']['permission'] / 100] : []),
                        'Total deductions' => $salary['total_deductions'] / 100,
                        'Payable salary' => $salary['payable_salary'] / 100,
                    ] as $label => $amount)
                        <div>
                            <dt class="text-xs text-slate-500">{{ $label }}</dt>
                            <dd class="mt-1 font-semibold">₹{{ number_format($amount, 2) }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if (isset($salary['recorded_days']))
                    <p class="mt-3 text-sm text-slate-600">
                        Calculated from {{ $salary['recorded_days'] }} attendance entries through {{ \Carbon\CarbonImmutable::parse($salary['calculated_through'])->format('d M Y') }}.
                        {{ $salary['late_arrivals'] }} late arrivals resulted in {{ $salary['deduction_units']['late'] }} day(s) of salary deducted.
                    </p>
                @endif
            @elseif ($salaryError)
                <p class="mt-3 text-sm text-slate-600">{{ $salaryError }}</p>
            @endif
        </section>
    @endif

    <p class="text-sm text-slate-600">Reporting time is 10:30 AM on Sundays and 10:00 AM Monday through Saturday. Pending and approved permissions that cover a late arrival exclude it from the late count. Every two counted late arrivals in a month deduct one day of salary. Sunday work earns double pay when no week off is taken in the same Monday–Sunday week.</p>
    <p class="text-sm text-slate-600">Approved permission is paid time and uses the monthly permission allowance.</p>

    @if ($report['weekly_offs_due'] || $report['conflicts'])
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <h2 class="font-bold">Attendance needs review</h2>
            <ul class="mt-2 list-inside list-disc">
                @foreach ($report['weekly_offs_due'] as $sunday)
                    @php
                        $workDate = \Carbon\CarbonImmutable::parse($sunday);
                    @endphp
                    <li>
                        Sunday {{ $workDate->format('d M') }} earned a paid week off.
                        @if ($managing)
                            If taken, record <strong>Week Off</strong> from {{ $workDate->subDays(6)->format('d M') }}
                            through {{ $workDate->subDay()->format('d M') }} to remove Sunday extra pay.
                        @else
                            Your week off is pending.
                        @endif
                    </li>
                @endforeach
                @foreach ($report['conflicts'] as $conflict)
                    <li>{{ $conflict }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-soft">
        <table class="w-full min-w-[640px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th scope="col" class="p-4">Date</th>
                    <th scope="col" class="p-4">Check in</th>
                    <th scope="col" class="p-4">Check out</th>
                    <th scope="col" class="p-4">Status</th>
                    <th scope="col" class="p-4">Office rules</th>
                    @if ($managing)<th scope="col" class="p-4">Actions</th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($report['days'] as $day)
                    @php
                        $record = $report['records']->get($day['date']);
                        $status = $day['status'] === 'Missing' && $day['date'] > $today ? 'Upcoming' : $day['status'];
                    @endphp
                    <tr>
                        <th scope="row" class="whitespace-nowrap p-4 font-semibold">{{ \Carbon\CarbonImmutable::parse($day['date'])->format('D, d M') }}</th>
                        <td class="p-4">{{ $day['check_in'] ? substr($day['check_in'], 0, 5) : '—' }}</td>
                        <td class="p-4">{{ $day['check_out'] ? substr($day['check_out'], 0, 5) : '—' }}</td>
                        <td class="p-4">
                            <span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold {{ $day['late'] || $status === 'Unpaid Leave' ? 'bg-amber-50 text-amber-900' : 'bg-slate-100 text-slate-700' }}">
                                {{ $status }}@if ($day['late'] && $status !== 'Late') · Late @endif
                            </span>
                        </td>
                        <td class="p-4 text-slate-600">
                            @if (isset($report['sundays_with_week_off'][$day['date']]))
                                <span class="block">Week off taken · no Sunday extra pay</span>
                            @elseif (isset($report['sundays_worked'][$day['date']]))
                                <span class="block">2× pay for time worked</span>
                            @endif
                            @if (isset($report['permission_minutes_by_date'][$day['date']]))
                                <span class="block">Approved permission · {{ $report['permission_minutes_by_date'][$day['date']] }} min</span>
                            @elseif ($day['approved_permission'])
                                <span class="block">Approved permission</span>
                            @endif
                        </td>
                        @if ($managing)
                            <td class="p-4">
                                @if ($record)
                                    <div class="flex gap-2">
                                        <a class="btn btn-light !px-3 !py-2 !text-xs" href="{{ route('new-attendance.edit', $record) }}">Edit</a>
                                        <form method="POST" action="{{ route('new-attendance.destroy', $record) }}" onsubmit="return confirm('Delete this attendance record?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-danger !px-3 !py-2 !text-xs">Delete</button>
                                        </form>
                                    </div>
                                @else
                                    <a class="btn btn-light !px-3 !py-2 !text-xs" href="{{ route('new-attendance.create', ['employee_id' => $employee->id, 'date' => $day['date']]) }}">Record</a>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@else
    <p class="rounded-2xl border border-slate-200 bg-white p-6 text-sm text-slate-600">
        @if ($employee)
            This month is before the employee’s joining date.
        @elseif ($managing)
            Add an employee before recording attendance.
        @else
            No employee record is linked to your account.
        @endif
    </p>
@endif
@endsection
