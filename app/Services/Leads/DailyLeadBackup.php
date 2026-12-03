<?php

namespace App\Services\Leads;

use App\Models\Lead;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DailyLeadBackup
{
    public const DIRECTORY = 'lead-backups';

    public function createForDate(string $date): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Kolkata');
        $errors = CarbonImmutable::getLastErrors();
        if (! $day || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $day->toDateString() !== $date) {
            throw new \InvalidArgumentException('A valid backup date in YYYY-MM-DD format is required.');
        }

        $start = $day->startOfDay()->utc();
        $end = $day->endOfDay()->utc();
        $leads = Lead::query()
            ->with(['followups' => fn ($query) => $query->orderBy('followup_at')->orderBy('id')])
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $contents = $this->createCsv($leads);
        $path = self::DIRECTORY.'/daily-leads-'.$date.'.csv';
        if (! Storage::disk('local')->put($path, $contents)) {
            throw new RuntimeException('Unable to save the private daily leads backup.');
        }

        return ['date' => $date, 'path' => $path, 'lead_count' => $leads->count()];
    }

    private function createCsv(Collection $leads): string
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to create the daily leads CSV.');
        }

        try {
            $this->writeCsvRow($stream, [
                'Lead ID',
                'Lead Date',
                'Lead Name',
                'Phone Number',
                'Location',
                'Requirement',
                'Project Category',
                'Status',
                'Assigned Employee ID',
                'Created By User ID',
                'Follow-up Date',
                'Outcome',
                'Remarks',
                'Next Follow-up Date',
                'Follow-up By User ID',
            ]);
            foreach ($leads as $lead) {
                $leadData = [
                    (string) $lead->id,
                    $lead->created_at->setTimezone('Asia/Kolkata')->format('Y-m-d'),
                    (string) ($lead->lead_name ?? ''),
                    $lead->mobile_number,
                    $lead->location,
                    $lead->requirement,
                    $lead->project_category ?? '',
                    $lead->status,
                    $lead->assigned_to === null ? '' : (string) $lead->assigned_to,
                    $lead->created_by === null ? '' : (string) $lead->created_by,
                ];

                if ($lead->followups->isEmpty()) {
                    $this->writeCsvRow($stream, [...$leadData, '', '', '', '', '']);

                    continue;
                }

                foreach ($lead->followups as $followup) {
                    $this->writeCsvRow($stream, [
                        ...$leadData,
                        $followup->followup_at->setTimezone('Asia/Kolkata')->format('Y-m-d H:i:s'),
                        $followup->outcome,
                        $followup->remarks ?? '',
                        $followup->next_followup_at?->setTimezone('Asia/Kolkata')->format('Y-m-d H:i:s') ?? '',
                        $followup->created_by === null ? '' : (string) $followup->created_by,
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
        if (fputcsv($stream, array_map([LeadData::class, 'safeCsv'], $values), ',', '"', '') === false) {
            throw new RuntimeException('Unable to write the daily leads CSV.');
        }
    }
}
