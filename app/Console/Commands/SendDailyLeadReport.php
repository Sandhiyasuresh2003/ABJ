<?php

namespace App\Console\Commands;

use App\Mail\DailyLeadReportMail;
use App\Models\Lead;
use App\Services\Leads\LeadData;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class SendDailyLeadReport extends Command
{
    protected $signature = 'leads:email-daily-report';

    protected $description = "Email yesterday's leads and follow-up history to the managing director";

    public function handle(): int
    {
        $recipient = trim((string) config('requests.md_email'));
        if ($recipient === '') {
            $this->error('Set REQUEST_MD_EMAIL in the environment before sending the daily lead report.');

            return self::FAILURE;
        }

        $reportDay = CarbonImmutable::now('Asia/Kolkata')->subDay();
        $reportDate = $reportDay->toDateString();
        $start = $reportDay->startOfDay()->utc();
        $end = $reportDay->endOfDay()->utc();
        $leads = Lead::query()
            ->with(['followups' => fn ($query) => $query->orderBy('followup_at')->orderBy('id')])
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        Mail::to($recipient)->send(new DailyLeadReportMail(
            reportDate: $reportDate,
            leadCount: $leads->count(),
            csvContents: $this->createCsv($leads),
        ));

        $this->info("Sent daily lead report for {$reportDate} ({$leads->count()} leads).");

        return self::SUCCESS;
    }

    private function createCsv(Collection $leads): string
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to create the daily leads CSV.');
        }

        try {
            $this->writeCsvRow($stream, ['Lead Date', 'Lead Name', 'Phone Number', 'Follow-up Date', 'Outcome', 'Remarks', 'Next Follow-up Date']);
            foreach ($leads as $lead) {
                $leadData = [
                    $lead->created_at->setTimezone('Asia/Kolkata')->format('Y-m-d'),
                    $lead->lead_name,
                    $lead->mobile_number,
                ];

                if ($lead->followups->isEmpty()) {
                    $this->writeCsvRow($stream, [...$leadData, '', '', '', '']);

                    continue;
                }

                foreach ($lead->followups as $followup) {
                    $this->writeCsvRow($stream, [
                        ...$leadData,
                        $followup->followup_at->format('Y-m-d H:i:s'),
                        $followup->outcome,
                        $followup->remarks ?? '',
                        $followup->next_followup_at?->format('Y-m-d H:i:s') ?? '',
                    ]);
                }
            }

            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) {
                throw new RuntimeException('Unable to read the daily leads CSV.');
            }

            return "\xEF\xBB\xBF".$csv;
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream */
    private function writeCsvRow($stream, array $values): void
    {
        $row = array_map([LeadData::class, 'safeCsv'], $values);
        if (fputcsv($stream, $row, ',', '"', '') === false) {
            throw new RuntimeException('Unable to write the daily leads CSV.');
        }
    }
}
