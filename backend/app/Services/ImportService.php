<?php

namespace App\Services;

use App\Enums\ConsentStatus;
use App\Jobs\ProcessStudentImportJob;
use App\Models\ImportBatch;
use App\Models\Student;
use App\Models\StudentConsent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class ImportService
{
    public const DB_FIELDS = [
        'full_name',
        'mobile_number',
        'alt_mobile_number',
        'email',
        'university',
        'department',
        'batch',
        'student_code',
        'interested_course',
        'district',
        'lead_source',
        'consent_status',
        'consent_source',
        'notes',
    ];

    public function __construct(private readonly ActivityLogService $activityLog) {}

    /**
     * Step 1–5: Store uploaded CSV/XLSX, preview first 20 rows, auto-map headers, and compute validation summary.
     */
    public function preview(UploadedFile $file, ?array $customMapping = null, ?User $actor = null): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['csv', 'xlsx', 'xls', 'txt'], true)) {
            throw ValidationException::withMessages(['file' => ['Only CSV and XLSX spreadsheets are supported.']]);
        }

        $uuid = (string) Str::uuid();
        $storedPath = $file->storeAs('imports', "{$uuid}.{$ext}", 'local');
        $fullPath = Storage::disk('local')->path($storedPath);

        [$headers, $previewRows, $isPhoneOnly] = $this->readPreviewRows($fullPath, $ext, 20);
        if ($headers === []) {
            throw ValidationException::withMessages(['file' => ['The uploaded spreadsheet appears to be empty.']]);
        }

        $mapping = $customMapping && $customMapping !== []
            ? $customMapping
            : $this->autoDetectMapping($headers, $isPhoneOnly);

        $summary = $this->analyzeFile($fullPath, $ext, $headers, $mapping, $isPhoneOnly);

        $batch = ImportBatch::create([
            'batch_uuid' => $uuid,
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'status' => 'previewed',
            'column_mapping' => $mapping,
            'total_rows' => $summary['total_rows'],
            'valid_rows' => $summary['valid_rows'],
            'invalid_rows' => $summary['invalid_rows'],
            'duplicate_rows' => $summary['duplicate_rows'],
            'existing_contacts' => $summary['existing_contacts'],
            'missing_consent_rows' => $summary['missing_consent_rows'],
            'created_by' => $actor?->id,
        ]);

        return [
            'batch' => $batch,
            'headers' => $headers,
            'is_phone_only' => $isPhoneOnly,
            'suggested_mapping' => $mapping,
            'preview_rows' => $previewRows,
            'summary' => $summary,
        ];
    }

    /**
     * Re-validate an existing preview batch when the admin updates column mappings in Step 3.
     */
    public function revalidateMapping(ImportBatch $batch, array $mapping): array
    {
        $fullPath = Storage::disk('local')->path($batch->stored_path);
        $ext = strtolower(pathinfo($batch->stored_path, PATHINFO_EXTENSION));
        [$headers, $previewRows, $isPhoneOnly] = $this->readPreviewRows($fullPath, $ext, 20);

        $summary = $this->analyzeFile($fullPath, $ext, $headers, $mapping, $isPhoneOnly);

        $batch->update([
            'column_mapping' => $mapping,
            'total_rows' => $summary['total_rows'],
            'valid_rows' => $summary['valid_rows'],
            'invalid_rows' => $summary['invalid_rows'],
            'duplicate_rows' => $summary['duplicate_rows'],
            'existing_contacts' => $summary['existing_contacts'],
            'missing_consent_rows' => $summary['missing_consent_rows'],
        ]);

        return [
            'batch' => $batch->fresh(),
            'headers' => $headers,
            'preview_rows' => $previewRows,
            'summary' => $summary,
        ];
    }

    /**
     * Step 6–7: Confirm import and dispatch chunked background job.
     */
    public function confirm(ImportBatch $batch, array $options, ?User $actor = null): ImportBatch
    {
        if (! in_array($batch->status, ['previewed', 'failed'], true)) {
            throw ValidationException::withMessages(['status' => ['This import batch has already been confirmed or processed.']]);
        }

        $strategy = $options['duplicate_strategy'] ?? 'skip';
        if (! in_array($strategy, ['skip', 'update_empty', 'update_non_consent'], true)) {
            throw ValidationException::withMessages(['duplicate_strategy' => ['Unsupported duplicate handling strategy.']]);
        }

        $mapping = ! empty($options['column_mapping']) ? $options['column_mapping'] : ($batch->column_mapping ?? []);
        if (! in_array('mobile_number', array_values($mapping), true)) {
            throw ValidationException::withMessages(['column_mapping' => ['At least one column must be mapped to mobile_number.']]);
        }

        $batch->update([
            'status' => 'queued',
            'duplicate_strategy' => $strategy,
            'column_mapping' => $mapping,
            'mark_consent_verified' => (bool) ($options['mark_consent_verified'] ?? false),
            'consent_source' => $options['consent_source'] ?? null,
            'target_group_id' => $options['target_group_id'] ?? null,
        ]);

        $this->activityLog->log('import.confirmed', "Confirmed student import '{$batch->original_filename}' ({$batch->total_rows} rows).", $actor, $batch);

        ProcessStudentImportJob::dispatch($batch->id);

        return $batch->fresh();
    }

    /**
     * Executed by ProcessStudentImportJob in memory-safe chunks.
     */
    public function processBatch(ImportBatch $batch): void
    {
        $batch->update(['status' => 'processing', 'failure_reason' => null]);

        $fullPath = Storage::disk('local')->path($batch->stored_path);
        $ext = strtolower(pathinfo($batch->stored_path, PATHINFO_EXTENSION));

        if (! file_exists($fullPath)) {
            $batch->update(['status' => 'failed', 'failure_reason' => 'Uploaded import file could not be found.']);

            return;
        }

        $mapping = $batch->column_mapping ?? [];
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $invalid = 0;
        $duplicates = 0;
        $seenInFile = [];
        $errors = [];

        try {
            $this->iterateRowsInChunks($fullPath, $ext, 200, function (array $chunkRows, array $headers, bool $isPhoneOnly) use (
                $batch, $mapping, &$imported, &$updated, &$skipped, &$invalid, &$duplicates, &$seenInFile, &$errors
            ) {
                $existingPhones = [];
                $batchPhones = [];

                foreach ($chunkRows as $rowInfo) {
                    $mapped = $this->mapRow($rowInfo['values'], $headers, $mapping, $isPhoneOnly);
                    $norm = PhoneNormalizer::normalizeAndValidate($mapped['mobile_number'] ?? null);
                    if ($norm) {
                        $batchPhones[] = $norm;
                    }
                }

                if ($batchPhones !== []) {
                    $existingPhones = Student::query()
                        ->whereIn('mobile_number', array_values(array_unique($batchPhones)))
                        ->get()
                        ->keyBy('mobile_number')
                        ->all();
                }

                DB::transaction(function () use (
                    $chunkRows, $headers, $isPhoneOnly, $mapping, $batch, $existingPhones,
                    &$imported, &$updated, &$skipped, &$invalid, &$duplicates, &$seenInFile, &$errors
                ) {
                    foreach ($chunkRows as $rowInfo) {
                        $rowNum = $rowInfo['row_number'];
                        $mapped = $this->mapRow($rowInfo['values'], $headers, $mapping, $isPhoneOnly);
                        $rawPhone = $mapped['mobile_number'] ?? '';
                        $normalized = PhoneNormalizer::normalizeAndValidate($rawPhone);

                        if (! $normalized) {
                            $invalid++;
                            $errors[] = [$rowNum, $rawPhone, $mapped['full_name'] ?? '', 'Invalid Bangladeshi mobile number'];
                            continue;
                        }

                        if (isset($seenInFile[$normalized])) {
                            $duplicates++;
                            $skipped++;
                            $errors[] = [$rowNum, $normalized, $mapped['full_name'] ?? '', 'Duplicate mobile number within uploaded spreadsheet'];
                            continue;
                        }
                        $seenInFile[$normalized] = true;

                        $existing = $existingPhones[$normalized] ?? null;

                        if ($existing instanceof Student) {
                            if ($batch->duplicate_strategy === 'skip') {
                                $skipped++;
                                continue;
                            }

                            // Never silently overwrite existing consent records!
                            $updatableFields = [
                                'full_name', 'alt_mobile_number', 'email', 'university',
                                'department', 'batch', 'student_code', 'interested_course',
                                'district', 'lead_source', 'notes',
                            ];
                            $updatePayload = [];
                            foreach ($updatableFields as $field) {
                                $val = trim((string) ($mapped[$field] ?? ''));
                                if ($val === '') {
                                    continue;
                                }
                                if ($field === 'alt_mobile_number') {
                                    $val = PhoneNormalizer::normalizeAndValidate($val) ?? '';
                                    if ($val === '') {
                                        continue;
                                    }
                                }
                                if ($batch->duplicate_strategy === 'update_empty' && ! empty($existing->{$field})) {
                                    continue;
                                }
                                $updatePayload[$field] = $val;
                            }

                            if ($updatePayload !== []) {
                                $existing->update($updatePayload);
                                $updated++;
                            } else {
                                $skipped++;
                            }

                            if ($batch->target_group_id) {
                                $existing->groups()->syncWithoutDetaching([$batch->target_group_id => ['added_by' => $batch->created_by]]);
                            }
                            continue;
                        }

                        // Determine marketing consent: NEVER assume importing a phone grants consent!
                        $rawConsent = strtolower(trim((string) ($mapped['consent_status'] ?? '')));
                        $consentStatus = match (true) {
                            in_array($rawConsent, ['verified', 'yes', 'opted_in', 'true', '1'], true) => ConsentStatus::VERIFIED,
                            in_array($rawConsent, ['revoked', 'no', 'opted_out', 'false', '0'], true) => ConsentStatus::REVOKED,
                            $batch->mark_consent_verified && ! empty($batch->consent_source) => ConsentStatus::VERIFIED,
                            default => ConsentStatus::PENDING, // Ineligible until verified!
                        };

                        $fullName = trim((string) ($mapped['full_name'] ?? ''));
                        if ($fullName === '') {
                            $fullName = 'Student '.substr($normalized, -4);
                        }

                        $alt = ! empty($mapped['alt_mobile_number'])
                            ? PhoneNormalizer::normalizeAndValidate($mapped['alt_mobile_number'])
                            : null;

                        $student = Student::create([
                            'full_name' => $fullName,
                            'mobile_number' => $normalized,
                            'alt_mobile_number' => $alt,
                            'email' => ! empty($mapped['email']) && filter_var($mapped['email'], FILTER_VALIDATE_EMAIL)
                                ? strtolower(trim($mapped['email']))
                                : null,
                            'university' => ($mapped['university'] ?? '') ?: null,
                            'department' => ($mapped['department'] ?? '') ?: null,
                            'batch' => ($mapped['batch'] ?? '') ?: null,
                            'student_code' => ($mapped['student_code'] ?? '') ?: null,
                            'interested_course' => ($mapped['interested_course'] ?? '') ?: null,
                            'district' => ($mapped['district'] ?? '') ?: null,
                            'lead_source' => ($mapped['lead_source'] ?? '') ?: 'Spreadsheet Import',
                            'consent_status' => $consentStatus,
                            'consent_source' => $consentStatus === ConsentStatus::VERIFIED
                                ? (($mapped['consent_source'] ?? '') ?: $batch->consent_source ?: 'Verified Import')
                                : null,
                            'consented_at' => $consentStatus === ConsentStatus::VERIFIED ? now() : null,
                            'notes' => ($mapped['notes'] ?? '') ?: null,
                            'created_by' => $batch->created_by,
                        ]);

                        StudentConsent::create([
                            'student_id' => $student->id,
                            'status' => $consentStatus,
                            'source' => $student->consent_source ?? "Import Batch #{$batch->id}",
                            'notes' => $consentStatus === ConsentStatus::PENDING
                                ? 'Imported without verified marketing consent; marked ineligible until verified.'
                                : 'Consent recorded during spreadsheet import.',
                            'recorded_by' => $batch->created_by,
                            'recorded_at' => now(),
                        ]);

                        if ($batch->target_group_id) {
                            $student->groups()->syncWithoutDetaching([$batch->target_group_id => ['added_by' => $batch->created_by]]);
                        }

                        $imported++;
                    }
                });
            });

            $errorPath = null;
            if ($errors !== []) {
                $errorPath = "imports/errors-{$batch->batch_uuid}.csv";
                $handle = fopen('php://temp', 'r+');
                fputcsv($handle, ['Row Number', 'Mobile Number', 'Full Name', 'Error Reason']);
                foreach ($errors as $errRow) {
                    fputcsv($handle, array_map(fn ($v) => PhoneNormalizer::sanitizeSpreadsheetCell((string) $v), $errRow));
                }
                rewind($handle);
                Storage::disk('local')->put($errorPath, stream_get_contents($handle));
                fclose($handle);
            }

            $batch->update([
                'status' => 'completed',
                'imported_count' => $imported,
                'updated_count' => $updated,
                'skipped_count' => $skipped,
                'invalid_rows' => $invalid,
                'duplicate_rows' => $duplicates,
                'error_report_path' => $errorPath,
                'completed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $batch->update([
                'status' => 'failed',
                'failure_reason' => $e->getMessage(),
            ]);
        }
    }

    public function generateSampleTemplateCsv(): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, [
            'full_name', 'mobile_number', 'alt_mobile_number', 'email',
            'university', 'department', 'batch', 'student_code',
            'interested_course', 'district', 'lead_source', 'consent_status', 'consent_source', 'notes',
        ]);
        fputcsv($handle, [
            'Sample Student One', '01712345678', '', 'student1@example.test',
            'UIU', 'CSE', '231', '011231001',
            'DSA Bootcamp', 'Dhaka', 'Webinar Form', 'verified', 'Registration Form Opt-in', 'Sample verified row',
        ]);
        fputcsv($handle, [
            'Sample Student Two', '+8801812345679', '', 'student2@example.test',
            'DIU', 'SWE', '42', '',
            'Full-Stack Web', 'Chattogram', 'Campus List', 'pending', '', 'Missing consent -> ineligible until verified',
        ]);
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function analyzeFile(string $fullPath, string $ext, array $headers, array $mapping, bool $isPhoneOnly): array
    {
        $total = 0;
        $valid = 0;
        $invalid = 0;
        $duplicates = 0;
        $existingCount = 0;
        $missingConsent = 0;
        $seen = [];
        $sampleErrors = [];

        $this->iterateRowsInChunks($fullPath, $ext, 250, function (array $chunkRows, array $hdrs, bool $phoneOnly) use (
            $mapping, &$total, &$valid, &$invalid, &$duplicates, &$existingCount, &$missingConsent, &$seen, &$sampleErrors
        ) {
            $chunkNormalized = [];
            $parsedChunk = [];

            foreach ($chunkRows as $rowInfo) {
                $total++;
                $mapped = $this->mapRow($rowInfo['values'], $hdrs, $mapping, $phoneOnly);
                $norm = PhoneNormalizer::normalizeAndValidate($mapped['mobile_number'] ?? null);
                $parsedChunk[] = ['row' => $rowInfo['row_number'], 'mapped' => $mapped, 'norm' => $norm];
                if ($norm) {
                    $chunkNormalized[] = $norm;
                }
            }

            $existingMap = $chunkNormalized !== []
                ? Student::query()->whereIn('mobile_number', array_values(array_unique($chunkNormalized)))->pluck('mobile_number')->flip()->all()
                : [];

            foreach ($parsedChunk as $item) {
                if (! $item['norm']) {
                    $invalid++;
                    if (count($sampleErrors) < 15) {
                        $sampleErrors[] = ['row' => $item['row'], 'value' => $item['mapped']['mobile_number'] ?? '', 'reason' => 'Invalid Bangladeshi mobile number'];
                    }
                    continue;
                }

                if (isset($seen[$item['norm']])) {
                    $duplicates++;
                    continue;
                }
                $seen[$item['norm']] = true;

                if (isset($existingMap[$item['norm']])) {
                    $existingCount++;
                }

                $consent = strtolower(trim((string) ($item['mapped']['consent_status'] ?? '')));
                if (! in_array($consent, ['verified', 'yes', 'opted_in', 'true', '1'], true)) {
                    $missingConsent++;
                }

                $valid++;
            }
        });

        return [
            'total_rows' => $total,
            'valid_rows' => $valid,
            'invalid_rows' => $invalid,
            'duplicate_rows' => $duplicates,
            'existing_contacts' => $existingCount,
            'missing_consent_rows' => $missingConsent,
            'sample_errors' => $sampleErrors,
        ];
    }

    private function readPreviewRows(string $fullPath, string $ext, int $limit = 20): array
    {
        $rows = [];
        if (in_array($ext, ['csv', 'txt'], true)) {
            $handle = fopen($fullPath, 'r');
            if ($handle) {
                while (($line = fgetcsv($handle)) !== false && count($rows) <= $limit) {
                    if ($this->isRowEmpty($line)) {
                        continue;
                    }
                    $rows[] = array_map(fn ($v) => trim((string) $v), $line);
                }
                fclose($handle);
            }
        } else {
            $reader = IOFactory::createReaderForFile($fullPath);
            $reader->setReadDataOnly(true);
            $reader->setReadFilter(new class($limit + 5) implements IReadFilter
            {
                public function __construct(private readonly int $maxRow) {}

                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row <= $this->maxRow;
                }
            });
            $spreadsheet = $reader->load($fullPath);
            $sheet = $spreadsheet->getActiveSheet();
            foreach ($sheet->toArray(null, true, false, false) as $line) {
                if ($this->isRowEmpty($line)) {
                    continue;
                }
                $rows[] = array_map(fn ($v) => trim((string) ($v ?? '')), $line);
                if (count($rows) > $limit) {
                    break;
                }
            }
            $spreadsheet->disconnectWorksheets();
        }

        if ($rows === []) {
            return [[], [], false];
        }

        // Detect phone-only headerless list (single column whose first cell is a valid BD phone)
        $firstRow = $rows[0];
        $isPhoneOnly = count($firstRow) === 1 && PhoneNormalizer::normalizeAndValidate($firstRow[0]) !== null;

        if ($isPhoneOnly) {
            $headers = ['mobile_number'];
            $preview = array_map(fn ($r) => ['mobile_number' => $r[0] ?? ''], array_slice($rows, 0, $limit));

            return [$headers, $preview, true];
        }

        $headers = array_map(fn ($h, $i) => $h !== '' ? $h : 'column_'.($i + 1), $firstRow, array_keys($firstRow));
        $preview = [];
        foreach (array_slice($rows, 1, $limit) as $row) {
            $assoc = [];
            foreach ($headers as $idx => $hdr) {
                $assoc[$hdr] = $row[$idx] ?? '';
            }
            $preview[] = $assoc;
        }

        return [$headers, $preview, false];
    }

    private function iterateRowsInChunks(string $fullPath, string $ext, int $chunkSize, callable $callback): void
    {
        if (in_array($ext, ['csv', 'txt'], true)) {
            $handle = fopen($fullPath, 'r');
            if (! $handle) {
                return;
            }

            $headers = null;
            $isPhoneOnly = false;
            $chunk = [];
            $rowNum = 0;

            while (($line = fgetcsv($handle)) !== false) {
                $rowNum++;
                if ($this->isRowEmpty($line)) {
                    continue;
                }
                $trimmed = array_map(fn ($v) => trim((string) $v), $line);

                if ($headers === null) {
                    if (count($trimmed) === 1 && PhoneNormalizer::normalizeAndValidate($trimmed[0]) !== null) {
                        $isPhoneOnly = true;
                        $headers = ['mobile_number'];
                        $chunk[] = ['row_number' => $rowNum, 'values' => $trimmed];
                    } else {
                        $headers = array_map(fn ($h, $i) => $h !== '' ? $h : 'column_'.($i + 1), $trimmed, array_keys($trimmed));
                    }
                    continue;
                }

                $chunk[] = ['row_number' => $rowNum, 'values' => $trimmed];
                if (count($chunk) >= $chunkSize) {
                    $callback($chunk, $headers, $isPhoneOnly);
                    $chunk = [];
                }
            }

            if ($chunk !== [] && $headers !== null) {
                $callback($chunk, $headers, $isPhoneOnly);
            }
            fclose($handle);

            return;
        }

        // Chunked XLSX reading using PhpSpreadsheet ReadFilter (prevents loading large files fully)
        $reader = IOFactory::createReaderForFile($fullPath);
        $reader->setReadDataOnly(true);
        $info = $reader->listWorksheetInfo($fullPath);
        $totalRows = (int) ($info[0]['totalRows'] ?? 0);
        if ($totalRows === 0) {
            return;
        }

        [$headers, , $isPhoneOnly] = $this->readPreviewRows($fullPath, $ext, 2);
        $startRow = $isPhoneOnly ? 1 : 2;

        for ($r = $startRow; $r <= $totalRows; $r += $chunkSize) {
            $endRow = min($r + $chunkSize - 1, $totalRows);
            $chunkReader = IOFactory::createReaderForFile($fullPath);
            $chunkReader->setReadDataOnly(true);
            $chunkReader->setReadFilter(new class($r, $endRow) implements IReadFilter
            {
                public function __construct(private readonly int $start, private readonly int $end) {}

                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row >= $this->start && $row <= $this->end;
                }
            });

            $spreadsheet = $chunkReader->load($fullPath);
            $sheet = $spreadsheet->getActiveSheet();
            $chunk = [];
            for ($rowIdx = $r; $rowIdx <= $endRow; $rowIdx++) {
                $rowArr = $sheet->rangeToArray("A{$rowIdx}:".$sheet->getHighestColumn().$rowIdx, null, true, false, false)[0] ?? [];
                if ($this->isRowEmpty($rowArr)) {
                    continue;
                }
                $chunk[] = [
                    'row_number' => $rowIdx,
                    'values' => array_map(fn ($v) => trim((string) ($v ?? '')), $rowArr),
                ];
            }
            $spreadsheet->disconnectWorksheets();

            if ($chunk !== []) {
                $callback($chunk, $headers, $isPhoneOnly);
            }
        }
    }

    private function autoDetectMapping(array $headers, bool $isPhoneOnly): array
    {
        if ($isPhoneOnly) {
            return ['mobile_number' => 'mobile_number'];
        }

        $aliases = [
            'full_name' => ['name', 'full_name', 'fullname', 'student_name', 'student name'],
            'mobile_number' => ['mobile', 'phone', 'mobile_number', 'phone_number', 'contact', 'cell', 'number', 'phone number', 'mobile number'],
            'alt_mobile_number' => ['alt_mobile', 'alt_phone', 'alt_mobile_number', 'secondary_phone'],
            'email' => ['email', 'email_address', 'e-mail'],
            'university' => ['university', 'institution', 'college', 'campus', 'varsity'],
            'department' => ['department', 'dept', 'major', 'faculty'],
            'batch' => ['batch', 'semester', 'intake', 'cohort'],
            'student_code' => ['student_id', 'student_code', 'roll', 'id_number'],
            'interested_course' => ['course', 'interested_course', 'program', 'track'],
            'district' => ['district', 'city', 'location'],
            'lead_source' => ['source', 'lead_source', 'channel'],
            'consent_status' => ['consent', 'consent_status', 'marketing_consent', 'opt_in'],
            'consent_source' => ['consent_source', 'opt_in_source'],
            'notes' => ['notes', 'remarks', 'comment'],
        ];

        $mapping = [];
        foreach ($headers as $header) {
            $norm = strtolower(trim(str_replace(['-', ' '], '_', $header)));
            foreach ($aliases as $dbField => $names) {
                $normalizedNames = array_map(fn ($n) => str_replace(['-', ' '], '_', $n), $names);
                if (in_array($norm, $normalizedNames, true)) {
                    $mapping[$header] = $dbField;
                    break;
                }
            }
        }

        return $mapping;
    }

    private function mapRow(array $values, array $headers, array $mapping, bool $isPhoneOnly): array
    {
        if ($isPhoneOnly) {
            return ['mobile_number' => $values[0] ?? ''];
        }

        $result = [];
        foreach ($headers as $idx => $header) {
            $targetField = $mapping[$header] ?? null;
            if ($targetField && in_array($targetField, self::DB_FIELDS, true)) {
                $result[$targetField] = $values[$idx] ?? '';
            }
        }

        return $result;
    }

    private function isRowEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) ($cell ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }
}
