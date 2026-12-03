@extends('layouts.app')
@section('title', 'Daily Lead Backups')
@section('heading', 'Daily Lead Backups')
@section('breadcrumb', 'Administration / Lead Backups')
@section('content')
<section class="page-intro">
    <h2 class="text-2xl font-bold text-navy-950">Date-wise lead backups</h2>
    <p class="mt-1 text-sm text-slate-600">Daily CSV backups are stored privately on the server. They are not emailed.</p>
</section>

<form method="POST" action="{{ route('admin.lead-backups.store') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft">
    @csrf
    <div class="w-full sm:max-w-xs">
        <label for="backup-date" class="mb-1 block text-sm font-semibold">Backup date</label>
        <input id="backup-date" class="field" type="date" name="date" max="{{ today('Asia/Kolkata')->toDateString() }}" value="{{ old('date', $defaultDate) }}" required>
    </div>
    <button class="btn btn-primary">Create / refresh backup</button>
</form>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft">
    <div class="border-b border-slate-200 px-5 py-4">
        <h2 class="font-bold text-navy-950">Saved backups</h2>
        <p class="mt-1 text-sm text-slate-500">Each CSV contains leads created on that date and their follow-up history.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                <tr><th class="px-5 py-3">Backup date</th><th class="px-5 py-3">File size</th><th class="px-5 py-3">Action</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($backups as $backup)
                    <tr>
                        <td class="px-5 py-4 font-semibold">{{ \Illuminate\Support\Carbon::parse($backup['date'])->format('d M Y') }}</td>
                        <td class="px-5 py-4">{{ number_format($backup['size'] / 1024, 1) }} KB</td>
                        <td class="px-5 py-4"><a class="btn btn-light" href="{{ route('admin.lead-backups.download', $backup['date']) }}">Download CSV</a></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-5 py-10 text-center text-slate-500">No backups saved yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
