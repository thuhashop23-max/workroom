<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use App\Services\ImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function __construct(private readonly ImportService $importService) {}

    public function index(): JsonResponse
    {
        $batches = ImportBatch::query()
            ->with(['creator:id,name', 'targetGroup:id,name'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $batches->items(),
            'meta' => [
                'current_page' => $batches->currentPage(),
                'last_page' => $batches->lastPage(),
                'total' => $batches->total(),
            ],
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:csv,txt,xlsx,xls'],
        ]);

        $result = $this->importService->preview($request->file('file'), null, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Spreadsheet uploaded and analyzed.',
            'data' => $result,
        ], 201);
    }

    public function revalidate(Request $request, ImportBatch $import): JsonResponse
    {
        $validated = $request->validate([
            'column_mapping' => ['required', 'array'],
        ]);

        $result = $this->importService->revalidateMapping($import, $validated['column_mapping']);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'import_batch_id' => ['required', 'integer', 'exists:import_batches,id'],
            'duplicate_strategy' => ['required', 'in:skip,update_empty,update_non_consent'],
            'column_mapping' => ['nullable', 'array'],
            'mark_consent_verified' => ['sometimes', 'boolean'],
            'consent_source' => ['nullable', 'string', 'max:120'],
            'target_group_id' => ['nullable', 'integer', 'exists:student_groups,id'],
        ]);

        $batch = ImportBatch::query()->findOrFail($validated['import_batch_id']);
        $confirmed = $this->importService->confirm($batch, $validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Import confirmed and queued for processing.',
            'data' => $confirmed,
        ]);
    }

    public function show(ImportBatch $import): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $import->load(['creator:id,name', 'targetGroup:id,name']),
        ]);
    }

    public function downloadErrors(ImportBatch $import): StreamedResponse|JsonResponse
    {
        if (! $import->error_report_path || ! Storage::disk('local')->exists($import->error_report_path)) {
            return response()->json([
                'success' => false,
                'message' => 'No error report is available for this import batch.',
            ], 404);
        }

        return Storage::disk('local')->download(
            $import->error_report_path,
            "import-errors-{$import->id}.csv",
            ['Content-Type' => 'text/csv']
        );
    }

    public function sampleTemplate(): Response
    {
        $csv = $this->importService->generateSampleTemplateCsv();

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="nexcall-student-import-template.csv"',
        ]);
    }
}
