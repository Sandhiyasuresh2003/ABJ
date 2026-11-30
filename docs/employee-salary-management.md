# Employee Salary Management

Implemented in the existing Laravel 12 / Blade application. The module uses the existing `employees`, `attendances`, `permission_requests`, `leave_requests`, users, role middleware, styling, email notifications and review screens.

## Database and workflow

- `salary_configurations` stores the employee, effective month, basic salary, calendar or fixed divisor, working minutes and status. The latest configuration at or before the selected month applies. Older records retain fields from the previous attendance policy.
- `salary_statements`: unique employee/month, versioned JSON calculation snapshot, other deductions and reason, Draft/Finalized state, finalizing user/time, revision, Pending/Paid state, payment date/reference. Generating a draft replaces its snapshot, never adds deductions to the previous total. Generating a finalized statement returns the existing snapshot unchanged.
- `salary_audits`: append-only application history with employee, acting user, action, reason, before/after JSON and timestamp. Finalization, revision, configuration, adjustment and payment changes are audited. A revision preserves the previous complete statement in the audit before-image.
- Employee foreign keys restrict deletion to retain payroll history. Employee creation/editing remains unchanged. Employees with salary history should be made Inactive rather than deleted, as with the existing lead-history restriction.
- All payroll routes, downloads and mutations are behind `auth` and the existing `admin` middleware (Admin/Owner only). Employee request submission has separate employee-only endpoints and always resolves the employee from the signed-in email; submitted employee IDs, request types and approval statuses cannot override that identity.
- Existing signed MD email approvals are a conflict with authenticated payroll review. For employees with a salary configuration, signed review URLs additionally require a signed-in Admin/Owner. The legacy email review behavior remains for other employees.
- Permission approvals and edits to approved permissions validate monthly limits under a lock on the employee row. Profile saves and salary statement generation and finalization also use this lock. Database constraints enforce unique attendance dates and salary statements per employee.

## Calculation rules

1. Calculate in date order for the selected month, from the employee joining date when later than the first. The calculation service is `app/Services/Salary/SalaryCalculator.php`; no controller or view duplicates payroll arithmetic.
2. Daily salary is the original monthly salary divided by 30. Per-minute salary is the daily rate divided by working minutes. Currency totals use integer paise, with each deduction category rounded once.
3. Reporting time is 10:30 AM on Sundays and 10:00 AM Monday through Saturday. A pending or approved permission covering reporting time through check-in excludes the arrival from the late count. A rejected request leaves the late arrival in the count. Every two counted late arrivals in the same month deduct one daily rate.
4. Approved permission is paid time and uses the requested duration against a 120-minute calendar-month allowance. Each request can cover up to 30 minutes.
5. Sunday work earns a paid day off in the same Monday–Sunday week. When an administrator records that Week Off, the worked Sunday earns regular pay. When the employee works Sunday without taking the week off, a full shift earns one extra daily rate and a half shift earns half the extra rate. The matching week can span two months.
6. The first unique Casual Leave date each month is paid. Approved requests and attendance entries for the same date count once. Further Casual Leave and other leave types are unpaid.
7. An absence or an additional weekday Week Off without Sunday entitlement deducts one daily rate. A Holiday is paid. A Half Day deducts half the daily rate.
8. Each recorded date can have one daily attendance deduction. Late deductions are calculated across the month. Approved leave takes precedence on recorded dates. Conflicting records, missing check-in times and invalid approved permission block finalization.
9. Missing daily records and pending requests block finalization. Only completed months can be finalized. Month boundaries use Asia/Kolkata.
10. Earned basic is the daily rate multiplied by the number of attendance entries from the employee's joining date through today in the selected month, capped at 30 days. Dates without an attendance entry and future entries are excluded. Payable salary is earned basic plus Sunday extra pay minus deductions, with a floor of zero.
11. Total working days for salary are fixed at 30. Scheduled workdays count Monday through Saturday from the joining date, excluding recorded holidays and week offs, and include Sundays worked. Days worked count full attendance as one day and half-day attendance as 0.5.

## Operations

From **New Attendance**, select an employee and month and open **Print attendance & salary**. Use **Print report** to open the browser print dialog. The report includes the daily attendance and itemized salary figures. For a finalized month, it prints the attendance and salary recorded in the saved statement.

In **Employee Salary Management**, select a month and use **Print / Download** to print the dashboard totals and employee salary breakdown for that month. Choose **Save as PDF** in the browser print dialog to download it.

The **Monthly payroll** summary includes **Total Sunday Allowance**, the sum of employee Sunday extra pay for the selected month. Finalized statements use their saved values; draft statements use current previews. This does not change statement calculations.

Open **New Attendance** to record attendance and earned week offs. Select the employee and month, then use **Set original salary** to enter the monthly amount and return to the salary preview. Employees can view their own monthly attendance. In **Employee Salary Management**, choose a month and generate a statement. Resolve warnings, review deductions, optionally enter other deductions with a reason, and finalize after month end. Only finalized statements accept payment tracking. Mark Paid with a payment date, reference and reason. To correct a finalized statement, authorize a revision with a reason, refresh it and finalize again. Paid statements require an audited reversal to Pending before revision.

Use **Manage salary advances** from monthly payroll to record each employee advance with its date, amount and reason. Advances are deducted from the payable salary for that same month, appear as a separate deduction in the statement and exports, and are included in audit history. Advance dates must fall within the selected salary month. Draft payroll uses the latest advance records when refreshed and finalization always recalculates; finalized statements are preserved, so revise them before adding or removing an advance.

Finalized snapshots are independent of later edits to employee details, salary rules, attendance or requests. Historical revisions and payment changes remain in the audit history. Draft snapshots reflect the most recent explicit generation/refresh; the dashboard calculates live previews for drafts. Exports use the displayed saved statement snapshot.

Statement details include employee information, rates, attendance and Sunday counts, permission and CL usage/balances, daily deduction reasons, individual deductions, requests, history and payment information. XLSX downloads use existing PhpSpreadsheet and explicit string cells to prevent formula injection. PDF downloads use Dompdf with local fonts and remote resources disabled. Both downloads are authorized and sent with private/no-store caching.

## Deployment and validation

Dependencies: `composer install` (adds Dompdf 3.1 alongside existing PhpSpreadsheet). Apply the additive migration with `php artisan migrate`. No salaries are prefilled, and no employee or attendance records are migrated or duplicated. Configure salary rules before payroll calculation. A rollback drops payroll tables and their history, so it is unsuitable after live payroll use without a retained backup.

The daily lead report is scheduled for 12:00 AM Asia/Kolkata and includes leads created the previous local day with all their follow-ups. Configure `REQUEST_MD_EMAIL` and mail delivery in the environment. The server must run Laravel's scheduler every minute, for example with `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. On Windows, configure Task Scheduler to run `php artisan schedule:run` every minute.

Run `php artisan test --testsuite=Feature` with the isolated in-memory SQLite database. Add `--filter=NewAttendanceTest` to verify the reporting-time boundary, employee access, Sunday payroll across months, Casual Leave and permission limits.
