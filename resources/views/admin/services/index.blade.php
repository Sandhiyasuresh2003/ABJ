@extends('layouts.app')
@section('title', 'Homepage Services')
@section('heading', 'Homepage Services')
@section('breadcrumb', 'Homepage Services')
@section('content')
<section class="page-intro">
    <h2 class="text-2xl font-bold">Homepage services</h2>
    <p class="mt-1 text-sm">Manage homepage cards and the service-specific details, brochure, location, and pricing shown on each public service page.</p>
</section>

<form method="POST" action="{{ route('admin.services.store') }}" enctype="multipart/form-data" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-soft sm:p-7">
    @csrf
    <h2 class="text-lg font-bold text-navy-950">Add a service</h2>
    <div class="grid gap-4 md:grid-cols-2">
        <div>
            <label for="new-service-title" class="mb-1.5 block text-sm font-semibold">Title *</label>
            <input id="new-service-title" class="field" name="title" value="{{ old('title') }}" maxlength="150" required>
        </div>
        <div>
            <label for="new-service-image" class="mb-1.5 block text-sm font-semibold">Image *</label>
            <input id="new-service-image" class="field" type="file" name="image" accept=".jpg,.jpeg,.png,.webp" required>
            <p class="mt-1 text-xs text-slate-500">JPG, PNG or WebP; up to 5 MB.</p>
        </div>
        <div>
            <label for="new-service-brochure" class="mb-1.5 block text-sm font-semibold">Brochure image</label>
            <input id="new-service-brochure" class="field" type="file" name="brochure" accept=".jpg,.jpeg,.png">
            <p class="mt-1 text-xs text-slate-500">JPG or PNG up to 20 MB.</p>
        </div>
        <div class="md:col-span-2">
            <label for="new-service-description" class="mb-1.5 block text-sm font-semibold">Description *</label>
            <textarea id="new-service-description" class="field" name="description" rows="3" maxlength="2000" required>{{ old('description') }}</textarea>
        </div>
        <div class="md:col-span-2">
            <label for="new-service-land-details" class="mb-1.5 block text-sm font-semibold">Land details</label>
            <textarea id="new-service-land-details" class="field" name="land_details" rows="4" maxlength="10000">{{ old('land_details') }}</textarea>
        </div>
        <div>
            <label for="new-service-land-layout" class="mb-1.5 block text-sm font-semibold">Land layout file</label>
            <input id="new-service-land-layout" class="field" type="file" name="land_layout" accept=".pdf,.jpg,.jpeg,.png">
            <p class="mt-1 text-xs text-slate-500">PDF, JPG or PNG; up to 20 MB.</p>
        </div>
        <div>
            <label for="new-service-location" class="mb-1.5 block text-sm font-semibold">Location</label>
            <input id="new-service-location" class="field" name="location" value="{{ old('location') }}" maxlength="500">
            <p class="mt-1 text-xs text-slate-500">Address, place name, or coordinates. A map link is created on the public page.</p>
        </div>
        <div>
            <label for="new-service-price-details" class="mb-1.5 block text-sm font-semibold">Price details</label>
            <textarea id="new-service-price-details" class="field" name="price_details" rows="4" maxlength="3000">{{ old('price_details') }}</textarea>
        </div>
    </div>
    <div class="flex justify-end">
        <button class="btn btn-primary">Add service</button>
    </div>
</form>

<section class="space-y-4">
    <div>
        <h2 class="text-xl font-bold text-navy-950">Current services</h2>
        <p class="mt-1 text-sm text-slate-500">Edit each service's public page content below.</p>
    </div>
    @if($services->isEmpty())
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">No services yet. Add one using the form above.</div>
    @else
        <div class="grid gap-5 lg:grid-cols-2">
            @foreach($services as $service)
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-soft">
                    <form method="POST" action="{{ route('admin.services.update', $service) }}" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <img class="h-52 w-full rounded-xl object-cover" src="{{ $service->image_url }}" alt="{{ $service->title }} preview">
                        <div>
                            <label for="service-title-{{ $service->id }}" class="mb-1.5 block text-sm font-semibold">Title *</label>
                            <input id="service-title-{{ $service->id }}" class="field" name="title" value="{{ $service->title }}" maxlength="150" required>
                        </div>
                        <div>
                            <label for="service-description-{{ $service->id }}" class="mb-1.5 block text-sm font-semibold">Description *</label>
                            <textarea id="service-description-{{ $service->id }}" class="field" name="description" rows="4" maxlength="2000" required>{{ $service->description }}</textarea>
                        </div>
                        <div>
                            <label for="service-land-details-{{ $service->id }}" class="mb-1.5 block text-sm font-semibold">Land details</label>
                            <textarea id="service-land-details-{{ $service->id }}" class="field" name="land_details" rows="4" maxlength="10000">{{ $service->land_details }}</textarea>
                        </div>
                        <div>
                            @if($service->land_layout_url)
                                <a class="mb-2 inline-block text-sm font-semibold text-emerald-700 underline" href="{{ $service->land_layout_url }}" target="_blank" rel="noopener noreferrer">View current land layout</a>
                            @endif
                            <label for="service-land-layout-{{ $service->id }}" class="mb-1.5 block text-sm font-semibold">Replace land layout</label>
                            <input id="service-land-layout-{{ $service->id }}" class="field" type="file" name="land_layout" accept=".pdf,.jpg,.jpeg,.png">
                            <p class="mt-1 text-xs text-slate-500">Leave empty to keep the current layout. PDF, JPG or PNG; up to 20 MB.</p>
                        </div>
                        <div>
                            <label for="service-location-{{ $service->id }}" class="mb-1.5 block text-sm font-semibold">Location</label>
                            <input id="service-location-{{ $service->id }}" class="field" name="location" value="{{ $service->location }}" maxlength="500">
                        </div>
                        <div>
                            <label for="service-price-details-{{ $service->id }}" class="mb-1.5 block text-sm font-semibold">Price details</label>
                            <textarea id="service-price-details-{{ $service->id }}" class="field" name="price_details" rows="3" maxlength="3000">{{ $service->price_details }}</textarea>
                        </div>
                        <div>
                            <label for="service-image-{{ $service->id }}" class="mb-1.5 block text-sm font-semibold">Replace image</label>
                            <input id="service-image-{{ $service->id }}" class="field" type="file" name="image" accept=".jpg,.jpeg,.png,.webp">
                            <p class="mt-1 text-xs text-slate-500">Leave empty to keep the current image. JPG, PNG or WebP; up to 5 MB.</p>
                        </div>
                        <div>
                            @if($service->brochure_url)
                                <a class="mb-2 inline-block text-sm font-semibold text-emerald-700 underline" href="{{ $service->brochure_url }}" target="_blank" rel="noopener noreferrer">View current brochure</a>
                            @endif
                            <label for="service-brochure-{{ $service->id }}" class="mb-1.5 block text-sm font-semibold">Replace brochure image</label>
                            <input id="service-brochure-{{ $service->id }}" class="field" type="file" name="brochure" accept=".jpg,.jpeg,.png">
                            <p class="mt-1 text-xs text-slate-500">Leave empty to keep the current brochure. JPG or PNG up to 20 MB.</p>
                        </div>
                        <div class="flex justify-end">
                            <button class="btn btn-primary">Save service</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('admin.services.destroy', $service) }}" class="mt-3 flex justify-end" onsubmit="return confirm('Remove this service from the homepage?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-danger">Remove service</button>
                    </form>
                </article>
            @endforeach
        </div>
    @endif
</section>
@endsection
