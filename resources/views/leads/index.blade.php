@extends('layouts.app')
@section('title', auth()->user()->role === 'employee' ? 'My assigned leads' : 'All leads')
@section('heading', auth()->user()->role === 'employee' ? 'My assigned leads' : 'All leads')
@section('breadcrumb','Leads')
@section('content')
@include('leads.nav')
<form method="GET" action="{{ route('leads.index') }}" class="rounded-2xl border border-white/70 bg-white/65 p-5 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @if(in_array('mobile', config('leads.permissions.'.auth()->user()->role, []), true))
        <div><label for="mobile" class="mb-1 block text-sm font-semibold">Mobile number</label><input id="mobile" class="field" type="search" name="mobile" maxlength="25" inputmode="tel" value="{{ $filters['mobile'] ?? '' }}"></div>
        @endif
        <div><label for="project-category" class="mb-1 block text-sm font-semibold">Project category</label><input id="project-category" class="field" type="search" name="project_category" maxlength="100" placeholder="Any category" value="{{ $filters['project_category'] ?? '' }}"></div>
        <div><label for="employee" class="mb-1 block text-sm font-semibold">Assigned employee</label><select id="employee" class="field" name="assigned_to"><option value="">All accessible employees</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected(($filters['assigned_to']??'')==$employee->id)>{{ $employee->employee_code }} — {{ $employee->name }}</option>@endforeach</select></div>
        <div><label for="text" class="mb-1 block text-sm font-semibold">Follow-up outcome or requirement text</label><input id="text" class="field" type="search" name="text" maxlength="1000" value="{{ $filters['text'] ?? '' }}"></div>
    </div>
    <div class="mt-4 flex flex-wrap gap-3"><button class="btn btn-primary">Apply filters</button><a class="btn btn-light" href="{{ route('leads.index') }}">Reset</a>@can('export',App\Models\Lead::class)<a class="btn btn-light" href="{{ route('leads.export',$filters) }}" onclick="return confirm('Download the customer details matching these filters?')">Export filtered CSV</a>@endcan</div>
</form>
<div class="overflow-hidden rounded-2xl border border-white/70 bg-white/70 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <p class="border-b border-white/60 bg-white/30 px-5 py-3 text-sm font-medium text-slate-700">{{ $leads->total() }} matching leads</p>
    <div class="max-h-[60vh] overflow-auto"><table class="w-full text-left text-sm"><thead class="sticky top-0 z-10 bg-emerald-950/90 text-xs uppercase tracking-wide text-emerald-50"><tr>@foreach(['Lead name','Mobile number','Assigned employee','Site visit','Status','Actions'] as $heading)<th class="whitespace-nowrap px-4 py-3">{{ $heading }}</th>@endforeach</tr></thead><tbody class="divide-y divide-white/70">
    @forelse($leads as $lead)
    @php
        $negativeOutcome = in_array($lead->lastFollowup?->outcome, ['Not Interested', 'Wrong Enquiry'], true);
        $priorityLead = auth()->user()->role === 'employee'
            && ! $negativeOutcome
            && (filled($lead->latest_tl_update_at) || in_array($lead->latest_site_visit_status, ['success', 'failed'], true));
    @endphp
    <tr class="align-top transition {{ $negativeOutcome ? 'bg-rose-100 ring-1 ring-inset ring-rose-300' : ($priorityLead ? 'bg-amber-50 ring-1 ring-inset ring-amber-200' : 'bg-white/45 hover:bg-white/75') }}">
        <td class="px-4 py-4"><a class="font-semibold text-navy-950 hover:underline" href="{{ route('leads.show',$lead) }}">{{ $lead->lead_name ?: 'Name not provided' }}</a><a class="ml-3 text-xs font-semibold text-emerald-800 underline decoration-emerald-700/40 underline-offset-2 hover:text-emerald-950" href="{{ route('leads.followups.history',$lead) }}">Show follow-ups</a>@if($negativeOutcome)<p class="mt-1 text-xs font-bold text-rose-800">{{ $lead->lastFollowup->outcome }}</p>@elseif($priorityLead)<p class="mt-1 text-xs font-bold text-amber-800">Updated / site visit — priority</p>@endif</td>
        <td class="whitespace-nowrap px-4 py-4">{{ $lead->displayMobile(auth()->user()) }}</td>
        <td class="px-4 py-4">{{ $lead->employee?->name ?? 'Unassigned' }}</td>
        <td class="px-4 py-4">@if($lead->latestSiteVisitTask)<span class="font-semibold">{{ $lead->latestSiteVisitTask->status === 'success' ? 'Success' : ucfirst($lead->latestSiteVisitTask->status) }}</span><p class="mt-1 text-xs text-slate-500">{{ $lead->latestSiteVisitTask->visit_date->format('d M Y') }}</p>@if($lead->latestSiteVisitTask->teamLeader)<p class="mt-1 text-xs text-slate-500">{{ $lead->latestSiteVisitTask->teamLeader->name }}</p>@endif @else<span class="text-slate-400">—</span>@endif</td>
        <td class="px-4 py-4"><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $lead->status === 'Active' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">{{ $lead->status }}</span></td>
        <td class="px-4 py-4"><div class="flex flex-wrap gap-2">
            @can('update',$lead)<a class="text-xs font-semibold text-emerald-800 underline underline-offset-2" href="{{ route('leads.edit',$lead) }}">Edit</a>@endcan
            @can('followup',$lead)<a class="text-xs font-semibold text-emerald-800 underline underline-offset-2" href="{{ route('leads.followup',$lead) }}">Add follow-up</a>@endcan
            @can('status',$lead)<a class="text-xs font-semibold text-emerald-800 underline underline-offset-2" href="{{ route('leads.show',$lead) }}#lead-status">Edit status</a>@endcan
        </div></td>
    </tr>
    @empty<tr><td colspan="6" class="bg-white/45 px-5 py-12 text-center text-slate-600">No leads match these filters. Clear filters or add a lead if you have permission.</td></tr>@endforelse
    </tbody></table></div><div class="border-t border-slate-200 p-5">{{ $leads->links() }}</div>
</div>
@endsection
