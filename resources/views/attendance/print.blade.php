<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $employee->employee_code }} · Attendance and salary · {{ $month }}</title>
    <style>
        @page { size: A4; margin: 13mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef2f6; color: #172435; font: 14px/1.4 system-ui, sans-serif; }
        main { width: min(100% - 24px, 920px); margin: 24px auto; padding: 28px; background: #fff; }
        h1 { margin: 5px 0 8px; font-size: 1.8em; line-height: 1.15; }
        h2 { margin: 20px 0 6px; font-size: 1.25em; }
        p { margin: 0 0 6px; }
        header { padding-bottom: 10px; border-bottom: 2px solid #172435; }
        .toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px; }
        .toolbar a { color: inherit; }
        button { border: 0; border-radius: 5px; padding: 8px 14px; background: #172435; color: white; font: inherit; cursor: pointer; }
        .muted { color: #46586b; }
        dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px 16px; margin: 10px 0; }
        dt { color: #46586b; font-size: .85em; }
        dd { margin: 0; font-weight: 650; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        caption { padding: 3px 0; text-align: left; font-weight: 650; }
        th, td { padding: 4px 7px; vertical-align: top; border-bottom: 1px solid #c8d1db; text-align: left; }
        thead th { border-bottom: 2px solid #8290a0; }
        .number { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .nowrap { white-space: nowrap; }
        .payable th, .payable td { border-top: 2px solid #172435; color: #172435; font-weight: 750; }
        .table-scroll { overflow-x: auto; }
        @media print {
            body { background: white; font-size: 9pt; }
            main { width: auto; margin: 0; padding: 0; }
            .toolbar { display: none; }
            h2, caption { break-after: avoid; }
            thead { display: table-header-group; }
            tr, dl { break-inside: avoid; }
            .table-scroll { overflow: visible; }
        }
    </style>
</head>
<body>
@php
    $finalized = $statement?->status === 'Finalized';
    $attendance = $salary ?? $report;
    $attendanceDays = $attendance['recorded_attendance'] ?? $attendance['days'];
    $deductionLabels = [
        'week_off' => 'Unpaid week off',
        'excess_cl' => 'Casual leave over allowance',
        'late' => 'Late attendance',
        'absence' => 'Absence',
        'half_day' => 'Half day',
        'unpaid_leave' => 'Unpaid leave',
        'other' => 'Other deductions',
        'advance' => 'Salary advance',
    ];
@endphp
<main>
    <nav class="toolbar" aria-label="Report actions">
        <a href="{{ route('new-attendance.index', ['employee_id' => $employee->id, 'month' => $month]) }}">Back to New Attendance</a>
        <button type="button" onclick="window.print()">Print report</button>
    </nav>
    <header>
        <p class="muted">ABJ Builders</p>
        <h1>Monthly attendance and salary</h1>
        <p><strong>{{ $attendance['employee']['name'] ?? $employee->name }}</strong> · {{ $attendance['employee']['employee_code'] ?? $employee->employee_code }}</p>
        <p>{{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }} · {{ $finalized ? 'Finalized statement' : ($salary ? 'Salary preview' : 'Attendance report') }}</p>
    </header>

    <section aria-labelledby="salary">
        <h2 id="salary">Salary calculation</h2>
        @if ($salary)
            <dl>
                <div><dt>Salary basis</dt><dd>{{ $salary['divisor'] }} days</dd></div>
                @if (isset($salary['recorded_days']))
                    <div><dt>Recorded days</dt><dd>{{ $salary['recorded_days'] }}</dd></div>
                    <div><dt>Calculated through</dt><dd>{{ \Carbon\CarbonImmutable::parse($salary['calculated_through'])->format('d M Y') }}</dd></div>
                    <div><dt>Late deduction days</dt><dd>{{ $salary['deduction_units']['late'] }}</dd></div>
                @else
                    <div><dt>Eligible calendar days</dt><dd>{{ $salary['eligible_days'] ?? $salary['working_days'] }}</dd></div>
                @endif
                <div><dt>Daily salary</dt><dd>₹{{ number_format($salary['daily_salary'], 2) }}</dd></div>
            </dl>
            <table>
                <thead><tr><th scope="col">Salary component</th><th scope="col" class="number">Amount (INR)</th></tr></thead>
                <tbody>
                    <tr><th scope="row">Original monthly salary</th><td class="number">{{ number_format($salary['basic_salary'] / 100, 2) }}</td></tr>
                    <tr><th scope="row">Earned basic salary</th><td class="number">{{ number_format($salary['earned_basic'] / 100, 2) }}</td></tr>
                    <tr><th scope="row">{{ ($salary['calculation_version'] ?? 1) >= 2 ? 'Sunday extra pay' : 'Sunday incentive' }}</th><td class="number">{{ number_format($salary['sunday_incentive'] / 100, 2) }}</td></tr>
                    @foreach ($salary['deductions'] as $type => $amount)
                        @if ($amount || in_array($type, ['late', 'permission'], true))
                            <tr>
                                <th scope="row">
                                    @if ($type === 'permission')
                                        Permission deduction ({{ $salary['permission_minutes_charged'] }} min)
                                    @elseif ($type === 'late')
                                        Late deduction
                                    @else
                                        {{ $deductionLabels[$type] ?? str($type)->headline() }}
                                    @endif
                                </th>
                                <td class="number">{{ $amount ? '−' : '' }}{{ number_format($amount / 100, 2) }}</td>
                            </tr>
                        @endif
                    @endforeach
                    <tr><th scope="row">Total deductions</th><td class="number">{{ number_format($salary['total_deductions'] / 100, 2) }}</td></tr>
                    <tr class="payable"><th scope="row">Payable salary</th><td class="number">{{ number_format($salary['payable_salary'] / 100, 2) }}</td></tr>
                </tbody>
            </table>
        @else
            <p>{{ $salaryError ?? 'Salary is unavailable for this month.' }}</p>
        @endif
    </section>

    <section aria-labelledby="attendance">
        <h2 id="attendance">Daily attendance</h2>
        <dl>
            @if (isset($attendance['scheduled_working_days']))
                <div><dt>Scheduled workdays</dt><dd>{{ $attendance['scheduled_working_days'] }}</dd></div>
            @endif
            <div><dt>Days worked</dt><dd>{{ $attendance['present_days'] }}</dd></div>
            <div><dt>Sundays worked</dt><dd>{{ $attendance['sunday_attendance'] }}</dd></div>
            <div><dt>Late arrivals</dt><dd>{{ $attendance['late_arrivals'] }}</dd></div>
            @if (isset($attendance['permission_count']))
                <div><dt>Approved permissions</dt><dd>{{ $attendance['permission_count'] }} · {{ $attendance['permission_used'] }} min</dd></div>
            @endif
            <div><dt>Permission remaining</dt><dd>{{ $attendance['permission_balance'] }} min</dd></div>
            <div><dt>Paid casual leave left</dt><dd>{{ $attendance['cl_balance'] }} day(s)</dd></div>
        </dl>
        @if ($attendanceDays)
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Check in</th>
                            <th scope="col">Check out</th>
                            <th scope="col">Status</th>
                            <th scope="col">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attendanceDays as $day)
                            <tr>
                                <th scope="row" class="nowrap">{{ \Carbon\CarbonImmutable::parse($day['date'])->format('D, d M') }}</th>
                                <td>{{ $day['check_in'] ? substr($day['check_in'], 0, 5) : '—' }}</td>
                                <td>{{ $day['check_out'] ? substr($day['check_out'], 0, 5) : '—' }}</td>
                                <td>
                                    {{ $day['status'] }}
                                    @if ($day['late'] && $day['status'] !== 'Late') · Late @endif
                                </td>
                                <td>
                                    @if (isset($attendance['sundays_with_week_off'][$day['date']]))
                                        <div>Week off taken · no Sunday extra pay</div>
                                    @endif
                                    @if (isset($attendance['permission_minutes_by_date'][$day['date']]))
                                        <div>Approved permission · {{ $attendance['permission_minutes_by_date'][$day['date']] }} min</div>
                                    @elseif ($day['approved_permission'])
                                        <div>Approved permission</div>
                                    @endif
                                    @if ($day['deduction'])
                                        <div>{{ $deductionLabels[$day['deduction']] ?? str($day['deduction'])->headline() }} · {{ $day['deduction_units'] }} day(s)</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($attendance['conflicts'])
                <h2>Attendance needs review</h2>
                @foreach ($attendance['conflicts'] as $conflict)<p>{{ $conflict }}</p>@endforeach
            @endif
        @else
            <p>No attendance entries were recorded for the selected month through the calculation date.</p>
        @endif
    </section>
</main>
</body>
</html>
