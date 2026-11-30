@extends('layouts.app')
@section('title', 'Employee Salary Management')
@section('heading', 'Employee Salary Management')
@section('breadcrumb', 'Salary')
@section('content')
<div class="page-intro flex flex-wrap items-center justify-between gap-4">
    <div><h2 class="text-xl font-bold">Monthly payroll</h2><p class="mt-1 text-sm">Configure salary rules, review attendance and finalize monthly statements.</p></div>
    <div class="flex flex-wrap gap-2">
        <form method="GET" class="salary-screen-only flex gap-2"><input aria-label="Salary month" class="field" type="month" name="month" value="{{ $month }}" required><button class="btn btn-primary">View</button></form>
        <button type="button" class="btn btn-light salary-screen-only" onclick="window.print()">Print / Download</button>
        <p class="salary-print-only">Salary summary · {{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }}</p>
    </div>
</div>
<div class="salary-screen-only flex flex-wrap gap-2"><a class="btn btn-light" href="{{ route('salary.advances', ['month' => $month]) }}">Manage salary advances</a><a class="btn btn-light" href="{{ route('permissions.index') }}">Review permissions</a><a class="btn btn-light" href="{{ route('leaves.index') }}">Review leave</a></div>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
@foreach($metrics as $label => $value)
<div class="rounded-xl border bg-white p-4"><p class="text-xs text-slate-500">{{ $label }} (INR)</p><p class="mt-2 text-2xl font-bold">{{ number_format($value / 100, 2) }}</p></div>
@endforeach
</div>
<p class="text-sm text-slate-600">Draft figures are previews. Missing attendance and conflicting leave must be resolved before finalization. Salary rules carry forward from their effective month. Payroll totals exclude employees without an active configuration; salary advances include all advances recorded in the selected month.</p>
<section class="overflow-hidden rounded-2xl border bg-white"><div class="overflow-x-auto"><table class="w-full min-w-[1900px] text-left text-sm"><thead class="bg-slate-50"><tr>
@foreach(['Employee / ID','Basic (INR)','Sunday extra pay','Total working days','Days worked','Sundays','Late arrivals','Late deduction (INR)','Permission used','Permission balance','CL used / balance','Week Off','Absent','Advances (INR)','Deductions','Payable','Status / Payment','Actions'] as $heading)<th class="p-3">{{ $heading }}</th>@endforeach
</tr></thead><tbody class="divide-y">
@forelse($rows as $row)
@php($s = $row['snapshot'])
<tr><td class="p-3"><strong>{{ $row['employee']->name }}</strong><br>{{ $row['employee']->employee_code }}</td>
@if($s)
<td class="p-3">{{ number_format($s['basic_salary']/100,2) }}</td><td class="p-3">{{ number_format($s['sunday_incentive']/100,2) }}</td><td class="p-3">{{ ($s['calculation_version'] ?? 1) >= 4 ? $s['working_days'] : '—' }}</td><td class="p-3">{{ $s['present_days'] }}</td><td class="p-3">{{ $s['sunday_attendance'] }}/{{ $s['sundays'] }}</td><td class="p-3">{{ $s['late_arrivals'] }}</td><td class="p-3">{{ number_format(($s['deductions']['late'] ?? 0)/100,2) }}</td><td class="p-3">{{ $s['permission_used'] }} min</td><td class="p-3">{{ $s['permission_balance'] }} min</td><td class="p-3">{{ $s['cl_used'] }} / {{ $s['cl_balance'] }}</td><td class="p-3">{{ $s['week_off_days'] }}</td><td class="p-3">{{ $s['absent_days'] }}</td><td class="p-3">{{ number_format(($s['advance_total'] ?? 0)/100,2) }}</td><td class="p-3">{{ number_format($s['total_deductions']/100,2) }}</td><td class="p-3 font-bold">{{ number_format($s['payable_salary']/100,2) }}</td>
@else<td colspan="15" class="p-3 text-amber-800">{{ $row['error'] }}</td>@endif
<td class="p-3">{{ $row['statement']?->status ?? 'Preview' }} / {{ $row['statement']?->payment_status ?? 'Pending' }}@if($s && $s['missing_days'])<p class="text-amber-800">{{ $s['missing_days'] }} missing days</p>@endif</td>
<td class="space-y-2 p-3"><a class="btn btn-light" href="{{ route('salary.configure', [$row['employee'], 'month' => $month]) }}">Edit salary configuration</a>
@if($s)<form method="POST" action="{{ route('salary.generate', $row['employee']) }}">@csrf<input type="hidden" name="month" value="{{ $month }}"><button class="btn btn-primary">{{ $row['statement']?->status === 'Finalized' ? 'View statement' : 'Generate / refresh statement' }}</button></form>@endif
</td></tr>
@empty<tr><td colspan="18" class="p-6">No employees found.</td></tr>@endforelse
</tbody></table></div></section>
<style>
.salary-print-only { display: none; }
@media print {
    @page { size: landscape; margin: 10mm; }
    body, #app-shell, main.app-background { background: #fff !important; }
    #sidebar, #app-shell > main > header, .salary-screen-only { display: none !important; }
    #app-shell { display: block !important; min-height: 0 !important; }
    #app-shell > main { width: 100% !important; min-width: 0 !important; }
    #app-shell > main > div { max-width: none !important; padding: 0 !important; }
    .salary-print-only { display: block; margin: 0; font-size: 10pt; font-weight: 600; }
    .page-intro { padding: 0 0 8px; border: 0; box-shadow: none; background: #fff !important; }
    .page-intro h2 { font-size: 16pt; }
    .grid { grid-template-columns: repeat(5, minmax(0, 1fr)) !important; gap: 5px !important; }
    section, .rounded-xl, .rounded-2xl { box-shadow: none !important; background: #fff !important; }
    section { overflow: visible !important; }
    section > div { overflow: visible !important; }
    table { width: 100% !important; min-width: 0 !important; table-layout: auto; font-size: 7pt !important; }
    th, td { padding: 3px 2px !important; }
    th:last-child, td:last-child { display: none !important; }
    tr { break-inside: avoid; }
}
</style>
@endsection
