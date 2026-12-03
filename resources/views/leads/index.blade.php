@extends('layouts.app')
@section('title', ($filters['tab'] ?? 'all') === 'followups' ? 'Wanted follow-ups' : ((($filters['tab'] ?? 'all') === 'fresh') ? 'Fresh leads' : (auth()->user()->role === 'employee' ? 'My assigned leads' : 'All leads')))
@section('heading', ($filters['tab'] ?? 'all') === 'followups' ? 'Wanted follow-ups' : ((($filters['tab'] ?? 'all') === 'fresh') ? 'Fresh leads' : (auth()->user()->role === 'employee' ? 'My assigned leads' : 'All leads')))
@section('breadcrumb','Leads')
@section('content')
@include('leads.nav')
<form id="lead-filters" method="GET" action="{{ route('leads.index') }}" class="rounded-2xl border border-white/70 bg-white/65 p-5 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <input type="hidden" name="tab" value="{{ $filters['tab'] ?? 'all' }}">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @if(in_array('mobile', config('leads.permissions.'.auth()->user()->role, []), true))
        <div><label for="mobile" class="mb-1 block text-sm font-semibold">Mobile number</label><input id="mobile" class="field" type="search" name="mobile" maxlength="25" inputmode="tel" value="{{ $filters['mobile'] ?? '' }}"></div>
        @endif
        <div><label for="status" class="mb-1 block text-sm font-semibold">Status</label><select id="status" class="field" name="status"><option value="">All leads</option><option value="Wanted" @selected(($filters['status'] ?? '') === 'Wanted')>Wanted</option><option value="Unwanted" @selected(($filters['status'] ?? '') === 'Unwanted')>Unwanted</option></select></div>
        <div><label for="date" class="mb-1 block text-sm font-semibold">Next follow-up date</label><input id="date" class="field" type="date" name="date" value="{{ $filters['date'] ?? '' }}"></div>
    </div>
    <div class="mt-4 flex flex-wrap gap-3"><button class="btn btn-primary">Apply filters</button><a class="btn btn-light" href="{{ route('leads.index') }}">Reset</a>@can('export',App\Models\Lead::class)<a class="btn btn-light" href="{{ route('leads.export',$filters) }}" onclick="return confirm('Download the customer details matching these filters?')">Export filtered CSV</a>@endcan</div>
</form>
<div class="overflow-hidden rounded-2xl border border-white/70 bg-white/70 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <p class="border-b border-white/60 bg-white/30 px-5 py-3 text-sm font-medium text-slate-700">{{ $leads->total() }} matching leads</p>
    @can('bulkDelete', \App\Models\Lead::class)
    <form id="lead-bulk-delete" method="POST" action="{{ route('leads.bulk-destroy') }}" class="flex flex-wrap items-center gap-3 border-b border-white/60 bg-white/30 px-5 py-3" onsubmit="return confirm('Permanently delete the selected leads and all their follow-ups, assignments, and site-visit history? This cannot be undone.')">
        @csrf @method('DELETE')
        <button id="lead-bulk-delete-button" class="btn btn-danger" type="submit" disabled>Delete selected leads (<span id="lead-selected-count">0</span>)</button>
        <span class="text-xs text-slate-600">Select leads on this page. Deletion is permanent.</span>
    </form>
    @endcan
    <div class="max-h-[60vh] overflow-auto"><table class="w-full text-left text-sm"><thead class="sticky top-0 z-10 bg-emerald-950/90 text-xs uppercase tracking-wide text-emerald-50"><tr>@can('bulkDelete', \App\Models\Lead::class)<th class="px-4 py-3"><input id="select-all-leads" type="checkbox" aria-label="Select all leads on this page"></th>@endcan @foreach(['Lead / Mobile','Status','Follow-ups','Next follow-up','Actions'] as $heading)<th class="whitespace-nowrap px-4 py-3">{{ $heading }}</th>@endforeach</tr></thead><tbody class="divide-y divide-white/70">
    @forelse($leads as $lead)
    @php($negativeOutcome = in_array($lead->lastFollowup?->outcome, ['Not Interested', 'Wrong Enquiry'], true))
    <tr class="align-top transition {{ $negativeOutcome ? 'bg-rose-100 ring-1 ring-inset ring-rose-300' : 'bg-white/45 hover:bg-white/75' }}">
        @can('bulkDelete', \App\Models\Lead::class)<td class="px-4 py-4"><input class="lead-select" type="checkbox" name="lead_ids[]" value="{{ $lead->id }}" form="lead-bulk-delete" aria-label="Select lead {{ $lead->id }}"></td>@endcan
        <td class="px-4 py-4"><a class="font-semibold text-navy-950 hover:underline" href="{{ route('leads.show',$lead) }}">{{ $lead->lead_name ?: 'Name not provided' }}</a><p class="mt-1 whitespace-nowrap text-xs text-slate-500">{{ $lead->displayMobile(auth()->user()) }}</p></td>
        <td class="px-4 py-4">
            @can('status',$lead)
            <form method="POST" action="{{ route('leads.status',$lead) }}" class="flex min-w-36 flex-col gap-2">
                @csrf @method('PATCH')
                <select class="field {{ $lead->status === 'Active' ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-rose-300 bg-rose-100 text-rose-800' }}" name="status" aria-label="Lead status">
                    <option value="Active" @selected($lead->status === 'Active')>Wanted</option>
                    <option value="Inactive" @selected($lead->status === 'Inactive')>Unwanted</option>
                </select>
                <input type="hidden" name="reason" value="Updated from leads table">
                <button class="btn btn-light">Save status</button>
            </form>
            @else
            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $lead->status === 'Active' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">{{ $lead->status === 'Active' ? 'Wanted' : 'Unwanted' }}</span>
            @endcan
        </td>
        <td class="max-w-sm px-4 py-4">
            @if($lead->followups->isNotEmpty())
                <p class="text-sm">{{ $lead->followups->pluck('outcome')->unique()->implode(', ') }}</p>
                @if($lead->lastFollowup?->remarks)
                    <p class="mt-1 max-w-xs break-words text-xs text-slate-500">Remarks: {{ $lead->lastFollowup->remarks }}</p>
                @endif
            @else
                <span class="text-slate-400">No follow-ups</span>
            @endif
        </td>
        <td class="px-4 py-4">
            @can('followup',$lead)
            <form method="POST" action="{{ route('leads.next-followup.store',$lead) }}" class="flex min-w-72 flex-col gap-2">
                @csrf @method('PATCH')
                <select class="field client-action" name="outcome" required>
                    <option value="">Client action</option>
                    @foreach(App\Models\LeadFollowup::OUTCOMES as $outcome)
                        <option value="{{ $outcome }}" @selected(old('outcome', $lead->lastFollowup?->outcome) === $outcome)>{{ $outcome }}</option>
                    @endforeach
                </select>
                <input class="field next-followup-field" type="datetime-local" name="next_followup_at" min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('next_followup_at', $lead->lastFollowup?->next_followup_at?->format('Y-m-d\TH:i')) }}">
                <input class="field" type="text" name="remarks" maxlength="3000" value="{{ old('remarks', $lead->lastFollowup?->remarks) }}" placeholder="Remarks">
                <button class="btn btn-primary">Save</button>
            </form>
            @else
                <span class="text-sm">{{ $lead->lastFollowup?->next_followup_at?->format('d M Y h:i A') ?? 'Not scheduled' }}</span>
            @endcan
        </td>
        <td class="px-4 py-4">@can('update',$lead)<a class="mb-2 block text-xs font-semibold text-emerald-800 underline underline-offset-2" href="{{ route('leads.edit',$lead) }}">Edit lead</a>@endcan <a class="text-xs font-semibold text-emerald-800 underline underline-offset-2" href="{{ route('leads.followups.history',$lead) }}">Show follow-ups</a></td>
    </tr>
    @empty<tr><td colspan="{{ auth()->user()->role === 'owner' ? 6 : 5 }}" class="bg-white/45 px-5 py-12 text-center text-slate-600">No leads match these filters.</td></tr>@endforelse
    </tbody></table></div><div class="border-t border-slate-200 p-5">{{ $leads->links() }}</div>
