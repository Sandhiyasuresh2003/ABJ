<?php

namespace App\Http\Controllers;

use App\Mail\RequestStatusMail;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PermissionRequest;
use App\Models\User;
use App\Services\Attendance\OfficeAttendanceRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RequestReviewController extends Controller
{
    public function __invoke(Request $httpRequest, string $kind, int $id, string $decision, OfficeAttendanceRules $rules): View
    {
        $model = $kind === 'leave' ? LeaveRequest::class : PermissionRequest::class;
        $item = $model::with('employee')->findOrFail($id);
        // Existing signed email approvals are retained for employees outside payroll.
        // Payroll-managed requests require an authenticated Admin/Owner decision.
        if (\App\Models\SalaryConfiguration::where('employee_id', $item->employee_id)->exists()) {
            abort_unless($httpRequest->user() && in_array($httpRequest->user()->role, ['admin', 'owner'], true), 403, 'Sign in as Admin or Owner to review payroll-managed requests.');
        }
        $error = null;

        if ($httpRequest->isMethod('post')) {
            try {
                DB::transaction(function () use ($model, $id, $kind, $decision, $rules, &$item): void {
                    $item = $model::lockForUpdate()->findOrFail($id);
                    if ($item->status !== 'Pending') {
                        return;
                    }

                    if ($item instanceof PermissionRequest && $decision === 'approve') {
                        $employee = Employee::lockForUpdate()->findOrFail($item->employee_id);
                        $item->setRelation('employee', $employee);
                        $rules->validatePermissionApproval($employee, $item);
                    }
                    abort_if(blank($item->employee?->email), 422, 'The employee needs an email address before this request can be reviewed.');

                    $item->update([
                        'status' => $decision === 'approve' ? 'Approved' : 'Rejected',
                        'reviewed_at' => now(),
                        'reviewed_by' => User::where('email', config('requests.md_email'))->value('id'),
                    ]);
                    Mail::to($item->employee->email)->send(new RequestStatusMail($item, $kind));
                });
            } catch (ValidationException $exception) {
                $error = collect($exception->errors())->flatten()->first();
            } catch (TransportExceptionInterface $exception) {
                report($exception);
                $item->refresh();
                $error = 'The notification email could not be sent. Your decision was not saved. Please try again after the administrator checks the email settings.';
            }
        }

        return view('requests.review', [
            'item' => $item,
            'requestType' => $kind,
            'decision' => $decision,
            'actionUrl' => $httpRequest->fullUrl(),
            'error' => $error,
        ]);
    }
}
