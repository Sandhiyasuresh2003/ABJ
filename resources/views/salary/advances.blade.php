@extends('layouts.app')
@section('title', 'Salary Advances')
@section('heading', 'Salary Advances')
@section('breadcrumb', 'Salary advances')
@section('content')
<div class="page-intro flex flex-wrap items-end justify-between gap-4">
    <div><h2 class="text-xl font-bold">Employee salary advances</h2><p class="mt-1 text-sm text-slate-600">Record advances paid to employees. They are deducted from the matching month's payable salary.</p></div>
    <form method="GET" class="flex flex-wrap items-end gap-2">
        <label class="text-sm">Salary month<input class="field" type="month" name="month" value="{{ $month }}" required></label>
        <label class="text-sm">Employee<select class="field" name="employee_id"><option value="">All employees</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((string)$employeeId === (string)$employee->id)>{{ $employee->name }} · {{ $employee->employee_code }}</option>@endforeach</select></label>
        <button class="btn btn-light">View</button>
    </form>
</div>
<a class="btn btn-light" href="{{ route('salary.index', ['month' => $month]) }}">Back to monthly salary</a>
<section class="max-w-4xl rounded-2xl border bg-white p-5">
    <h3 class="font-bold">Record an advance</h3>
    <form class="mt-4 grid gap-4 sm:grid-cols-2" method="POST" action="{{ route('salary.advances.store') }}">@csrf
        <input type="hidden" name="month" value="{{ $month }}">
        <label class="text-sm font-semibold">Employee<select class="field mt-1" name="employee_id" required><option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((string)old('employee_id', $employeeId) === (string)$employee->id)>{{ $employee->name }} · {{ $employee->employee_code }}</option>@endforeach</select></label>
        <label class="text-sm font-semibold">Advance date<input class="field mt-1" type="date" name="advance_date" value="{{ old('advance_date', $month.'-01') }}" min="{{ $month }}-01" max="{{ \Carbon\CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString() }}" required></label>
        <label class="text-sm font-semibold">Amount (INR)<input class="field mt-1" type="number" name="amount" min="0.01" max="999999999" step="0.01" value="{{ old('amount') }}" required></label>
        <label class="text-sm font-semibold">Reason<input class="field mt-1" name="reason" maxlength="1000" value="{{ old('reason') }}" required></label>
        <div class="sm:col-span-2"><button class="btn btn-primary">Save advance</button></div>
    </form>
</section>
<section class="overflow-hidden rounded-2xl border bg-white">
    <div class="overflow-x-auto"><table class="w-full min-w-[850px] text-left text-sm">
        <thead class="bg-slate-50"><tr>@foreach(['Date','Employee','Amount (INR)','Reason','Recorded by','Action'] as $label)<th class="p-3">{{ $label }}</th>@endforeach</tr></thead>
        <tbody class="divide-y">
        @forelse($advances as $advance)
            @php($statement = $statements->get($advance->employee_id))
            <tr>
                <td class="p-3">{{ $advance->advance_date->format('d M Y') }}</td>
                <td class="p-3">{{ $advance->employee->name }}<br><span class="text-xs text-slate-500">{{ $advance->employee->employee_code }}</span></td>
                <td class="p-3 font-semibold">{{ number_format((float)$advance->amount, 2) }}</td>
                <td class="p-3">{{ $advance->reason }}</td>
                <td class="p-3">{{ $advance->creator?->name ?? '—' }}</td>
                <td class="p-3">
                    @if(in_array($advance->employee_id, $finalizedEmployees))
                        <a class="btn btn-light" href="{{ route('salary.show', $statement) }}">Revise finalized statement to change</a>
                    @else
                        <form method="POST" action="{{ route('salary.advances.destroy', $advance) }}" onsubmit="return confirm('Remove this advance?')">@csrf @method('DELETE')<button class="btn btn-danger">Remove</button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="p-6 text-center text-slate-500">No advances recorded for {{ $month }}.</td></tr>
        @endforelse
        </tbody>
        <tfoot class="bg-slate-50"><tr><th colspan="2" class="p-3 text-right">Month total</th><th class="p-3">{{ number_format($advances->sum(fn ($advance) => (float)$advance->amount), 2) }}</th><td colspan="3"></td></tr></tfoot>
    </table></div>
</section>
<p class="text-sm text-slate-600">Draft salary statements use current advance entries when refreshed and are recalculated before finalization. Finalized statements remain unchanged; revise the statement before changing its advances.</p>
@endsection
