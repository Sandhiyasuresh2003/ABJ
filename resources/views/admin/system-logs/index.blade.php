@extends('layouts.app')
@section('title', $errorsOnly ? 'Error Logs' : 'Application Logs')
@section('heading', $errorsOnly ? 'Error Logs' : 'Application Logs')
@section('breadcrumb', 'System Monitoring / '.($errorsOnly ? 'Error Logs' : 'Application Logs'))
@section('content')
<section class="page-intro">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold text-navy-950">System Monitoring</h2>
            <p class="mt-1 text-sm">Read-only Laravel application logs. Sensitive credential patterns are redacted.</p>
        </div>
        <div class="flex gap-2">
            <a class="btn {{ $errorsOnly ? 'btn-light' : 'btn-primary' }}" href="{{ route('admin.system-logs.index') }}">Application Logs</a>
            <a class="btn {{ $errorsOnly ? 'btn-primary' : 'btn-light' }}" href="{{ route('admin.system-logs.errors') }}">Error Logs</a>
        </div>
    </div>
</section>

<section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5" aria-label="Log summary">
    <article class="rounded-2xl border border-slate-200 border-t-4 border-t-yellow-500 bg-white p-5 shadow-soft">
        <p class="text-sm font-semibold text-slate-500">Total Logs</p>
        <p id="stat-total" class="mt-2 text-3xl font-bold text-navy-950">{{ number_format($page['summary']['total']) }}</p>
        <p class="mt-1 text-xs text-slate-500">Selected file</p>
    </article>
    <article class="rounded-2xl border border-slate-200 border-t-4 border-t-rose-500 bg-white p-5 shadow-soft">
        <p class="text-sm font-semibold text-slate-500">Errors</p>
        <p id="stat-errors" class="mt-2 text-3xl font-bold text-rose-700">{{ number_format($page['summary']['errors']) }}</p>
    </article>
    <article class="rounded-2xl border border-slate-200 border-t-4 border-t-red-800 bg-white p-5 shadow-soft">
        <p class="text-sm font-semibold text-slate-500">Critical Errors</p>
        <p id="stat-critical" class="mt-2 text-3xl font-bold text-red-800">{{ number_format($page['summary']['critical']) }}</p>
    </article>
    <article class="rounded-2xl border border-slate-200 border-t-4 border-t-amber-500 bg-white p-5 shadow-soft">
        <p class="text-sm font-semibold text-slate-500">Warnings</p>
        <p id="stat-warnings" class="mt-2 text-3xl font-bold text-amber-700">{{ number_format($page['summary']['warnings']) }}</p>
    </article>
    <article class="rounded-2xl border border-slate-200 border-t-4 border-t-yellow-500 bg-white p-5 shadow-soft sm:col-span-2 xl:col-span-1">
        <p class="text-sm font-semibold text-slate-500">Latest Error</p>
        <p id="stat-latest-error" class="mt-2 text-sm font-bold text-navy-950">{{ $page['summary']['latest_error'] ?? 'None recorded' }}</p>
    </article>
</section>