</div>

@if(($filters['tab'] ?? 'all') === 'all')
<section class="overflow-hidden rounded-2xl border border-white/70 bg-white/70 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <div class="border-b border-white/70 px-5 py-4"><h2 class="font-bold text-navy-950">Next follow-ups by date</h2></div>
    <div class="divide-y divide-slate-200">
        @forelse($nextFollowups as $lead)
            <a href="{{ route('leads.show',$lead) }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 transition hover:bg-white/80">
                <div><p class="font-semibold text-navy-950">{{ $lead->lead_name ?: 'Name not provided' }}</p><p class="mt-1 text-xs text-slate-500">{{ $lead->displayMobile(auth()->user()) }}</p></div>
                <p class="font-semibold text-emerald-800">{{ $lead->lastFollowup->next_followup_at->format('d M Y, h:i A') }}</p>
            </a>
        @empty
            <p class="px-5 py-10 text-center text-sm text-slate-500">No next follow-ups scheduled.</p>
        @endforelse
    </div>
</section>
@endif
@once
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('lead-filters');
    const mobile = document.getElementById('mobile');
    if (!form || !mobile) return;

    let timeout;
    mobile.addEventListener('input', function () {
        clearTimeout(timeout);
        timeout = setTimeout(function () {
            if (mobile.value.trim() === '' || mobile.value.trim().length >= 1) {
                form.submit();
            }
        }, 300);
    });

    document.querySelectorAll('.client-action').forEach(function (select) {
        const rowForm = select.closest('form');
        const nextField = rowForm?.querySelector('.next-followup-field');
        const syncNextField = function () {
            const requiresNext = ['RNR', 'Busy', 'Another Call'].includes(select.value);
            if (nextField) {
                nextField.classList.toggle('hidden', !requiresNext);
                nextField.required = requiresNext;
                if (!requiresNext) nextField.value = '';
            }
        };
        select.addEventListener('change', syncNextField);
        syncNextField();
    });

    const selectAll = document.getElementById('select-all-leads');
    const selectedLeads = Array.from(document.querySelectorAll('.lead-select'));
    const deleteButton = document.getElementById('lead-bulk-delete-button');
    const selectedCount = document.getElementById('lead-selected-count');
    const updateSelection = function () {
        const selected = selectedLeads.filter(function (checkbox) { return checkbox.checked; }).length;
        if (deleteButton) deleteButton.disabled = selected === 0;
        if (selectedCount) selectedCount.textContent = String(selected);
        if (selectAll) {
            selectAll.checked = selected > 0 && selected === selectedLeads.length;
            selectAll.indeterminate = selected > 0 && selected < selectedLeads.length;
        }
    };
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            selectedLeads.forEach(function (checkbox) { checkbox.checked = selectAll.checked; });
            updateSelection();
        });
    }
    selectedLeads.forEach(function (checkbox) { checkbox.addEventListener('change', updateSelection); });
});
</script>
@endonce
@endsection
