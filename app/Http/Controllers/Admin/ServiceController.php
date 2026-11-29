<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class ServiceController extends Controller
{
    public function index(): View
    {
        return view('admin.services.index', [
            'services' => Service::query()->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:2000'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:5120'],
            'brochure' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:20480'],
            'land_layout' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:20480'],
            'land_details' => ['nullable', 'string', 'max:10000'],
            'location' => ['nullable', 'string', 'max:500'],
            'price_details' => ['nullable', 'string', 'max:3000'],
        ]);

        $paths = [];
        $directories = ['image' => 'services', 'brochure' => 'service-brochures', 'land_layout' => 'service-layouts'];
        foreach ($directories as $field => $directory) {
            if (! $request->hasFile($field)) {
                continue;
            }
            $path = $request->file($field)->storePublicly($directory, 'public');
            if ($path === false) {
                foreach ($paths as $storedPath) {
                    Storage::disk('public')->delete($storedPath);
                }

                return back()->withInput()->withErrors([$field => 'The file could not be saved. Please try again.']);
            }
            $paths[$field] = $path;
        }

        try {
            Service::query()->create([
                'title' => $validated['title'],
                'description' => $validated['description'],
                'image_path' => $paths['image'],
                'brochure_path' => $paths['brochure'] ?? null,
                'land_layout_path' => $paths['land_layout'] ?? null,
                'land_details' => $validated['land_details'] ?? null,
                'location' => $validated['location'] ?? null,
                'price_details' => $validated['price_details'] ?? null,
                'position' => ((int) Service::query()->max('position')) + 1,
            ]);
        } catch (Throwable $exception) {
            foreach ($paths as $path) {
                Storage::disk('public')->delete($path);
            }
            throw $exception;
        }

        return redirect()->route('admin.services.index')->with('success', 'Service added.');
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:5120'],
            'brochure' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:20480'],
            'land_layout' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:20480'],
            'land_details' => ['nullable', 'string', 'max:10000'],
            'location' => ['nullable', 'string', 'max:500'],
            'price_details' => ['nullable', 'string', 'max:3000'],
        ]);

        $oldPaths = [
            'image' => $service->image_path,
            'brochure' => $service->brochure_path,
            'land_layout' => $service->land_layout_path,
        ];
        $newPaths = [];
        $directories = ['image' => 'services', 'brochure' => 'service-brochures', 'land_layout' => 'service-layouts'];
        foreach ($directories as $field => $directory) {
            if (! $request->hasFile($field)) {
                continue;
            }
            $path = $request->file($field)->storePublicly($directory, 'public');
            if ($path === false) {
                foreach ($newPaths as $storedPath) {
                    Storage::disk('public')->delete($storedPath);
                }

                return back()->withInput()->withErrors([$field => 'The file could not be saved. Please try again.']);
            }
            $newPaths[$field] = $path;
        }

        try {
            $service->update([
                'title' => $validated['title'],
                'description' => $validated['description'],
                'image_path' => $newPaths['image'] ?? $oldPaths['image'],
                'brochure_path' => $newPaths['brochure'] ?? $oldPaths['brochure'],
                'land_layout_path' => $newPaths['land_layout'] ?? $oldPaths['land_layout'],
                'land_details' => $request->exists('land_details') ? ($validated['land_details'] ?? null) : $service->land_details,
                'location' => $request->exists('location') ? ($validated['location'] ?? null) : $service->location,
                'price_details' => $request->exists('price_details') ? ($validated['price_details'] ?? null) : $service->price_details,
            ]);
        } catch (Throwable $exception) {
            foreach ($newPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $exception;
        }

        foreach ($newPaths as $field => $newPath) {
            $oldPath = $oldPaths[$field];
            if ($oldPath && $oldPath !== $newPath && str_starts_with($oldPath, $directories[$field].'/')) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        return redirect()->route('admin.services.index')->with('success', 'Service updated.');
    }

    public function destroy(Service $service): RedirectResponse
    {
        $paths = [$service->image_path, $service->brochure_path, $service->land_layout_path];
        $service->delete();

        foreach ($paths as $path) {
            if ($path && (
                str_starts_with($path, 'services/')
                || str_starts_with($path, 'service-brochures/')
                || str_starts_with($path, 'service-layouts/')
            )) {
                Storage::disk('public')->delete($path);
            }
        }

        return redirect()->route('admin.services.index')->with('success', 'Service removed.');
    }
}
