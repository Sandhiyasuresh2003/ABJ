@extends('layouts.app')
@section('title','Map lead columns')
@section('heading','Map lead columns')
@section('breadcrumb','Leads / Import')
@section('content')
@include('leads.nav')
<div class="max-w-4xl rounded-2xl border border-slate-200 bg-white p-6 shadow-soft">
    <h2 class="text-lg font-bold">{{ $import->original_filename }}</h2>
    <p class="mt-2 text-sm text-slate-500">Choose a worksheet and match the columns for {{ $import->import_type === 'old' ? 'old leads' : 'new leads' }}.</p>
    <form method="GET" action="{{ route('leads.imports.show',$import) }}" class="my-6 flex flex-wrap items-end gap-3">
        <div class="min-w-48 flex-1">
            <label for="sheet" class="mb-1 block text-sm font-semibold">Worksheet</label>
            <select id="sheet" class="field" name="sheet">@foreach($sheets as $index=>$info)<option value="{{ $index }}" @selected($sheet===$index)>{{ $info['worksheetName'] }}</option>@endforeach</select>
        </div>
        <button class="btn btn-light">Load worksheet columns</button>
    </form>
    <form method="POST" action="{{ route('leads.imports.preview',$import) }}" class="space-y-5">
        @csrf
        <input type="hidden" name="sheet" value="{{ $sheet }}">
        @if($import->import_type === 'old')
            @foreach(['mobile_number'=>'Mobile number *','lead_date'=>'Date *','employee_id'=>'Employee ID *','followups'=>'Follow-up data *'] as $field=>$label)
            <div>
                <label for="map-{{ $field }}" class="mb-1 block text-sm font-semibold">{{ $label }}</label>
                <select id="map-{{ $field }}" class="field" name="mapping[{{ $field }}]" required>
                    <option value="">Do not import this column</option>
                    @foreach($headers as $column=>$header)
                        @if(trim($header)!=='')
                        <option value="{{ $column }}" @selected((string)old('mapping.'.$field,$suggestions[$field]??'')==(string)$column)>{{ PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column+1) }} — {{ $header }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
            @endforeach
        @else
            @foreach(['mobile_number'=>'Mobile number *','lead_date'=>'Date *','requirement'=>'Requirement (optional)','project_category'=>'Project category *'] as $field=>$label)
            <div>
                <label for="map-{{ $field }}" class="mb-1 block text-sm font-semibold">{{ $label }}</label>
                <select id="map-{{ $field }}" class="field" name="mapping[{{ $field }}]" @required(in_array($field,['mobile_number','lead_date','project_category'],true))>
                    <option value="">Do not import this column</option>
                    @foreach($headers as $column=>$header)
                        @if(trim($header)!=='')
                        <option value="{{ $column }}" @selected((string)old('mapping.'.$field,$suggestions[$field]??'')==(string)$column)>{{ PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column+1) }} — {{ $header }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
            @endforeach
        @endif
        <p class="text-xs text-slate-500">Date accepts YYYY-MM-DD or DD-MM-YYYY; Excel date cells are supported.</p>
        <button class="btn btn-primary">Validate and preview</button>
        <a class="btn btn-light" href="{{ route('leads.imports.create') }}">Upload another file</a>
    </form>
</div>
@endsection
