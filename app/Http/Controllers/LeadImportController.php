<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Lead;
use App\Models\LeadImport;
use App\Services\Leads\LeadActions;
use App\Services\Leads\LeadImporter;
use App\Services\Leads\LeadWorkbook;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpKernel\Exception\HttpException;

class LeadImportController extends Controller
{
    public function index()
    {
        Gate::authorize('history', Lead::class);
        LeadActions::audit(request()->user(), 'import_history_viewed');

        return view('leads.imports.index', ['imports' => LeadImport::with('uploader')->latest()->paginate(20)]);
    }

    public function create()
    {
        Gate::authorize('import', Lead::class);

        return view('leads.imports.create');
    }

    public function template(Request $request)
    {
        Gate::authorize('import', Lead::class);
        $type = $request->validate(['import_type' => ['nullable', Rule::in(['new', 'old'])]])['import_type'] ?? 'new';
        $headers = $type === 'old' ? LeadWorkbook::OLD_LEAD_HEADERS : LeadWorkbook::HEADERS;
        $filename = $type === 'old' ? 'abj-old-leads-template.xlsx' : 'abj-leads-template.xlsx';

        $path = tempnam(sys_get_temp_dir(), 'abj-lead-template-');
        if ($path === false) {
            throw new \RuntimeException('Unable to create a temporary lead template file.');
        }

        $book = null;
        try {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet()->setTitle('Leads');
            $sheet->fromArray($headers, null, 'A1');
            $sheet->getStyle('A1:D1')->getFont()->setBold(true);
            $sheet->getStyle('A1:D1')->getFill()->setFillType('solid')->getStartColor()->setARGB('FFDCFCE7');
            $widths = $type === 'old'
                ? ['A' => 16, 'B' => 24, 'C' => 20, 'D' => 45]
                : ['A' => 24, 'B' => 16, 'C' => 45, 'D' => 22];
            foreach ($widths as $column => $width) {
                $sheet->getColumnDimension($column)->setWidth($width);
            }
            if ($type === 'old') {
                $sheet->getStyle('A2:A5001')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
                $sheet->getStyle('B2:B5001')->getNumberFormat()->setFormatCode('@');
                $sheet->getStyle('C2:C5001')->getNumberFormat()->setFormatCode('@');
            } else {
                $sheet->getStyle('A2:A5001')->getNumberFormat()->setFormatCode('@');
                $sheet->getStyle('B2:B5001')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
                $sheet->getStyle('D2:D5001')->getNumberFormat()->setFormatCode('@');
            }
            $sheet->freezePane('A2');
            (new Xlsx($book))->setPreCalculateFormulas(false)->save($path);

            return response()->download($path, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            report($exception);
            if (is_file($path) && ! unlink($path)) {
                report(new \RuntimeException('Unable to remove a failed lead template file.'));
            }
            abort(500, 'The lead template could not be generated. Please try again.');
        } finally {
            $book?->disconnectWorksheets();
        }
    }

    private function reportDownload(array $rows, string $sheetTitle, string $filename, string $detailHeader, callable $detail)
    {
        $sourceColumns = collect($rows)
            ->flatMap(fn ($row) => array_keys($row['source'] ?? $row['data']['source_data'] ?? []))
            ->unique()
            ->values()
            ->all();

        return response()->streamDownload(function () use ($rows, $sourceColumns, $sheetTitle, $detailHeader, $detail) {
            $book = new Spreadsheet;
            try {
                $sheet = $book->getActiveSheet()->setTitle($sheetTitle);
                $headers = array_merge(['Source Row'], $sourceColumns, [$detailHeader]);
                foreach ($headers as $column => $header) {
                    $sheet->setCellValueExplicit([$column + 1, 1], (string) $header, DataType::TYPE_STRING);
                    $sheet->getColumnDimensionByColumn($column + 1)->setWidth(24);
                }
                $sheet->getStyle('1:1')->getFont()->setBold(true);
                foreach ($rows as $index => $row) {
                    $source = $row['source'] ?? $row['data']['source_data'] ?? [];
                    $values = array_merge(
                        [$row['row']],
                        array_map(fn ($column) => $source[$column] ?? '', $sourceColumns),
                        [(string) $detail($row)],
                    );
                    foreach ($values as $column => $value) {
                        $sheet->setCellValueExplicit([$column + 1, $index + 2], (string) $value, DataType::TYPE_STRING);
                    }
                }
                $sheet->freezePane('A2');
                (new Xlsx($book))->setPreCalculateFormulas(false)->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }

    public function errors(LeadImport $import)
    {
        Gate::authorize('history', Lead::class);
        abort_unless($import->status === 'completed' && $import->expires_at->isFuture(), 404);
        $rows = collect($import->payload ?? [])->where('state', 'invalid')->values()->all();
        abort_unless($rows, 404);

        return $this->reportDownload($rows, 'Error Records', 'lead-import-errors-'.$import->id.'.xlsx', 'Import Errors', fn ($row) => implode('; ', $row['errors'] ?? []));
    }

    public function duplicates(Request $request, LeadImport $import)
    {
        if ($import->status === 'completed') {
            Gate::authorize('history', Lead::class);
            abort_unless($import->expires_at->isFuture(), 404);
        } else {
            $this->authorizeImport($request, $import);
            abort_unless(in_array($import->status, ['preview', 'failed'], true), 404);
        }
        $rows = collect($import->payload ?? [])->where('state', 'duplicate')->values()->all();
        abort_unless($rows, 404);

        return $this->reportDownload($rows, 'Duplicates', 'lead-import-duplicates-'.$import->id.'.xlsx', 'Duplicate Reason', fn ($row) => implode('; ', array_filter(array_merge([$row['duplicate'] ?? 'Duplicate mobile'], $row['errors'] ?? []))));
    }

    public function store(Request $request, LeadWorkbook $workbook)
    {
        Gate::authorize('import', Lead::class);
        $request->validate([
            'file' => ['required', 'file', 'max:'.config('leads.max_upload_kb')],
            'import_type' => ['required', Rule::in(['new', 'old'])],
        ]);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $allowed = $extension === 'xlsx'
            ? ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/octet-stream']
            : ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'];
        if (! in_array($extension, ['xlsx', 'csv'], true) || ! in_array($file->getMimeType(), $allowed, true)) {
            throw ValidationException::withMessages(['file' => 'Upload a valid .xlsx or UTF-8 .csv file. Legacy .xls files are not supported.']);
        }
        $workbook->inspect($file->getPathname(), $extension);
        $path = $file->storeAs('lead-imports', bin2hex(random_bytes(24)).'.'.$extension, 'local');
        abort_unless($path, 500, 'The upload could not be saved. Try again.');
        try {
            $import = DB::transaction(function () use ($request, $file, $path) {
                $import = LeadImport::create(['uploaded_by' => $request->user()->id, 'import_type' => $request->input('import_type'), 'original_filename' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255), 'path' => $path, 'expires_at' => now()->addHours(config('leads.preview_hours'))]);
                LeadActions::audit($request->user(), 'import_uploaded', null, ['import_id' => $import->id]);

                return $import;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return redirect()->route('leads.imports.show', $import);
    }

    private function authorizeImport(Request $request, LeadImport $import): void
    {
        Gate::authorize('import', Lead::class);
        abort_unless($import->uploaded_by === $request->user()->id, 403);
        abort_unless($import->expires_at->isFuture(), 422, 'The upload has expired. Upload a new copy.');
    }

    public function show(Request $request, LeadImport $import, LeadWorkbook $workbook)
    {
        if ($import->status === 'completed' || $import->status === 'expired') {
            Gate::authorize('history', Lead::class);

            return view('leads.imports.result', ['import' => $import->load('uploader')]);
        }
        $this->authorizeImport($request, $import);
        if (in_array($import->status, ['preview', 'failed'], true) && $import->payload) {
            $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:1000000']]);
            $rows = $import->payload;
            $page = (int) $request->input('page', 1);
            $preview = new LengthAwarePaginator(array_slice($rows, ($page - 1) * 50, 50), count($rows), 50, $page, ['path' => $request->url()]);
            $employeeIds = collect($preview->items())
                ->map(fn (array $row) => $row['data']['assigned_to'] ?? $row['data']['employee_id'] ?? null)
                ->filter()
                ->unique();
            $employeeLabels = Employee::whereIn('id', $employeeIds)
                ->get()->mapWithKeys(fn ($employee) => [$employee->id => $employee->employee_code.' — '.$employee->name]);

            return view('leads.imports.preview', compact('import', 'preview', 'employeeLabels'));
        }
        $request->validate(['sheet' => ['nullable', 'integer', 'min:0', 'max:19']]);
        abort_unless($import->path && Storage::disk('local')->exists($import->path), 422, 'The source upload is unavailable. Upload a new copy.');
        $path = Storage::disk('local')->path($import->path);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $sheets = $workbook->inspect($path, $extension);
        $sheet = (int) $request->input('sheet', 0);
        $rows = $workbook->rows($path, $extension, $sheet);
        $headers = $rows[0] ?? [];

        return view('leads.imports.map', ['import' => $import, 'sheets' => $sheets, 'sheet' => $sheet, 'headers' => $headers, 'suggestions' => $workbook->suggestions($headers)]);
    }

    public function preview(Request $request, LeadImport $import, LeadWorkbook $workbook, LeadImporter $importer)
    {
        $this->authorizeImport($request, $import);
        $request->validate(['sheet' => ['required', 'integer', 'between:0,19']]);

        DB::transaction(function () use ($request, $import, $workbook, $importer) {
            $locked = LeadImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'uploaded' && $locked->path && Storage::disk('local')->exists($locked->path), 422, 'Upload a new file to prepare another preview.');
            $path = Storage::disk('local')->path($locked->path);
            $rows = $workbook->rows($path, pathinfo($path, PATHINFO_EXTENSION), (int) $request->input('sheet'));
            $columns = array_keys(array_filter($rows[0] ?? [], fn ($header) => trim($header) !== ''));
            $mapping = $request->input('mapping', []);
            if ($locked->import_type === 'old') {
                foreach (['mobile_number', 'lead_date', 'employee_id', 'followups'] as $field) {
                    $request->validate(['mapping.'.$field => ['required', 'integer', Rule::in($columns)]]);
                }
            } else {
                foreach (['mobile_number', 'lead_date', 'requirement', 'project_category'] as $field) {
                    if (in_array($field, ['mobile_number', 'lead_date', 'project_category'], true)) {
                        $request->validate(['mapping.'.$field => ['required', 'integer', Rule::in($columns)]]);
                    } else {
                        $request->validate(['mapping.'.$field => ['nullable', 'integer', Rule::in($columns)]]);
                    }
                }
            }
            $payload = $importer->preview($request->user(), $rows, $mapping, [], $locked->import_type);
            $locked->update(['status' => 'preview', 'total_rows' => count($payload), 'duplicate_rows' => count(array_filter($payload, fn ($row) => $row['state'] === 'duplicate')), 'failed_rows' => count(array_filter($payload, fn ($row) => $row['state'] === 'invalid')), 'payload' => $payload]);
            LeadActions::audit($request->user(), 'import_previewed', null, ['import_id' => $locked->id]);
        });

        return redirect()->route('leads.imports.show', $import);
    }

    public function confirm(Request $request, LeadImport $import, LeadImporter $importer)
    {
        $this->authorizeImport($request, $import);
        $request->validate(['confirm' => ['accepted']]);
        try {
            $result = $importer->confirm($request->user(), $import);
        } catch (ValidationException|HttpException $exception) {
            throw $exception;
        } catch (\Throwable) {
            LeadImport::whereKey($import->id)->whereIn('status', ['preview', 'failed'])->update(['status' => 'failed']);

            return back()->withErrors(['file' => 'The import could not be completed. No leads from this attempt were saved. Retry this confirmation or upload a corrected file.']);
        }
        if ($result->path) {
            if (Storage::disk('local')->delete($result->path)) {
                $result->update(['path' => null]);
            }
        }

        return redirect()->route('leads.imports.show', $result)->with('success', 'Import completed.');
    }
}
