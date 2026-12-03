<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Services\Leads\DailyLeadBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DailyLeadBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_command_saves_yesterdays_leads_and_followups_as_a_private_csv(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 00:10:00', 'Asia/Kolkata'));
        Storage::fake('local');
        $creator = User::factory()->create(['role' => 'admin']);

        $yesterdaysLead = $this->createLead($creator, 'Yesterday Lead', '9876543210');
        DB::table('leads')->where('id', $yesterdaysLead->id)->update(['created_at' => '2026-11-29 06:30:00']);
        $yesterdaysLead->followups()->create([
            'outcome' => 'Another Call',
            'remarks' => 'Call again next week',
            'followup_at' => '2026-11-29 13:15:00',
            'next_followup_at' => '2026-12-06 09:00:00',
            'created_by' => $creator->id,
        ]);
        $yesterdaysLead->followups()->create([
            'outcome' => 'RNR',
            'remarks' => 'No answer',
            'followup_at' => '2026-11-29 14:15:00',
            'created_by' => $creator->id,
        ]);

        $todaysLead = $this->createLead($creator, 'Today Lead', '9876543211');
        DB::table('leads')->where('id', $todaysLead->id)->update(['created_at' => '2026-11-29 19:00:00']);

        $this->artisan('leads:backup-daily')->assertSuccessful();

        $path = DailyLeadBackup::DIRECTORY.'/daily-leads-2026-11-29.csv';
        Storage::disk('local')->assertExists($path);
        $csv = Storage::disk('local')->get($path);
        $this->assertStringContainsString('9876543210', $csv);
        $this->assertStringContainsString('Another Call', $csv);
        $this->assertStringContainsString('RNR', $csv);
        $this->assertStringContainsString('Call again next week', $csv);
        $this->assertStringNotContainsString('Today Lead', $csv);
        $this->assertSame(2, substr_count($csv, 'Yesterday Lead'));
    }

    public function test_admin_can_create_and_download_a_backup_but_employees_cannot_view_backups(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.lead-backups.store'), ['date' => '2026-11-29'])
            ->assertRedirect(route('admin.lead-backups.index'));

        $this->get(route('admin.lead-backups.index'))->assertOk();
        $this->get(route('admin.lead-backups.download', '2026-11-29'))->assertOk();

        $employee = User::factory()->create(['role' => 'employee']);
        $this->actingAs($employee)->get(route('admin.lead-backups.index'))->assertForbidden();
    }

    public function test_backup_for_a_date_without_leads_still_contains_the_csv_header(): void
    {
        Storage::fake('local');

        app(DailyLeadBackup::class)->createForDate('2026-11-29');

        $csv = Storage::disk('local')->get(DailyLeadBackup::DIRECTORY.'/daily-leads-2026-11-29.csv');
        $this->assertStringContainsString('Lead Date', $csv);
        $this->assertStringContainsString('Next Follow-up Date', $csv);
        $this->assertStringContainsString('Assigned Employee ID', $csv);
    }

    public function test_backup_supports_leads_without_a_name(): void
    {
        Storage::fake('local');
        $creator = User::factory()->create(['role' => 'admin']);
        $lead = $this->createLead($creator, null, '9876543212');
        DB::table('leads')->where('id', $lead->id)->update(['created_at' => '2026-11-29 06:30:00']);

        app(DailyLeadBackup::class)->createForDate('2026-11-29');

        $csv = Storage::disk('local')->get(DailyLeadBackup::DIRECTORY.'/daily-leads-2026-11-29.csv');
        $this->assertStringContainsString('9876543212', $csv);
    }

    private function createLead(User $creator, ?string $name, string $mobile): Lead
    {
        return Lead::query()->create([
            'lead_name' => $name,
            'mobile_number' => $mobile,
            'normalized_mobile' => $mobile,
            'location' => 'Madurai',
            'requirement' => 'Farm land',
            'project_category' => 'Plots',
            'status' => 'Active',
            'created_by' => $creator->id,
        ]);
    }
}
