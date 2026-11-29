<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\Attendance\OfficeAttendanceReport;
use App\Services\Salary\SalaryCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewAttendanceController extends Controller
{
    public function index(Request $request, OfficeAttendanceReport $reports, SalaryCalculator $calculator): View
    {
        $filters = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $employees = Employee::orderBy('name')->get();
        $employee = isset($filters['employee_id'])
            ? $employees->find($filters['employee_id'])
            : ($employees->firstWhere('employment_status', 'Active') ?? $employees->first());

        $month = $filters['month'] ?? $this->currentMonth();
        $monthlyData = $this->monthlyData($employee, $month, $reports, $calculator);

        return view('attendance.office', compact('employee', 'employees', 'month') + $monthlyData + ['managing' => true]);
    }

    public function print(Request $request, Employee $employee, OfficeAttendanceReport $reports, SalaryCalculator $calculator): Response
    {
        $month = $this->selectedMonth($request);
        $monthlyData = $this->monthlyData($employee, $month, $reports, $calculator);

        return response()
            ->view('attendance.print', compact('employee', 'month') + $monthlyData)
            ->header('Cache-Control', 'private, no-store');
    }

    private function monthlyData(?Employee $employee, string $month, OfficeAttendanceReport $reports, SalaryCalculator $calculator): array
    {
        $report = $employee ? $reports->build($employee, $month) : null;
        $salary = null;
        $salaryError = null;
        $statement = $employee?->salaryStatements()->whereDate('salary_month', $month.'-01')->first();
        $advanceTotal = $statement?->status === 'Finalized'
            ? (int) ($statement->snapshot['advance_total'] ?? $statement->snapshot['deductions']['advance'] ?? 0)
            : ($employee ? $calculator->advanceTotal($employee, $month) : 0);
        if ($statement?->status === 'Finalized') {
            $salary = $statement->snapshot;

            return compact('report', 'salary', 'salaryError', 'statement', 'advanceTotal');
        }

        if ($employee && $report['days']) {
            try {
                $salary = $calculator->calculate($employee, $month, (float) $statement?->other_deductions, $report);
            } catch (ValidationException $exception) {
                $salaryError = collect($exception->errors())->flatten()->first();
            }
        }

        return compact('report', 'salary', 'salaryError', 'statement', 'advanceTotal');
    }

    public function employee(Request $request, OfficeAttendanceReport $reports, SalaryCalculator $calculator): View
    {
        $month = $this->selectedMonth($request);
        $employee = Employee::where('email', $request->user()->email)->first();

        $report = $employee ? $reports->build($employee, $month) : null;
        $advanceTotal = $employee ? $calculator->advanceTotal($employee, $month) : 0;

        return view('attendance.office', compact('employee', 'month', 'report', 'advanceTotal') + ['managing' => false]);
    }

    private function selectedMonth(Request $request): string
    {
        return $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? $this->currentMonth();
    }

    private function currentMonth(): string
    {
        return now('Asia/Kolkata')->format('Y-m');
    }
}
