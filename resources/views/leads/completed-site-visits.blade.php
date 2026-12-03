@extends('layouts.app')
@section('title','Completed site visits')
@section('heading','Completed site visits')
@section('breadcrumb','Leads / Completed site visits')
@section('content')
@include('leads.nav')

@if(auth()->user()->role === 'employee')
<div class="flex justify-end">
    <a class="btn btn-primary" href="{{ route('leads.site-visits.create') }}">Add site visit</a>
</div>
@endif

<section class="overflow-hidden rounded-2xl border border-white/70 bg-white/70 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <div class="border-b border-slate-200 px-5 py-4">
        <h2 class="font-bold text-navy-950">Pending site visits</h2>
    </div>
    <div class="divide-y divide-slate-200">
        @forelse($assignedTasks as $task)
            <article class="p-5">
                <div class="flex flex-wrap justify-between gap-3">
                    <a class="font-semibold text-navy-950 underline" href="{{ route('leads.show', $task->lead) }}">{{ $task->lead->lead_name ?: 'Name not provided' }}</a>
                    <span class="text-sm font-semibold text-amber-700">{{ $task->visit_date->format('d M Y') }}</span>
                </div>
                <p class="mt-2 text-sm text-slate-600">Assigned to: {{ $task->teamLeader->name ?? 'Team Leader' }}</p>
                @if($task->details)<p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $task->details }}</p>@endif
            </article>
        @empty
            <p class="px-5 py-10 text-center text-sm text-slate-500">No pending site visits.</p>
        @endforelse
    </div>
    <div class="border-t border-slate-200 p-5">{{ $assignedTasks->links('pagination::tailwind') }}</div>
</section>

<section class="overflow-hidden rounded-2xl border border-white/70 bg-white/70 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <div class="border-b border-slate-200 px-5 py-4">
        <h2 class="font-bold text-navy-950">Assigned and completed visits</h2>
        <p class="mt-1 text-sm text-slate-500">
            {{ auth()->user()->role === 'employee' ? 'Only site visits assigned to you are shown.' : 'All completed site visit requests are shown.' }}
        </p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-emerald-950/90 text-xs uppercase tracking-wide text-emerald-50">
                <tr>
                    <th class="px-4 py-3">Lead</th>
                    <th class="px-4 py-3">Employee</th>
                    <th class="px-4 py-3">Team Leader</th>
                    <th class="px-4 py-3">Visit date</th>
                    <th class="px-4 py-3">Outcome</th>
                    <th class="px-4 py-3">Notes</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($tasks as $task)
                    <tr class="align-top {{ $task->status === 'success' ? 'bg-emerald-50/70' : 'bg-rose-50/70' }}">
                        <td class="px-4 py-4">
                            <a class="font-semibold text-navy-950 underline" href="{{ route('leads.show', $task->lead) }}">{{ $task->lead->lead_name ?: 'Name not provided' }}</a>
                        </td>
                        <td class="px-4 py-4">{{ $task->employee->name ?? 'Unknown' }}</td>
                        <td class="px-4 py-4">{{ $task->teamLeader->name ?? 'Unknown' }}</td>
                        <td class="whitespace-nowrap px-4 py-4">{{ $task->visit_date->format('d M Y') }}</td>
                        <td class="px-4 py-4">
                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $task->status === 'success' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                {{ ucfirst($task->status) }}
                            </span>
                        </td>
                        <td class="max-w-md whitespace-pre-wrap break-words px-4 py-4">{{ $task->outcome_notes ?: $task->details ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500">No completed assigned site visits.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-200 p-5">{{ $tasks->links('pagination::tailwind') }}</div>
</section>

<section class="overflow-hidden rounded-2xl border border-white/70 bg-white/70 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <div class="border-b border-slate-200 px-5 py-4">
        <h2 class="font-bold text-navy-950">Previously recorded completed visits</h2>
    </div>
    <div class="divide-y divide-slate-200">
        @forelse($manualVisits as $visit)
            <article class="p-5">
                <div class="flex flex-wrap justify-between gap-3">
                    <a class="font-semibold text-navy-950 underline" href="{{ route('leads.show', $visit->lead) }}">{{ $visit->lead->lead_name ?: 'Name not provided' }}</a>
                    <span class="text-sm text-slate-500">{{ $visit->visit_date->format('d M Y') }}</span>
                </div>
                <p class="mt-2 text-sm text-slate-600">Assigned employee: {{ $visit->lead->employee->name ?? 'Unassigned' }}</p>
                @if($visit->details)<p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $visit->details }}</p>@endif
            </article>
        @empty
            <p class="px-5 py-10 text-center text-sm text-slate-500">No previously recorded visits.</p>
        @endforelse
    </div>
    <div class="border-t border-slate-200 p-5">{{ $manualVisits->links('pagination::tailwind') }}</div>
</section>
@endsection
