<?php

namespace App\Imports;

use App\Models\AcademicSession;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

class StudentsImport
{
    /** @var array<int, string> */
    public array $failures = [];

    public int $imported = 0;

    public int|string $institutionId;

    public function __construct(int|string $institutionId)
    {
        $this->institutionId = $institutionId;
    }

    /**
     * Import students from an uploaded file path (CSV or Excel).
     */
    public function import(string $filePath): void
    {
        @set_time_limit(300);
        Student::$suppressEnrollmentNotification = true;

        try {
            try {
                $spreadsheet = IOFactory::load($filePath);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, true, true, false);
            } catch (\Throwable $e) {
                Log::error("Student File Import Load Error: {$e->getMessage()}", ['exception' => $e]);
                $this->failures[] = 'Could not open or parse file. Please upload a valid CSV or Excel file.';

                return;
            }

            if (empty($rows) || count($rows) < 1) {
                $this->failures[] = 'The uploaded file is empty.';

                return;
            }

            $targetInstitution = Institution::find($this->institutionId);
            if (! $targetInstitution) {
                $this->failures[] = "Target institution (ID: {$this->institutionId}) was not found.";

                return;
            }

            $institutionLabel = trim($targetInstitution->name) ?: "Institution #{$targetInstitution->id}";

            /** @var array<int, AcademicSession> $sessionsByStartYear */
            $sessionsByStartYear = [];
            foreach (AcademicSession::query()->orderByDesc('id')->get() as $academicSession) {
                $startYear = Student::sessionStartYear($academicSession);
                if ($startYear > 0 && ! isset($sessionsByStartYear[$startYear])) {
                    $sessionsByStartYear[$startYear] = $academicSession;
                }
            }

            $headerRow = array_shift($rows);
            $headings = array_map(fn ($h) => strtolower(trim((string) $h)), $headerRow);
            $rowNumber = 1;

            foreach ($rows as $rawValues) {
                $rowNumber++;

                // Skip empty rows
                if (empty(array_filter($rawValues, fn ($v) => $v !== null && trim((string) $v) !== ''))) {
                    continue;
                }

                if (count($rawValues) < count($headings)) {
                    $rawValues = array_pad($rawValues, count($headings), null);
                }

                $row = [];
                foreach ($headings as $index => $heading) {
                    $row[$heading] = $rawValues[$index] !== null ? trim((string) $rawValues[$index]) : '';
                }

                // Required fields
                $missing = [];
                foreach (['first_name', 'last_name', 'gender', 'program_acronym', 'admission_year', 'entry_level', 'email'] as $field) {
                    if (empty($row[$field])) {
                        $missing[] = $field;
                    }
                }

                if (! empty($missing)) {
                    $this->failures[] = "Row {$rowNumber}: Missing required fields: ".implode(', ', $missing);

                    continue;
                }

                // Lookup program strictly within the target institution
                $programAcronym = strtoupper(trim($row['program_acronym']));
                $program = Program::where('institution_id', $this->institutionId)
                    ->where('acronym', $programAcronym)
                    ->first();

                if (! $program) {
                    $existsElsewhere = Program::where('acronym', $programAcronym)->exists();
                    $this->failures[] = $existsElsewhere
                        ? "Row {$rowNumber}: Program with acronym '{$programAcronym}' does not exist in {$institutionLabel} (it belongs to another institution)."
                        : "Row {$rowNumber}: Program with acronym '{$programAcronym}' does not exist in {$institutionLabel}.";

                    continue;
                }

                // Check if email is already taken by a non-student user to prevent collisions
                $existingUser = User::where('email', trim($row['email']))->first();
                if ($existingUser && ! $existingUser->hasRole('Student')) {
                    $this->failures[] = "Row {$rowNumber}: Email '{$row['email']}' is already in use by a staff or admin account.";

                    continue;
                }

                $admissionYear = (int) $row['admission_year'];
                $matricNumber = ! empty($row['matric_number']) ? trim($row['matric_number']) : null;
                $rowBatch = ! empty($row['batch']) ? trim($row['batch']) : null;
                $session = $sessionsByStartYear[$admissionYear] ?? null;

                $batchResolution = $this->resolveBatchForRow($rowNumber, $matricNumber, $rowBatch, $session);
                if ($batchResolution['error'] !== null) {
                    $this->failures[] = $batchResolution['error'];

                    continue;
                }

                try {
                    DB::transaction(function () use ($row, $program, $admissionYear, $matricNumber, $batchResolution) {
                        Student::create([
                            'institution_id' => $this->institutionId,
                            'program_id' => $program->id,
                            'matric_number' => $matricNumber,
                            'first_name' => strtoupper(str_replace("'", '', trim($row['first_name']))),
                            'last_name' => strtoupper(str_replace("'", '', trim($row['last_name']))),
                            'gender' => strtolower(trim($row['gender'])),
                            'date_of_birth' => ! empty($row['date_of_birth']) ? trim($row['date_of_birth']) : null,
                            'email' => trim($row['email']),
                            'phone' => ! empty($row['phone']) ? trim($row['phone']) : null,
                            'admission_year' => $admissionYear,
                            'batch' => $batchResolution['batch'],
                            'entry_level' => (int) $row['entry_level'],
                            'status' => ! empty($row['status']) ? strtolower(trim($row['status'])) : 'active',
                        ]);
                    });

                    $this->imported++;
                } catch (\Throwable $e) {
                    $this->failures[] = "Row {$rowNumber}: {$e->getMessage()}";
                }
            }
        } finally {
            Student::$suppressEnrollmentNotification = false;
        }
    }

    /**
     * Resolve and validate the student batch against the matching academic session and matriculation number.
     *
     * @return array{batch: ?string, error: ?string}
     */
    private function resolveBatchForRow(
        int $rowNumber,
        ?string $matricNumber,
        ?string $rowBatch,
        ?AcademicSession $session,
    ): array {
        $normalizedMatric = $matricNumber !== null && trim($matricNumber) !== ''
            ? strtoupper(trim($matricNumber))
            : null;
        $normalizedBatch = $rowBatch !== null && trim($rowBatch) !== ''
            ? strtoupper(trim($rowBatch))
            : null;

        $matricSuffix = Student::extractBatchSuffixFromMatricNumber($normalizedMatric);

        if ($matricSuffix === 'A') {
            return [
                'batch' => null,
                'error' => "Row {$rowNumber}: Matric number '{$normalizedMatric}' cannot end with '/A'. Batch A matric numbers do not use a batch suffix.",
            ];
        }

        if ($session !== null && $session->has_batches) {
            $allowedBatches = array_map(
                static fn (string $batch): string => strtoupper(trim($batch)),
                $session->getBatchesList()
            );
            $allowedList = implode(', ', $allowedBatches);

            if ($normalizedMatric === null && $normalizedBatch === null) {
                return [
                    'batch' => null,
                    'error' => "Row {$rowNumber}: Session {$session->name} uses multiple batches ({$allowedList}). Provide a matric_number or a batch column value.",
                ];
            }

            if ($normalizedMatric !== null) {
                $inferredBatch = $matricSuffix ?? 'A';

                if (! in_array($inferredBatch, $allowedBatches, true)) {
                    return [
                        'batch' => null,
                        'error' => "Row {$rowNumber}: Batch '{$inferredBatch}' from matric number '{$normalizedMatric}' is not valid for session {$session->name} (allowed batches: {$allowedList}).",
                    ];
                }

                if ($normalizedBatch !== null) {
                    if (! in_array($normalizedBatch, $allowedBatches, true)) {
                        return [
                            'batch' => null,
                            'error' => "Row {$rowNumber}: Batch '{$normalizedBatch}' is not valid for session {$session->name} (allowed batches: {$allowedList}).",
                        ];
                    }

                    if ($normalizedBatch !== $inferredBatch) {
                        $expectedHint = $normalizedBatch === 'A'
                            ? 'no batch suffix'
                            : "suffix '/{$normalizedBatch}'";

                        return [
                            'batch' => null,
                            'error' => "Row {$rowNumber}: Matric number '{$normalizedMatric}' does not match Batch '{$normalizedBatch}' (expected {$expectedHint}).",
                        ];
                    }
                }

                return ['batch' => $inferredBatch, 'error' => null];
            }

            if (! in_array($normalizedBatch, $allowedBatches, true)) {
                return [
                    'batch' => null,
                    'error' => "Row {$rowNumber}: Batch '{$normalizedBatch}' is not valid for session {$session->name} (allowed batches: {$allowedList}).",
                ];
            }

            return ['batch' => $normalizedBatch, 'error' => null];
        }

        if ($session !== null && ! $session->has_batches) {
            if ($matricSuffix !== null) {
                return [
                    'batch' => null,
                    'error' => "Row {$rowNumber}: Session {$session->name} does not have batches enabled, so matric number '{$normalizedMatric}' cannot have batch suffix '/{$matricSuffix}'.",
                ];
            }

            if ($normalizedBatch !== null) {
                return [
                    'batch' => null,
                    'error' => "Row {$rowNumber}: Session {$session->name} does not have batches enabled, so batch '{$normalizedBatch}' cannot be assigned.",
                ];
            }

            return ['batch' => null, 'error' => null];
        }

        if ($normalizedMatric !== null && $normalizedBatch !== null) {
            $expectedInferred = $matricSuffix ?? 'A';
            if ($normalizedBatch !== $expectedInferred) {
                $expectedHint = $normalizedBatch === 'A'
                    ? 'no batch suffix'
                    : "suffix '/{$normalizedBatch}'";

                return [
                    'batch' => null,
                    'error' => "Row {$rowNumber}: Matric number '{$normalizedMatric}' does not match Batch '{$normalizedBatch}' (expected {$expectedHint}).",
                ];
            }

            return ['batch' => $normalizedBatch, 'error' => null];
        }

        if ($normalizedMatric !== null) {
            return ['batch' => $matricSuffix, 'error' => null];
        }

        return ['batch' => $normalizedBatch, 'error' => null];
    }
}