<form id="log-filters" method="GET" action="{{ route($routeName) }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
        <div class="xl:col-span-2">
            <label for="log-file" class="mb-1.5 block text-sm font-semibold">Log file</label>
            <select id="log-file" class="field" name="file">
                @forelse($page['files'] as $file)
                    <option value="{{ $file['name'] }}" @selected($page['selected_file'] === $file['name'])>{{ $file['name'] }} · {{ number_format($file['size'] / 1024, 1) }} KB</option>
                @empty
                    <option value="">No Laravel log files found</option>
                @endforelse
            </select>
        </div>
        <div>
            <label for="log-from" class="mb-1.5 block text-sm font-semibold">From date</label>
            <input id="log-from" class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </div>
        <div>
            <label for="log-to" class="mb-1.5 block text-sm font-semibold">To date</label>
            <input id="log-to" class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </div>
        <div>
            <label for="log-level" class="mb-1.5 block text-sm font-semibold">Log level</label>
            <select id="log-level" class="field" name="level">
                <option value="">All levels</option>
                @foreach(['critical' => 'Critical', 'error' => 'Error', 'warning' => 'Warning', 'info' => 'Info', 'debug' => 'Debug'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['level'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="log-message" class="mb-1.5 block text-sm font-semibold">Search message</label>
            <input id="log-message" class="field" type="search" name="message" maxlength="160" value="{{ $filters['message'] ?? '' }}" placeholder="Find text">
        </div>
        <div class="xl:col-span-2">
            <label for="log-source-file" class="mb-1.5 block text-sm font-semibold">Search source file</label>
            <input id="log-source-file" class="field" type="search" name="source_file" maxlength="160" value="{{ $filters['source_file'] ?? '' }}" placeholder="Controller, service, or file name">
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-3">
        <button class="btn btn-primary" type="submit">Apply filters</button>
        <button class="btn btn-light" id="refresh-logs" type="button" data-url="{{ $entriesUrl }}">Refresh</button>
        <span id="refresh-status" class="text-xs text-slate-500" aria-live="polite"></span>
        <span class="ml-auto text-xs text-slate-500">{{ number_format($page['total']) }} matching entries</span>
    </div>
</form>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-soft">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
        <div>
            <h2 class="font-bold text-navy-950">{{ $errorsOnly ? 'Errors and critical entries' : 'Application log entries' }}</h2>
            <p class="mt-1 text-xs text-slate-500">Newest entries appear first. Details are loaded only when requested.</p>
        </div>
        <span class="rounded-full border border-yellow-300 bg-yellow-50 px-3 py-1 text-xs font-semibold text-yellow-900">{{ $page['selected_file'] ?? 'No log file' }}</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[950px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Date &amp; Time</th>
                    <th class="px-4 py-3">Log Level</th>
                    <th class="px-4 py-3">Error Message</th>
                    <th class="px-4 py-3">File Name</th>
                    <th class="px-4 py-3">Line Number</th>
                    <th class="px-4 py-3">Actions</th>
                </tr>
            </thead>
            <tbody id="log-rows" class="divide-y divide-slate-100">
                @include('admin.system-logs.partials.rows', ['entries' => $page['entries'], 'selectedFile' => $page['selected_file']])
            </tbody>
        </table>
    </div>
    <div id="log-pagination">
        @include('admin.system-logs.partials.pagination', [
            'page' => $page,
            'routeName' => $routeName,
            'filters' => $filters,
            'baseUrl' => route($routeName),
        ])
    </div>
</section>

<script>
(() => {
    const form = document.getElementById('log-filters');
    const refresh = document.getElementById('refresh-logs');
    const status = document.getElementById('refresh-status');
    const rows = document.getElementById('log-rows');
    const pagination = document.getElementById('log-pagination');
    const detailEndpoint = @json($detailUrl);

    refresh?.addEventListener('click', async () => {
        refresh.disabled = true;
        status.textContent = 'Loading latest logs…';
        try {
            const params = new URLSearchParams(new FormData(form));
            const url = new URL(refresh.dataset.url, window.location.origin);
            params.forEach((value, key) => {
                if (value !== '') url.searchParams.set(key, value);
            });
            url.searchParams.set('page', '1');
            const response = await fetch(url, {
                headers: {Accept: 'application/json'},
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error('Unable to refresh logs.');
            const data = await response.json();
            rows.innerHTML = data.rows_html;
            pagination.innerHTML = data.pagination_html;
            document.getElementById('stat-total').textContent = Number(data.summary.total).toLocaleString();
            document.getElementById('stat-errors').textContent = Number(data.summary.errors).toLocaleString();
            document.getElementById('stat-critical').textContent = Number(data.summary.critical).toLocaleString();
            document.getElementById('stat-warnings').textContent = Number(data.summary.warnings).toLocaleString();
            document.getElementById('stat-latest-error').textContent = data.summary.latest_error || 'None recorded';
            const currentUrl = new URL(window.location.href);
            currentUrl.search = url.search;
            history.replaceState(null, '', currentUrl);
            status.textContent = `Updated ${new Date().toLocaleTimeString()}`;
        } catch (error) {
            status.textContent = error.message || 'Unable to refresh logs.';
        } finally {
            refresh.disabled = false;
        }
    });

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-log-detail]');
        if (!button || button.dataset.loaded === 'true') return;

        const panel = button.parentElement.querySelector('[data-log-detail-panel]');
        panel.classList.remove('hidden');
        panel.textContent = 'Loading details…';
        try {
            const url = new URL(detailEndpoint, window.location.origin);
            url.searchParams.set('file', button.dataset.file);
            url.searchParams.set('offset', button.dataset.offset);
            const response = await fetch(url, {
                headers: {Accept: 'application/json'},
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error('Unable to load this log entry.');
            const {entry} = await response.json();
            panel.replaceChildren();

            const fields = [
                ['Complete error message', entry.complete_message],
                ['Exception class', entry.exception_class],
                ['File path', entry.source_file],
                ['Line number', entry.line_number],
                ['Timestamp', entry.timestamp],
                ['Request URL', entry.request_url],
                ['HTTP method', entry.http_method],
                ['Authenticated user ID', entry.user_id],
            ];
            fields.forEach(([label, value]) => {
                if (value === null || value === '') return;
                const item = document.createElement('div');
                const title = document.createElement('p');
                title.className = 'text-xs font-semibold uppercase tracking-wide text-slate-500';
                title.textContent = label;
                const content = document.createElement('pre');
                content.className = 'mt-1 whitespace-pre-wrap break-words font-sans text-sm text-slate-800';
                content.textContent = String(value);
                item.append(title, content);
                panel.append(item);
            });

            if (entry.stack_trace) {
                const trace = document.createElement('details');
                trace.className = 'rounded-xl border border-slate-200 bg-slate-50 p-3';
                const summary = document.createElement('summary');
                summary.className = 'cursor-pointer text-sm font-semibold text-navy-950';
                summary.textContent = 'Stack trace';
                const content = document.createElement('pre');
                content.className = 'mt-3 max-h-96 overflow-auto whitespace-pre-wrap break-words text-xs text-slate-700';
                content.textContent = entry.stack_trace;
                trace.append(summary, content);
                panel.append(trace);
            }
            button.dataset.loaded = 'true';
        } catch (error) {
            panel.textContent = error.message || 'Unable to load this log entry.';
        }
    });
})();
</script>
@endsection
