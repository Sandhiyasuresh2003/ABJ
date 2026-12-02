<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\LaravelLogReader;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SystemLogController extends Controller
{
    public function index(Request $request, LaravelLogReader $logs)
    {
        return $this->show($request, $logs, false);
    }

    public function errors(Request $request, LaravelLogReader $logs)
    {
        return $this->show($request, $logs, true);
    }

    public function entries(Request $request, LaravelLogReader $logs)
    {
        $filters = $this->filters($request, $logs);
        $scope = $request->validate([
            'scope' => ['nullable', Rule::in(['application', 'errors'])],
        ])['scope'] ?? 'application';
        $page = $logs->page($filters, $scope === 'errors');
        $routeName = $scope === 'errors' ? 'admin.system-logs.errors' : 'admin.system-logs.index';

        return response()->json([
            'rows_html' => view('admin.system-logs.partials.rows', [
                'entries' => $page['entries'],
                'selectedFile' => $page['selected_file'],
            ])->render(),
            'pagination_html' => view('admin.system-logs.partials.pagination', [
                'page' => $page,
                'routeName' => $routeName,
                'filters' => $filters,
                'baseUrl' => route($routeName),
            ])->render(),
            'summary' => $page['summary'],
            'total' => $page['total'],
        ]);
    }

    public function entry(Request $request, LaravelLogReader $logs)
    {
        $validated = $request->validate([
            'file' => ['required', 'string', 'max:80', Rule::in(array_column($logs->files(), 'name'))],
            'offset' => ['required', 'integer', 'min:0'],
        ]);

        return response()->json([
            'entry' => $logs->entry($validated['file'], (int) $validated['offset']),
        ]);
    }

    private function show(Request $request, LaravelLogReader $logs, bool $errorsOnly)
    {
        $filters = $this->filters($request, $logs);
        $page = $logs->page($filters, $errorsOnly);
        $routeName = $errorsOnly ? 'admin.system-logs.errors' : 'admin.system-logs.index';

        return view('admin.system-logs.index', [
            'page' => $page,
            'filters' => $filters,
            'routeName' => $routeName,
            'errorsOnly' => $errorsOnly,
            'entriesUrl' => route('admin.system-logs.entries', ['scope' => $errorsOnly ? 'errors' : 'application']),
            'detailUrl' => route('admin.system-logs.entry'),
        ]);
    }

    private function filters(Request $request, LaravelLogReader $logs): array
    {
        return $request->validate([
            'file' => ['nullable', 'string', 'max:80', Rule::in(array_column($logs->files(), 'name'))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'level' => ['nullable', Rule::in(['critical', 'error', 'warning', 'info', 'debug'])],
            'message' => ['nullable', 'string', 'max:160'],
            'source_file' => ['nullable', 'string', 'max:160'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
    }
}
