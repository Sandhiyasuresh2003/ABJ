<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadImport;
use App\Models\LeadFollowup;
use App\Models\Employee;
use App\Models\User;
use App\Policies\LeadPolicy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use DateTimeImmutable;

class LeadImporter
{
    private const ASSIGNEE_CODES = ['ABJ-001', 'ABJ-002', 'ABJ-003', 'ABJ-004'];

    private function importRules(): array
    {
        $rules = LeadData::rules();
        $rules['lead_name'] = ['required', 'string', 'max:150'];
        $rules['location'] = ['required', 'string', 'max:150'];
        $rules['mobile_number'] = ['required', 'string', 'max:25'];
        $rules['requirement'] = ['nullable', 'string', 'max:1000'];
        $rules['lead_date'] = ['required', 'date_format:Y-m-d'];
        $rules['assigned_to'] = ['required', 'integer'];
        $rules['project_category'] = ['required', 'string', 'max:100'];

        return $rules;
    }

    private function normalizeLeadDate(string $value): ?string
    {
        if (is_numeric($value) && (float) $value >= 1 && (float) $value <= 2958465) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'd.m.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function importedFollowup(string $value): array
    {
        $normalized = strtolower(trim($value));
        $normalized = preg_replace('/[^a-z]+/u', ' ', $normalized);
        $normalized = trim($normalized);

        $outcome = match (true) {
            preg_match('/\brnr\b/', $normalized) === 1 => 'RNR',
            str_contains($normalized, 'whatsapp') => 'WhatsApp Details Shared',
            str_contains($normalized, 'wrong enquiry'), str_contains($normalized, 'wrong enq'), str_contains($normalized, 'woung enq') => 'Wrong Enquiry',
            str_contains($normalized, 'not interested'), str_contains($normalized, 'not intersted') => 'Not Interested',
            str_contains($normalized, 'hindi') => 'Hindi Call',
            str_contains($normalized, 'incoming service') => 'Incoming Service',
            str_contains($normalized, 'call cut') => 'Call Cut',
            str_contains($normalized, 'switch off') => 'Switch Off',
            str_contains($normalized, 'busy'), str_contains($normalized, 'buzy') => 'Busy',
            str_contains($normalized, 'another call') => 'Another Call',
            str_contains($normalized, 'other language') => 'Other Language',
            default => 'Others',
        };
        return [
            'outcome' => $outcome,
            'remarks' => $value !== '' ? $value : null,
        ];
    }

    private function normalizeImportedMobile(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/^p\s*:\s*/i', '', $value);
        if (preg_match('/^\+?\d+(?:\.\d+)?[eE][+-]?\d+$/', $value)) {
            $value = sprintf('%.0f', (float) $value);
        }

        return LeadData::normalizePhone($value);
    }

    private function findExistingLeadByMobile(string $mobile): ?Lead
    {
        $candidates = [$mobile];
        $countryCode = (string) config('leads.country_code');
        if (strlen($mobile) === 10) {
            $candidates[] = $countryCode.$mobile;
            $candidates[] = '0'.$mobile;
        } elseif ($countryCode !== '' && str_starts_with($mobile, $countryCode)) {
            $candidates[] = substr($mobile, strlen($countryCode));
        }

        return Lead::whereIn('normalized_mobile', array_unique($candidates))->first();
    }

    public function preview(User $user, array $rows, array $mapping, array $defaults, string $importType = 'new'): array
    {
        $headers = array_shift($rows) ?? [];
        if ($importType === 'old') {
            $result = [];
            foreach ($rows as $index => $values) {
                if (! array_filter($values, fn ($value) => trim((string) $value) !== '')) {
                    continue;
                }
                $mobile = trim((string) ($values[(int) ($mapping['mobile_number'] ?? -1)] ?? ''));
                $date = trim((string) ($values[(int) ($mapping['lead_date'] ?? -1)] ?? ''));
                $employeeCode = trim((string) ($values[(int) ($mapping['employee_id'] ?? -1)] ?? ''));
                $followupText = trim((string) ($values[(int) ($mapping['followups'] ?? -1)] ?? ''));
                $normalizedMobile = $this->normalizeImportedMobile($mobile);
                $lead = $normalizedMobile !== '' ? $this->findExistingLeadByMobile($normalizedMobile) : null;
                $employee = Employee::where('employee_code', $employeeCode)->where('employment_status', 'Active')->first();
                $followup = $this->importedFollowup($followupText);
                $errors = [];
                if ($normalizedMobile === '' || ! preg_match('/^\d{5,25}$/', $normalizedMobile)) {
                    $errors[] = 'A valid mobile number is required.';
                }
                if (! $employee) {
                    $errors[] = 'Active employee ID was not found.';
                }
                $normalizedDate = $this->normalizeLeadDate($date);
                if (! $normalizedDate) {
                    $errors[] = 'The lead date is invalid.';
                }
                $source = [];
                foreach ($values as $column => $value) {
                    $label = ($headers[$column] ?? '') ?: 'Column '.($column + 1);
                    $source[$label] = mb_substr((string) $value, 0, 3000);
                }
                $result[] = [
                    'row' => $index + 2,
                    'state' => $errors ? 'invalid' : 'valid',
                    'errors' => $errors,
                    'source' => $source,
                    'data' => [
                        'lead_id' => $lead?->id,
                        'mobile_number' => $normalizedMobile,
                        'will_create_lead' => ! $lead,
                        'employee_id' => $employee?->id,
                        'lead_date' => $normalizedDate,
                        'followup_text' => $followupText,
                        'followup_outcome' => $followup['outcome'],
                        'followup_remarks' => $followup['remarks'],
                        'source_data' => $source,
                    ],
                ];
            }
            if (! $result) {
                throw ValidationException::withMessages(['file' => 'No old lead rows were found below the header row.']);
            }
            return $result;
        }
        if (! (new LeadPolicy)->permitted($user, 'assign')) {
            throw ValidationException::withMessages(['file' => 'You do not have permission to assign leads during import.']);
        }
        $employees = LeadData::eligibleEmployees()->whereIn('employee_code', self::ASSIGNEE_CODES)->get()->keyBy('employee_code');
        $missingEmployees = array_values(array_filter(self::ASSIGNEE_CODES, fn ($code) => ! $employees->has($code)));
        if ($missingEmployees) {
            throw ValidationException::withMessages(['file' => 'Automatic assignment requires active employee accounts for: '.implode(', ', $missingEmployees).'.']);
        }
        $assignees = array_map(fn ($code) => $employees->get($code), self::ASSIGNEE_CODES);
        $rules = $this->importRules();
        $seen = [];
        $result = [];
        $assignmentIndex = 0;
        foreach ($rows as $index => $values) {
            if (! array_filter($values, fn ($value) => trim($value) !== '')) {
                continue;
            }
            $data = [];
            foreach (['mobile_number', 'lead_date', 'requirement', 'project_category'] as $field) {
                $column = $mapping[$field] ?? null;
                $data[$field] = trim((string) ($column !== null && $column !== '' ? ($values[(int) $column] ?? '') : ($defaults[$field] ?? '')));
            }
            $data['lead_name'] = 'Imported lead';
            $data['location'] = 'Not specified';
            $data['mobile_number'] = LeadData::normalizePhone($data['mobile_number']);
            $data['lead_date'] = $this->normalizeLeadDate($data['lead_date']) ?? '';
            $duplicate = isset($seen[$data['mobile_number']]) ? 'Duplicate mobile within this worksheet.' : null;
            if (! $duplicate && Lead::where('normalized_mobile', $data['mobile_number'])->exists()) {
                $duplicate = 'Mobile already exists in leads.';
            }
            $data['assigned_to'] = $assignees[$assignmentIndex % count($assignees)]->id;
            $validator = Validator::make($data, $rules);
            $errors = $validator->errors()->all();
            if (count($values) > count($headers) && array_filter(array_slice($values, count($headers)), fn ($value) => trim($value) !== '')) {
                $errors[] = 'The row has populated columns without a header.';
            }
            if (array_filter($values, fn ($value) => preg_match('/^[\s\x00-\x1f]*[=+@-]/u', $value) && ! preg_match('/^\+?[0-9\s().-]+$/', trim($value)))) {
                $errors[] = 'Formula-like values are not allowed. Replace formulas with plain values.';
            }
            if (array_filter($values, fn ($value) => mb_strlen($value) > 3000)) {
                $errors[] = 'A cell exceeds 3,000 characters.';
            }
            if ($duplicate) {
                $data['assigned_to'] = null;
            } elseif (! $errors) {
                $seen[$data['mobile_number']] = true;
                $assignmentIndex++;
            } else {
                $data['assigned_to'] = null;
            }
            $source = [];
            $errorSource = [];
            foreach ($values as $column => $value) {
                $label = ($headers[$column] ?? '') ?: 'Column '.($column + 1);
                if (array_key_exists($label, $errorSource)) {
                    $label .= ' (column '.($column + 1).')';
                }
                $errorSource[$label] = mb_substr($value, 0, 3000);
                if ($value !== '') {
                    $source[$label] = mb_substr($value, 0, 3000);
                }
            }
            $data['source_data'] = $source;
            $result[] = ['row' => $index + 2, 'state' => $duplicate ? 'duplicate' : ($errors ? 'invalid' : 'valid'), 'errors' => $errors, 'duplicate' => $duplicate, 'source' => $errorSource, 'data' => $data];
        }
        if (! $result) {
            throw ValidationException::withMessages(['file' => 'No lead rows were found below the header row.']);
        }

        return $result;
    }

    public function confirm(User $user, LeadImport $import): LeadImport
    {
        Gate::forUser($user)->authorize('import', Lead::class);

        return DB::transaction(function () use ($user, $import) {
            $locked = LeadImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->uploaded_by === $user->id, 403);
            if ($locked->status === 'completed') {
                return $locked;
            }
            abort_unless(in_array($locked->status, ['preview', 'failed'], true) && $locked->payload && $locked->expires_at->isFuture(), 422, 'This preview has expired or is not ready. Upload the file again.');
            $rows = $locked->payload;
            $rules = $this->importRules();
            $imported = $duplicates = $failed = 0;
            $errorRows = [];
            $duplicateRows = [];
            foreach ($rows as $row) {
                if ($locked->import_type === 'old') {
                    if ($row['state'] !== 'valid') {
                        $failed++;
                        $errorRows[] = $row;
                        continue;
                    }
                    $employee = Employee::query()
                        ->whereKey($row['data']['employee_id'])
                        ->where('employment_status', 'Active')
                        ->lockForUpdate()
                        ->first();
                    if (! $employee) {
                        $failed++;
                        $row['state'] = 'invalid';
                        $row['errors'][] = 'The assigned employee is no longer active.';
                        $errorRows[] = $row;
                        continue;
                    }

                    $lead = $row['data']['lead_id']
                        ? Lead::whereKey($row['data']['lead_id'])->lockForUpdate()->first()
                        : null;
                    $lead ??= $this->findExistingLeadByMobile($row['data']['mobile_number']);
                    if (! $lead) {
                        $lead = (new LeadActions)->create($user, [
                            'lead_name' => 'Imported lead',
                            'mobile_number' => $row['data']['mobile_number'],
                            'normalized_mobile' => $row['data']['mobile_number'],
                            'location' => 'Not specified',
                            'requirement' => 'Imported old lead',
                            'project_category' => 'Not specified',
                            'assigned_to' => $employee->id,
                            'lead_date' => $row['data']['lead_date'],
                            'source_data' => $row['data']['source_data'],
                        ]);
                    } elseif (! $lead->assigned_to) {
                        $lead->update(['assigned_to' => $employee->id]);
                        LeadAssignment::create([
                            'lead_id' => $lead->id,
                            'new_employee_id' => $employee->id,
                            'assigned_by' => $user->id,
                            'reason' => 'Old lead import assignment',
                        ]);
                        LeadActions::audit($user, 'assigned', $lead, [
                            'employee_id' => $employee->id,
                            'changes' => ['assigned_to' => ['from' => 'Unassigned', 'to' => $employee->name]],
                        ]);
                    }
                    if (trim((string) $row['data']['followup_text']) !== '') {
                        $lead->followups()->create([
                            'outcome' => $row['data']['followup_outcome'],
                            'remarks' => $row['data']['followup_remarks'],
                            'followup_at' => $row['data']['lead_date'].' 12:00:00',
                            'created_by' => $user->id,
                        ]);
                    }
                    $imported++;
                    continue;
                }
                if ($row['state'] === 'invalid') {
                    $failed++;
                    $errorRows[] = $row;

                    continue;
                }
                if ($row['state'] === 'duplicate') {
                    $duplicates++;
                    $duplicateRows[] = $row;

                    continue;
                }
                $data = $row['data'];
                $errors = Validator::make($data, $rules)->errors();
                if (! (new LeadPolicy)->permitted($user, 'assign')) {
                    $failed++;
                    $row['state'] = 'invalid';
                    $row['errors'][] = 'You cannot assign employees during import.';
                    $errorRows[] = $row;

                    continue;
                }
                if (! $data['assigned_to'] || ! LeadData::eligibleEmployees()->whereKey($data['assigned_to'])->lockForUpdate()->exists()) {
                    $failed++;
                    $row['state'] = 'invalid';
                    $row['errors'][] = 'Assigned employee is no longer eligible.';
                    $errorRows[] = $row;

                    continue;
                }
                if ($errors->isNotEmpty()) {
                    $failed++;
                    $row['state'] = 'invalid';
                    $row['errors'] = array_merge($row['errors'], $errors->all());
                    $errorRows[] = $row;

                    continue;
                }
                try {
                    // Nested transaction gives a savepoint; a duplicate cannot poison the batch transaction.
                    (new LeadActions)->create($user, $data);
                    $imported++;
                } catch (UniqueConstraintViolationException $exception) {
                    if (! Lead::where('normalized_mobile', $data['mobile_number'])->lockForUpdate()->exists()) {
                        throw $exception;
                    }
                    $duplicates++;
                    $row['state'] = 'duplicate';
                    $row['duplicate'] = 'Mobile already exists in leads.';
                    $duplicateRows[] = $row;
                } catch (ValidationException $exception) {
                    $failed++;
                    $row['state'] = 'invalid';
                    $row['errors'] = array_merge($row['errors'], $exception->validator->errors()->all());
                    $errorRows[] = $row;
                }
            }
            $reportRows = array_merge($errorRows, $duplicateRows);
            usort($reportRows, fn ($first, $second) => $first['row'] <=> $second['row']);
            $locked->update(['status' => 'completed', 'imported_rows' => $imported, 'duplicate_rows' => $duplicates, 'failed_rows' => $failed, 'payload' => $reportRows ?: null]);
            LeadActions::audit($user, 'imported', null, ['import_id' => $locked->id, 'imported' => $imported, 'duplicates' => $duplicates, 'failed' => $failed]);

            return $locked;
        }, 3);
    }
}
