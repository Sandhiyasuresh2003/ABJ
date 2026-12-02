@forelse($entries as $entry)
    @php
        $levelClasses = match ($entry['level']) {
            'critical' => 'border-red-300 bg-red-100 text-red-900',
            'error' => 'border-rose-200 bg-rose-50 text-rose-800',
            'warning' => 'border-amber-200 bg-amber-50 text-amber-800',
            'debug' => 'border-slate-200 bg-slate-100 text-slate-700',
            default => 'border-blue-200 bg-blue-50 text-blue-800',
        };
        $sourceName = $entry['source_file'] ? basename(str_replace('\\', '/', $entry['source_file'])) : null;
    @endphp
    <tr class="align-top hover:bg-slate-50/70">
        <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600">{{ $entry['timestamp'] }}</td>
        <td class="px-4 py-3"><span class="inline-flex rounded-full border px-2.5 py-1 text-[10px] font-bold uppercase {{ $levelClasses }}">{{ $entry['level'] }}</span></td>
        <td class="max-w-xl px-4 py-3 text-sm text-slate-800"><p class="break-words">{{ $entry['message'] }}</p></td>
        <td class="px-4 py-3 text-xs text-slate-600">
            @if($sourceName)
                <span class="font-medium">{{ $sourceName }}</span>
            @else
                <span class="text-slate-400">Not recorded</span>
            @endif
        </td>
        <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600">{{ $entry['line_number'] ?? '—' }}</td>
        <td class="px-4 py-3">
            @if($selectedFile)
                <button class="text-sm font-semibold text-navy-900 underline decoration-yellow-500 underline-offset-4 hover:text-navy-950"
                    type="button" data-log-detail data-file="{{ $selectedFile }}" data-offset="{{ $entry['offset'] }}">View Details</button>
                <div class="mt-2 hidden max-w-xl space-y-3 rounded-xl border border-slate-200 bg-white p-4" data-log-detail-panel></div>
            @else
                <span class="text-slate-400">—</span>
            @endif
        </td>
    </tr>
@empty
    <tr>
        <td colspan="6" class="px-4 py-12 text-center">
            <p class="font-semibold text-navy-950">No matching log entries</p>
            <p class="mt-1 text-sm text-slate-500">Try another file, date range, level, or search term.</p>
        </td>
    </tr>
@endforelse
