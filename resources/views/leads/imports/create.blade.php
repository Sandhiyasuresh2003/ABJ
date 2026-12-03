@extends('layouts.app')
@section('title','Import leads')
@section('heading','Import leads')
@section('breadcrumb','Leads / Import')
@section('content')
@include('leads.nav')
<div class="relative isolate max-w-3xl overflow-hidden rounded-2xl border border-white/70 bg-white/65 p-6 shadow-xl shadow-slate-900/10 backdrop-blur-md"><div aria-hidden="true" class="pointer-events-none absolute -right-14 -top-20 -z-10 h-64 w-64 rounded-full border-[32px] border-emerald-800/5"></div><h2 class="text-lg font-bold text-navy-950">Upload a lead spreadsheet</h2><p class="mt-2 text-sm text-slate-600">Upload → select worksheet and columns → review validation → confirm import. No leads are saved before confirmation.</p>
<a id="lead-template-download" class="btn btn-light mt-5" href="{{ route('leads.imports.template', ['import_type' => 'new']) }}">Download lead template</a>
<form method="POST" action="{{ route('leads.imports.store') }}" enctype="multipart/form-data" class="mt-6 space-y-5">@csrf
<div><label for="import-type" class="mb-2 block text-sm font-semibold">Import type *</label><select id="import-type" class="field" name="import_type" required><option value="new">New leads</option><option value="old">Old leads</option></select></div>
<div><label for="file" class="mb-2 block text-sm font-semibold">XLSX or CSV file *</label><input id="file" class="field" type="file" name="file" accept=".xlsx,.csv" required></div>
<p class="text-xs text-slate-500"><strong>New leads:</strong> Mobile number, date and project category. Valid leads are assigned round-robin to ABJ-001 through ABJ-004.<br><strong>Old leads:</strong> Date, mobile number, employee ID and follow-up data are matched to existing leads.</p>
<button class="btn btn-primary">Upload and choose columns</button></form></div>
<script>
document.getElementById('import-type')?.addEventListener('change', function () {
    const download = document.getElementById('lead-template-download');
    if (download) {
        download.href = @json(route('leads.imports.template')).concat('?import_type=', encodeURIComponent(this.value));
        download.textContent = this.value === 'old' ? 'Download old leads template' : 'Download new leads template';
    }
});
</script>
@endsection
