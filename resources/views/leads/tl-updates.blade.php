@extends('layouts.app')
@section('title', 'TL updates')
@section('heading', 'TL-updated leads')
@section('breadcrumb', 'Leads / TL updates')
@section('content')
@include('leads.nav')
<section class="overflow-hidden rounded-2xl border border-white/70 bg-white/70 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <div class="border-b border-slate-200 px-5 py-4">
        <h2 class="font-bold text-navy-950">Changes made by your Team Leader</h2>
        <p class="mt-1 text-sm text-slate-500">Most recent changes appear first. Updated values are highlighted.</p>
    </div>
    <div class="divide-y divide-slate-200">
        @forelse($audits as $audit)
            @php
                $fieldLabels = [
                    'lead_name' => 'Lead name',
                    'mobile_number' => 'Mobile number',
                    'location' => 'Location',
                    'requirement' => 'Requirement',
                    'project_category' => 'Project category',
                    'status' => 'Lead status',
                    'assigned_to' => 'Assigned employee',
                    'site_visit_status' => 'Site visit result',
                ];
            @endphp
            <article class="bg-amber-50/70 p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <a class="font-bold text-navy-950 underline decoration-emerald-700/40 underline-offset-2" href="{{ route('leads.show', $audit->lead) }}">
                            {{ $audit->lead->lead_name ?: 'Name not provided' }}
                        </a>
                        <p class="mt-1 text-xs text-slate-500">Updated by {{ $audit->actor->name }} · {{ $audit->created_at->format('d M Y H:i') }}</p>
                    </div>
                    <span class="rounded-full bg-amber-200 px-3 py-1 text-xs font-bold text-amber-900">{{ str_replace('_', ' ', ucfirst($audit->event)) }}</span>
                </div>
                <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach(($audit->metadata['changes'] ?? []) as $field => $change)
                        <div class="rounded-xl border border-amber-200 bg-white p-3">
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $fieldLabels[$field] ?? str_replace('_', ' ', ucfirst($field)) }}</dt>
                            <dd class="mt-2 break-words text-sm text-slate-600"><span class="line-through">{{ $change['from'] ?: '—' }}</span></dd>
                            <dd class="mt-1 break-words rounded bg-emerald-100 px-2 py-1 text-sm font-semibold text-emerald-900">{{ $change['to'] ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </article>
        @empty
            <p class="px-5 py-12 text-center text-sm text-slate-600">There are no Team Leader changes on your assigned leads yet.</p>
        @endforelse
    </div>
    <div class="border-t border-slate-200 p-5">{{ $audits->links() }}</div>
</section>
@endsection
