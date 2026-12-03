<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Leads\DailyLeadBackup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LeadBackupController extends Controller
{
    public function index()
    {
        $backups = collect(Storage::disk('local')->files(DailyLeadBackup::DIRECTORY))
            ->filter(fn (string $path) => preg_match('~^lead-backups/daily-leads-\d{4}-\d{2}-\d{2}\.csv$~', $path))
            ->map(fn (string $path) => [
                'date' => substr(basename($path), strlen('daily-leads-'), 10),
                'size' => Storage::disk('local')->size($path),
                'path' => $path,
            ])
            ->sortByDesc('date')
            ->values();

        return view('admin.lead-backups.index', [
            'backups' => $backups,
            'defaultDate' => today('Asia/Kolkata')->subDay()->toDateString(),
        ]);
    }

    public function store(Request $request, DailyLeadBackup $backup)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $result = $backup->createForDate($data['date']);

        return redirect()->route('admin.lead-backups.index')
            ->with('success', "Backup saved for {$result['date']} ({$result['lead_count']} leads).");
    }

    public function download(string $date)
    {
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), 404);
        $path = DailyLeadBackup::DIRECTORY.'/daily-leads-'.$date.'.csv';
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'daily-leads-'.$date.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
