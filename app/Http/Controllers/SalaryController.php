<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\SalaryAdvance;
use App\Models\SalaryAudit;
use App\Models\SalaryConfiguration;
use App\Models\SalaryStatement;
use App\Services\Attendance\OfficeAttendanceRules;
use App\Services\Salary\SalaryCalculator;
use App\Services\Salary\SalaryExport;
use App\Services\Salary\SalaryWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SalaryController extends Controller
{
    private function month(Request $request): string
    {
        return $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now('Asia/Kolkata')->format('Y-m');
    }

    public function index(Request $request, SalaryCalculator $calculator)
    {
        $month = $this->month($request);
        $employees = Employee::orderBy('name')->get();
        $rows = [];
        $saved = SalaryStatement::whereDate('salary_month', $month.'-01')->get()->keyBy('employee_id');
        foreach ($employees as $employee) {
            $statement = $saved->get($employee->id);
            try {
                $snapshot = $statement?->status === 'Finalized' ? $statement->snapshot : $calculator->calculate($employee, $month, (float) $statement?->other_deductions);
                $rows[] = compact('employee', 'statement', 'snapshot') + ['error' => null];
            } catch (ValidationException $e) {
                $rows[] = compact('employee', 'statement') + ['snapshot' => null, 'error' => collect($e->errors())->flatten()->first()];
            }
        }
        $snapshots = collect($rows)->pluck('snapshot')->filter();
        $sumDeduction = fn (string $category) => $snapshots->sum(fn ($snapshot) => $snapshot['deductions'][$category] ?? 0);
        $monthStart = CarbonImmutable::parse($month.'-01');
        $advanceTotal = (int) SalaryAdvance::whereBetween('advance_date', [$monthStart->toDateString(), $monthStart->endOfMonth()->toDateString()])
            ->get(['amount'])
            ->sum(fn ($advance) => (int) round((float) $advance->amount * 100));
        $metrics = [
            'Total Monthly Salary' => $snapshots->sum(fn ($snapshot) => $snapshot['basic_salary'] ?? 0),
            'Total Sunday Allowance' => $snapshots->sum(fn ($snapshot) => $snapshot['sunday_incentive'] ?? 0),
            'Total Late Deduction' => $sumDeduction('late'),
            'Total Unpaid Leave Deduction' => $sumDeduction('unpaid_leave') + $sumDeduction('excess_cl'),
            'Salary Advances Given' => $advanceTotal,
            'Total Salary Deductions' => $snapshots->sum(fn ($snapshot) => $snapshot['total_deductions'] ?? 0),
            'Total Payable Salary' => collect($rows)->sum(fn ($row) => $row['snapshot']['payable_salary'] ?? 0),
        ];

        return view('salary.index', compact('rows', 'employees', 'month', 'metrics'));
    }

    public function advances(Request $request)
    {
        $month = $this->month($request);
        $employeeId = $request->validate(['employee_id' => ['nullable', 'integer', 'exists:employees,id']])['employee_id'] ?? null;
        $employees = Employee::orderBy('name')->get();
        $advances = SalaryAdvance::with(['employee', 'creator'])
            ->whereBetween('advance_date', [$month.'-01', CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString()])
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))
            ->orderByDesc('advance_date')->orderByDesc('id')->get();
        $finalizedEmployees = SalaryStatement::whereDate('salary_month', $month.'-01')
            ->where('status', 'Finalized')->pluck('employee_id')->all();
        $statements = SalaryStatement::whereDate('salary_month', $month.'-01')
            ->whereIn('employee_id', $advances->pluck('employee_id')->unique())
            ->get()->keyBy('employee_id');

        return view('salary.advances', compact('month', 'employeeId', 'employees', 'advances', 'finalizedEmployees', 'statements'));
    }

    public function storeAdvance(Request $request, SalaryWorkflow $workflow)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'advance_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        if (substr($data['advance_date'], 0, 7) !== $data['month']) {
            throw ValidationException::withMessages(['advance_date' => 'The advance date must be within the selected salary month.']);
        }

        DB::transaction(function () use ($data, $workflow) {
            Employee::whereKey($data['employee_id'])->lockForUpdate()->firstOrFail();
            $statement = SalaryStatement::where('employee_id', $data['employee_id'])
                ->whereDate('salary_month', $data['month'].'-01')->lockForUpdate()->first();
            if ($statement?->status === 'Finalized') {
                throw ValidationException::withMessages(['advance' => 'Revise the finalized salary statement before recording an advance.']);
            }
            $advance = SalaryAdvance::create([
                'employee_id' => $data['employee_id'],
                'advance_date' => $data['advance_date'],
                'amount' => $data['amount'],
                'reason' => $data['reason'],
                'created_by' => auth()->id(),
            ]);
            $workflow->audit($advance->employee_id, 'advance', null, $advance->toArray(), $data['reason']);
        }, 3);

        return redirect()->route('salary.advances', ['month' => $data['month'], 'employee_id' => $data['employee_id']])
            ->with('success', 'Salary advance recorded.');
    }

    public function destroyAdvance(SalaryAdvance $advance, SalaryWorkflow $workflow)
    {
        $month = $advance->advance_date->format('Y-m');
        DB::transaction(function () use ($advance, $month, $workflow) {
            Employee::whereKey($advance->employee_id)->lockForUpdate()->firstOrFail();
            $advance = SalaryAdvance::lockForUpdate()->findOrFail($advance->id);
            $statement = SalaryStatement::where('employee_id', $advance->employee_id)
                ->whereDate('salary_month', $month.'-01')->lockForUpdate()->first();
            if ($statement?->status === 'Finalized') {
                throw ValidationException::withMessages(['advance' => 'Revise the finalized salary statement before removing an advance.']);
            }
            $before = $advance->toArray();
            $advance->delete();
            $workflow->audit($before['employee_id'], 'advance_removed', $before, ['deleted' => true], $before['reason']);
        }, 3);

        return redirect()->route('salary.advances', ['month' => $month, 'employee_id' => $advance->employee_id])
            ->with('success', 'Salary advance removed.');
    }

    public function configure(Request $request, Employee $employee)
    {
        $month = $this->month($request);
        $configuration = SalaryConfiguration::where('employee_id', $employee->id)->whereDate('effective_month', '<=', $month.'-01')->latest('effective_month')->first() ?? new SalaryConfiguration;
        $fromAttendance = $request->query('from') === 'attendance';

        return view('salary.configuration', compact('employee', 'configuration', 'month', 'fromAttendance'));
    }

    public function saveConfiguration(Request $request, Employee $employee, SalaryWorkflow $workflow)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'], 'basic_salary' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'working_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'status' => ['required', Rule::in(['Active', 'Inactive'])], 'reason' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($employee, $data, $workflow) {
            Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $profile = SalaryConfiguration::where('employee_id', $employee->id)->whereDate('effective_month', $data['month'].'-01')->first() ?? new SalaryConfiguration(['employee_id' => $employee->id, 'effective_month' => $data['month'].'-01']);
            $before = $profile->exists ? $profile->toArray() : null;
            $profile->fill(collect($data)->except(['month', 'reason'])->all() + [
                'divisor_method' => 'fixed',
                'fixed_divisor' => OfficeAttendanceRules::MONTHLY_SALARY_DAYS,
            ])->save();
            $workflow->audit($employee->id, 'configuration', $before, $profile->toArray(), $data['reason']);
        }, 3);

        if ($request->query('from') === 'attendance') {
            return redirect()->route('new-attendance.index', ['employee_id' => $employee->id, 'month' => $data['month']])
                ->with('success', 'Original monthly salary saved.');
        }

        return redirect()->route('salary.index', ['month' => $data['month']])->with('success', 'Salary configuration saved.');
    }

    public function generate(Request $request, Employee $employee, SalaryWorkflow $workflow)
    {
        $statement = $workflow->generate($employee, $this->month($request));

        return redirect()->route('salary.show', $statement);
    }

    public function show(SalaryStatement $statement)
    {
        $audits = SalaryAudit::where('employee_id', $statement->employee_id)->latest('id')->get();
        $history = SalaryStatement::where('employee_id', $statement->employee_id)->orderByDesc('salary_month')->get();

        return view('salary.show', compact('statement', 'audits', 'history'));
    }

    public function change(Request $request, SalaryStatement $statement, string $action, SalaryWorkflow $workflow)
    {
        $rules = match ($action) {
            'adjust' => ['other_deductions' => ['required', 'numeric', 'min:0', 'max:999999999'], 'reason' => ['required', 'string', 'max:1000']],
            'revise' => ['reason' => ['required', 'string', 'max:1000']],
            'payment' => ['payment_status' => ['required', Rule::in(['Paid', 'Pending'])], 'payment_date' => ['nullable', 'required_if:payment_status,Paid', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Kolkata')->toDateString()], 'payment_reference' => ['nullable', 'required_if:payment_status,Paid', 'string', 'max:255'], 'reason' => ['required', 'string', 'max:1000']],
            'finalize' => [],
        };
        $workflow->change($statement, $action, $request->validate($rules));

        return back()->with('success', 'Salary statement updated and audit recorded.');
    }

    public function export(SalaryStatement $statement, string $format, SalaryExport $export)
    {
        return $export->download($statement, $format);
    }
}
