<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Lead;
use App\Models\LeadImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class LeadImportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_template_has_only_the_requested_lead_columns(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('leads.imports.template'));
        $response->assertDownload('abj-leads-template.xlsx');
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        self::assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        self::assertGreaterThan(0, (int) $response->headers->get('Content-Length'));

        $path = tempnam(sys_get_temp_dir(), 'lead-template-');
        try {
            file_put_contents($path, $response->streamedContent());
            $workbook = IOFactory::load($path);
            try {
                self::assertSame(
                    ['Mobile Number', 'Date', 'Requirement', 'Project Category'],
                    $workbook->getActiveSheet()->rangeToArray('A1:D1')[0],
                );
            } finally {
                $workbook->disconnectWorksheets();
            }
        } finally {
            unlink($path);
        }
    }

    public function test_old_leads_template_has_date_mobile_employee_and_followup_columns(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('leads.imports.template', ['import_type' => 'old']));
        $response->assertDownload('abj-old-leads-template.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'old-lead-template-');
        try {
            file_put_contents($path, $response->streamedContent());
            $workbook = IOFactory::load($path);
            try {
                self::assertSame(
                    ['Date', 'Mobile Number', 'Employee ID', 'Follow-up Data'],
                    $workbook->getActiveSheet()->rangeToArray('A1:D1')[0],
                );
            } finally {
                $workbook->disconnectWorksheets();
            }
        } finally {
            unlink($path);
        }
    }

    public function test_import_validates_and_round_robins_unique_leads_with_downloadable_duplicates_and_errors(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $employees = [];
        foreach (['ABJ-001', 'ABJ-002', 'ABJ-003', 'ABJ-004'] as $code) {
            $employeeUser = User::factory()->create(['role' => 'employee']);
            $employees[$code] = Employee::query()->create([
                'employee_code' => $code,
                'name' => $employeeUser->name,
                'email' => $employeeUser->email,
                'department' => 'Sales',
                'designation' => 'Sales Executive',
                'joining_date' => now()->toDateString(),
                'employment_status' => 'Active',
            ]);
        }
        Lead::query()->create([
            'lead_name' => 'Existing lead',
            'mobile_number' => '9876543217',
            'normalized_mobile' => '9876543217',
            'location' => 'Not specified',
            'requirement' => '',
            'project_category' => 'Plots',
            'status' => 'Active',
            'created_by' => $admin->id,
        ]);
        $csv = implode("\n", [
            'Mobile Number,Date,Requirement,Project Category',
            '9876543210,2026-11-20,,Plots',
            '9876543211,2026-11-20,Kitchen,Coastal Farm Community',
            '9876543214,2026-11-20,,Plots',
            '9876543215,2026-11-20,,Agri',
            '9876543216,2026-11-20,,Plots',
            '9876543210,2026-11-21,Duplicate,Plots',
            '9876543217,2026-11-20,,Agri',
            '9876543212,,Kitchen,Agri',
            '9876543213,2026-11-20,,',
            ',2026-11-20,,Agri',
            '12345,2026-11-20,,Plots',
        ]);

        $this->actingAs($admin)
            ->post(route('leads.imports.store'), [
                'file' => UploadedFile::fake()->createWithContent('leads.csv', $csv),
                'import_type' => 'new',
            ])
            ->assertRedirect();
        $import = LeadImport::query()->firstOrFail();

        $this->post(route('leads.imports.preview', $import), [
            'sheet' => 0,
            'mapping' => [
                'mobile_number' => 0,
                'lead_date' => 1,
                'requirement' => 2,
                'project_category' => 3,
            ],
        ])->assertRedirect();

        $import->refresh();
        self::assertSame(2, $import->duplicate_rows);
        self::assertSame(3, $import->failed_rows);
        $this->get(route('leads.imports.show', $import))
            ->assertOk()
            ->assertSee('Download duplicate leads (XLSX)');

        $duplicateDownload = $this->get(route('leads.imports.duplicates', $import));
        $duplicateDownload->assertDownload('lead-import-duplicates-'.$import->id.'.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'lead-duplicates-');
        try {
            file_put_contents($path, $duplicateDownload->streamedContent());
            $workbook = IOFactory::load($path);
            try {
                $sheet = $workbook->getActiveSheet();
                self::assertSame('Duplicates', $sheet->getTitle());
                self::assertSame('9876543210', (string) $sheet->getCell('B2')->getValue());
                self::assertSame('Duplicate mobile within this worksheet.', (string) $sheet->getCell('F2')->getValue());
                self::assertSame('9876543217', (string) $sheet->getCell('B3')->getValue());
                self::assertSame('Mobile already exists in leads.', (string) $sheet->getCell('F3')->getValue());
            } finally {
                $workbook->disconnectWorksheets();
            }
        } finally {
            unlink($path);
        }

        $this->post(route('leads.imports.confirm', $import), ['confirm' => '1'])
            ->assertRedirect(route('leads.imports.show', $import));

        $import->refresh();
        self::assertSame(6, $import->imported_rows);
        self::assertSame(2, $import->duplicate_rows);
        self::assertSame(3, $import->failed_rows);
        $lead = Lead::query()->where('normalized_mobile', '9876543210')->firstOrFail();
        $customCategoryLead = Lead::query()->where('normalized_mobile', '9876543211')->firstOrFail();
        self::assertDatabaseHas('leads', ['normalized_mobile' => '12345']);
        self::assertSame($employees['ABJ-001']->id, $lead->assigned_to);
        self::assertSame('2026-11-20', $lead->created_at->format('Y-m-d'));
        self::assertSame('', $lead->requirement);
        self::assertSame('Coastal Farm Community', $customCategoryLead->project_category);
        self::assertSame(1, Lead::query()->where('normalized_mobile', '9876543210')->count());
        self::assertSame(2, Lead::query()->where('assigned_to', $employees['ABJ-001']->id)->count());
        self::assertSame(2, Lead::query()->where('assigned_to', $employees['ABJ-002']->id)->count());
        self::assertSame(1, Lead::query()->where('assigned_to', $employees['ABJ-003']->id)->count());
        self::assertSame(1, Lead::query()->where('assigned_to', $employees['ABJ-004']->id)->count());

        $this->get(route('leads.imports.show', $import))
            ->assertOk()
            ->assertSee('Download duplicate leads (XLSX)')
            ->assertSee('Download errored lead details (XLSX)');

        $this->actingAs($admin);
        $duplicateDownload = $this->get(route('leads.imports.duplicates', $import));
        $duplicateDownload->assertDownload('lead-import-duplicates-'.$import->id.'.xlsx');
        $download = $this->get(route('leads.imports.errors', $import));
        $download->assertDownload('lead-import-errors-'.$import->id.'.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'lead-errors-');
        try {
            file_put_contents($path, $download->streamedContent());
            $workbook = IOFactory::load($path);
            try {
                $sheet = $workbook->getActiveSheet();
                self::assertSame('Error Records', $sheet->getTitle());
                $values = [];
                foreach ($sheet->getRowIterator() as $row) {
                    foreach ($row->getCellIterator() as $cell) {
                        $values[] = (string) $cell->getValue();
                    }
                }

                self::assertContains('9876543212', $values);
                self::assertContains('9876543213', $values);
                self::assertContains('The project category field is required.', $values);
                self::assertContains('The lead date field is required.', $values);
                self::assertContains('The mobile number field is required.', $values);
            } finally {
                $workbook->disconnectWorksheets();
            }
        } finally {
            unlink($path);
        }
    }

    public function test_old_lead_import_preview_and_confirmation_update_the_existing_lead(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $employeeUser = User::factory()->create(['role' => 'employee']);
        $employee = Employee::query()->create([
            'employee_code' => 'ABJ-009',
            'name' => 'Old lead assignee',
            'email' => $employeeUser->email,
            'department' => 'Sales',
            'designation' => 'Sales Executive',
            'joining_date' => now()->toDateString(),
            'employment_status' => 'Active',
        ]);
        $otherEmployeeUser = User::factory()->create(['role' => 'employee']);
        $otherEmployee = Employee::query()->create([
            'employee_code' => 'ABJ-010',
            'name' => 'Second old lead assignee',
            'email' => $otherEmployeeUser->email,
            'department' => 'Sales',
            'designation' => 'Sales Executive',
            'joining_date' => now()->toDateString(),
            'employment_status' => 'Active',
        ]);
        $lead = Lead::query()->create([
            'lead_name' => 'Existing old lead',
            'mobile_number' => '919876543218',
            'normalized_mobile' => '919876543218',
            'location' => 'Coimbatore',
            'requirement' => '',
            'project_category' => 'Plots',
            'status' => 'Active',
            'created_by' => $admin->id,
        ]);
        $rnrLead = Lead::query()->create([
            'lead_name' => 'Existing RNR lead',
            'mobile_number' => '9876543216',
            'normalized_mobile' => '9876543216',
            'location' => 'Coimbatore',
            'requirement' => '',
            'project_category' => 'Plots',
            'status' => 'Active',
            'created_by' => $admin->id,
        ]);
        $prefixedLead = Lead::query()->create([
            'lead_name' => 'Existing prefixed mobile lead',
            'mobile_number' => '919876543215',
            'normalized_mobile' => '919876543215',
            'location' => 'Coimbatore',
            'requirement' => '',
            'project_category' => 'Plots',
            'status' => 'Active',
            'created_by' => $admin->id,
        ]);
        $csv = implode("\n", [
            'Date,Mobile Number,Employee ID,Follow-up Data',
            now()->subDay()->toDateString().',9.19876543218E+11,ABJ-009,BUZY/1.10 NA PANALA MADAM',
            now()->subDay()->toDateString().',9876543216,ABJ-009,RNR',
            now()->subDay()->toDateString().',p:+919876543215,ABJ-009,HINDI CALL',
            now()->subDay()->toDateString().',9876543214,ABJ-009,Hindi call',
            now()->subDay()->toDateString().',9876543214,ABJ-010,Wrong enquiry',
        ]);

        $this->actingAs($admin)
            ->post(route('leads.imports.store'), [
                'file' => UploadedFile::fake()->createWithContent('old-leads.csv', $csv),
                'import_type' => 'old',
            ])->assertRedirect();
        $import = LeadImport::query()->firstOrFail();

        $this->post(route('leads.imports.preview', $import), [
            'sheet' => 0,
            'mapping' => [
                'lead_date' => 0,
                'mobile_number' => 1,
                'employee_id' => 2,
                'followups' => 3,
            ],
        ])->assertRedirect();

        $this->get(route('leads.imports.show', $import))
            ->assertOk()
            ->assertSee('BUZY/1.10 NA PANALA MADAM')
            ->assertSee('ABJ-009')
            ->assertSee('Confirm import');

        $this->post(route('leads.imports.confirm', $import), ['confirm' => '1'])
            ->assertRedirect(route('leads.imports.show', $import));

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'assigned_to' => $employee->id,
        ]);
        $this->assertDatabaseHas('lead_followups', [
            'lead_id' => $lead->id,
            'remarks' => 'BUZY/1.10 NA PANALA MADAM',
            'outcome' => 'Busy',
        ]);
        $this->assertDatabaseHas('lead_followups', [
            'lead_id' => $rnrLead->id,
            'remarks' => 'RNR',
            'outcome' => 'RNR',
        ]);
        $this->assertDatabaseHas('lead_followups', [
            'lead_id' => $prefixedLead->id,
            'remarks' => 'HINDI CALL',
            'outcome' => 'Hindi Call',
        ]);

        $newLead = Lead::query()->where('normalized_mobile', '9876543214')->firstOrFail();
        self::assertSame($employee->id, $newLead->assigned_to);
        self::assertSame(1, Lead::query()->where('normalized_mobile', '9876543214')->count());
        self::assertSame(2, $newLead->followups()->count());
        self::assertNotSame($employee->id, $otherEmployee->id);
        $this->assertDatabaseHas('lead_followups', [
            'lead_id' => $newLead->id,
            'remarks' => 'Hindi call',
            'outcome' => 'Hindi Call',
        ]);
        $this->assertDatabaseHas('lead_followups', [
            'lead_id' => $newLead->id,
            'remarks' => 'Wrong enquiry',
            'outcome' => 'Wrong Enquiry',
        ]);
    }
}
