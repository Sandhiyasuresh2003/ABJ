@extends('layouts.app')
@section('title','Add site visit')
@section('heading','Add site visit')
@section('breadcrumb','Leads / Site visits')
@section('content')
@include('leads.nav')
<form method="POST" action="{{ route('leads.site-visits.task-store') }}" class="max-w-2xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-soft">
    @csrf
    <div>
        <label for="mobile-number" class="mb-1 block text-sm font-semibold">Lead mobile number *</label>
        <input id="mobile-number" class="field" type="tel" name="mobile_number" maxlength="25" value="{{ old('mobile_number') }}" required>
    </div>
    <div>
        <label for="visit-date" class="mb-1 block text-sm font-semibold">Visit date *</label>
        <input id="visit-date" class="field" type="date" name="visit_date" min="{{ today()->toDateString() }}" value="{{ old('visit_date', today()->toDateString()) }}" required>
    </div>
    <div>
        <label for="visit-details" class="mb-1 block text-sm font-semibold">Details</label>
        <textarea id="visit-details" class="field" rows="4" name="details" maxlength="2000">{{ old('details') }}</textarea>
    </div>
    <div class="flex gap-3">
        <button class="btn btn-primary">Save site visit</button>
        <a class="btn btn-light" href="{{ route('leads.completed-site-visits') }}">Cancel</a>
    </div>
</form>
@endsection
