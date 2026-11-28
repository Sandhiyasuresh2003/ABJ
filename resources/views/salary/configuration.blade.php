@extends('layouts.app')
@section('title', 'Salary Configuration')
@section('heading', 'Salary Configuration')
@section('content')
<div class="page-intro"><h2 class="text-xl font-bold">{{ $employee->name }} · {{ $employee->employee_code }}</h2><p>Joining date: {{ $employee->joining_date->format('d M Y') }}. Rules apply from the selected month until the next configuration.</p></div>
<form id="salaryConfiguration" class="max-w-4xl rounded-2xl border bg-white p-6" method="POST" action="{{ route('salary.configuration.save', ['employee' => $employee, 'from' => $fromAttendance ? 'attendance' : null]) }}">@csrf
<div class="grid gap-5 sm:grid-cols-2">
<label class="text-sm font-semibold">Effective month<input class="field mt-2" type="month" name="month" value="{{ old('month',$month) }}" required></label>
@foreach(['basic_salary' => ['Original monthly salary (INR)', null, '0.01'], 'working_minutes' => ['Working minutes per day', 480, '1']] as $name => [$label,$default,$step])
<label class="text-sm font-semibold">{{ $label }}<input class="field mt-2" type="number" min="{{ $name === 'basic_salary' ? 0 : 1 }}" step="{{ $step }}" name="{{ $name }}" value="{{ old($name, $configuration->$name ?? $default) }}" required></label>
@endforeach
<label class="text-sm font-semibold">Salary status<select class="field mt-2" name="status">@foreach(['Active','Inactive'] as $status)<option @selected(old('status',$configuration->status)===$status)>{{ $status }}</option>@endforeach</select></label>
<label class="text-sm font-semibold sm:col-span-2">Reason for configuration change<textarea class="field mt-2" name="reason" maxlength="1000" required>{{ old('reason') }}</textarea></label>
<div class="rounded-xl bg-slate-50 p-4"><p class="text-sm">Calculated daily salary (INR)</p><output id="dailySalary" class="font-bold" aria-live="polite">—</output></div>
<div class="rounded-xl bg-slate-50 p-4"><p class="text-sm">Calculated per-minute salary (INR)</p><output id="minuteSalary" class="font-bold" aria-live="polite">—</output></div>
</div><p class="my-4 text-sm text-slate-500">Daily salary is the original monthly salary divided by 30. Sunday extra pay applies when the employee works Sunday and takes no week off in the same week.</p>
<a class="btn btn-light" href="{{ $fromAttendance ? route('new-attendance.index', ['employee_id' => $employee->id, 'month' => $month]) : route('salary.index', ['month' => $month]) }}">Back</a> <button class="btn btn-primary">Save salary</button>
</form>
<script>
(() => {
    const form = document.getElementById('salaryConfiguration');
    function updateRates() {
        const data = new FormData(form);
        const salary = data.get('basic_salary');
        const daily = salary === '' ? NaN : Number(salary) / {{ \App\Services\Attendance\OfficeAttendanceRules::MONTHLY_SALARY_DAYS }};
        const minutes = Number(data.get('working_minutes'));
        document.getElementById('dailySalary').textContent = Number.isFinite(daily) ? daily.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 6}) : 'Enter the monthly salary';
        document.getElementById('minuteSalary').textContent = Number.isFinite(daily) && minutes > 0 ? (daily / minutes).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 6}) : 'Set working minutes';
    }
    form.addEventListener('input', updateRates);
    updateRates();
})();
</script>
@endsection
