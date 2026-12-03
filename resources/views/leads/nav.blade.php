@php
    $currentRoute = request()->route()?->getName();
    $activeTab = match (true) {
        $currentRoute === 'leads.dashboard' => 'dashboard',
        $currentRoute === 'leads.tl-updates' => 'tl-updates',
        $currentRoute === 'leads.completed-site-visits' || $currentRoute === 'leads.site-visits.create' => 'site-visits',
        $currentRoute === 'leads.index' && request('tab') === 'followups' => 'followups',
        $currentRoute === 'leads.index' && request('tab') === 'fresh' => 'fresh',
        $currentRoute === 'leads.index' || $currentRoute === 'leads.show' || $currentRoute === 'leads.edit' || $currentRoute === 'leads.assignment' || $currentRoute === 'leads.followup' => 'all',
        $currentRoute === 'leads.create' || $currentRoute === 'leads.store' || $currentRoute === 'leads.update' => 'new',
        $currentRoute === 'leads.imports.create' || $currentRoute === 'leads.imports.show' || $currentRoute === 'leads.imports.preview' => 'imports',
        default => null,
    };
@endphp

<nav class="flex flex-wrap gap-2" aria-label="Lead management">
    <a class="btn {{ $activeTab === 'all' ? 'btn-primary' : 'btn-light' }}" href="{{ route('leads.index') }}">{{ auth()->user()->role === 'employee' ? 'My assigned leads' : 'All leads' }}</a>
    <a class="btn {{ $activeTab === 'followups' ? 'btn-primary' : 'btn-light' }}" href="{{ route('leads.index', ['tab' => 'followups']) }}">Wanted follow-ups</a>
    <a class="btn {{ $activeTab === 'fresh' ? 'btn-primary' : 'btn-light' }}" href="{{ route('leads.index', ['tab' => 'fresh']) }}">Fresh leads</a>
    <a class="btn {{ $activeTab === 'site-visits' ? 'btn-primary' : 'btn-light' }}" href="{{ route('leads.completed-site-visits') }}">Site visits</a>
    @if(auth()->user()->role === 'employee')<a class="btn {{ $activeTab === 'tl-updates' ? 'btn-primary' : 'btn-light' }}" href="{{ route('leads.tl-updates') }}">TL updates</a>@endif
    @can('create', App\Models\Lead::class)<a class="btn {{ $activeTab === 'new' ? 'btn-primary' : 'btn-light' }}" href="{{ route('leads.create') }}">New lead</a>@endcan
    @can('import', App\Models\Lead::class)<a class="btn {{ $activeTab === 'imports' ? 'btn-primary' : 'btn-light' }}" href="{{ route('leads.imports.create') }}">Import leads</a>@endcan
</nav>
<p id="lead-loading" class="hidden rounded-lg bg-green-50 p-3 text-sm text-green-800" role="status" aria-live="polite">Processing your request…</p>
@once
<script>document.addEventListener('submit',function(event){if(!event.defaultPrevented){document.getElementById('lead-loading')?.classList.remove('hidden');}});</script>
@endonce
