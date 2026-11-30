<?php

namespace Tests\Feature;

use App\Mail\DailyLeadReportMail;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DailyLeadReportCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_command_emails_yesterdays_leads_with_their_followups_as_csv(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 00:10:00', 'Asia/Kolkata'));
        Mail::fake();
        config(['requests.md_email' => 'managing.director@example.test']);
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

        $this->artisan('leads:email-daily-report')->assertSuccessful();

        Mail::assertSent(DailyLeadReportMail::class, function (DailyLeadReportMail $mail): bool {
            $attachments = $mail->attachments();

            return $mail->hasTo('managing.director@example.test')
                && $mail->reportDate === '2026-11-29'
                && $mail->leadCount === 1
                && str_contains($mail->csvContents, '9876543210')
                && str_contains($mail->csvContents, 'Another Call')
                && str_contains($mail->csvContents, 'RNR')
                && str_contains($mail->csvContents, 'Call again next week')
                && ! str_contains($mail->csvContents, 'Today Lead')
                && substr_count($mail->csvContents, 'Yesterday Lead') === 2
                && count($attachments) === 1
                && $attachments[0]->as === 'daily-leads-2026-11-29.csv'
                && $attachments[0]->mime === 'text/csv';
        });
    }

    public function test_daily_command_sends_header_only_csv_when_there_are_no_leads(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 00:10:00', 'Asia/Kolkata'));
        Mail::fake();
        config(['requests.md_email' => 'managing.director@example.test']);

        $this->artisan('leads:email-daily-report')->assertSuccessful();

        Mail::assertSent(DailyLeadReportMail::class);
        $mail = Mail::sent(DailyLeadReportMail::class)->first();
        $this->assertSame(0, $mail->leadCount);
        $this->assertSame(
            "\xEF\xBB\xBF\"Lead Date\",\"Lead Name\",\"Phone Number\",\"Follow-up Date\",Outcome,Remarks,\"Next Follow-up Date\"\n",
            $mail->csvContents,
        );
    }

    private function createLead(User $creator, string $name, string $mobile): Lead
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
