<?php

namespace App\Imports;

use App\Models\BookletTemplate;
use App\Models\Student;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BookletCandidatesImport
{
    /** @var array<int, string> */
    public array $failures = [];

    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    public function __construct(
        public int|string $institutionId,
        public BookletTemplate $template,
        /** @var array<string, mixed> */
        public array $defaults = []
    ) {}

    /**
     * Parse candidate booklet records from an uploaded CSV or Excel spreadsheet.
     */
    public function parse(string $filePath): void
    {
        try {
            $spreadsheet = IOFactory::load($filePath);
            $sheet = $spreadsheet->getActiveSheet();
            $rawRows = $sheet->toArray(null, true, true, false);
        } catch (\Throwable $e) {
            Log::error("Booklet CSV Parse Error: {$e->getMessage()}", ['exception' => $e]);
            $this->failures[] = 'Could not open or parse file. Please upload a valid CSV or Excel spreadsheet.';

            return;
        }

        if (empty($rawRows)) {
            $this->failures[] = 'The uploaded file is empty.';

            return;
        }

        $headerRow = array_shift($rawRows);
        $headings = array_map(
            fn ($h) => strtolower(str_replace([' ', '-'], '_', trim((string) $h))),
            $headerRow
        );

        $studentsByMatric = Student::query()
            ->where('institution_id', $this->institutionId)
            ->whereNotNull('matric_number')
            ->get(['id', 'matric_number', 'first_name', 'last_name'])
            ->keyBy(fn (Student $s) => strtoupper(trim((string) $s->matric_number)));

        $rowNumber = 1;

        foreach ($rawRows as $rawValues) {
            $rowNumber++;

            if (empty(array_filter($rawValues, fn ($v) => $v !== null && trim((string) $v) !== ''))) {
                continue;
            }

            $assoc = [];
            foreach ($headings as $index => $key) {
                $val = $rawValues[$index] ?? null;
                $assoc[$key] = $this->cleanUtf8($val !== null ? trim((string) $val) : '');
            }

            $admNo = $this->firstNonEmpty($assoc, ['admission_number', 'adm_no', 'matric_number', 'matric_no', 'matric']);
            $name = $this->firstNonEmpty($assoc, ['candidate_name', 'name', 'full_name', 'student_name']);
            $department = $this->firstNonEmpty($assoc, ['department', 'department_name', 'program', 'program_name']);
            $examCode = $this->firstNonEmpty($assoc, ['exam_code', 'examination_code', 'course_code', 'code']);
            $paper = $this->firstNonEmpty($assoc, ['paper', 'paper_no']);
            $levelSet = $this->firstNonEmpty($assoc, ['level_set', 'level', 'set']);
            $courseTitle = $this->firstNonEmpty($assoc, ['course_title', 'course', 'subject']);
            $examDate = $this->firstNonEmpty($assoc, ['exam_date', 'date']);
            $examTime = $this->firstNonEmpty($assoc, ['exam_time', 'time']);

            if ($admNo === '') {
                $this->failures[] = "Row {$rowNumber}: Missing candidate admission/matric number.";

                continue;
            }

            $matchedStudent = $studentsByMatric->get(strtoupper($admNo));

            $this->rows[] = [
                'key' => 'csv_'.$rowNumber,
                'student_id' => $matchedStudent?->id,
                'admission_number' => $admNo,
                'candidate_name' => $name !== '' ? $name : ($matchedStudent?->full_name ?? ''),
                'department_name' => $department !== '' ? $department : (string) ($this->defaults['department_name'] ?? ''),
                'exam_code' => $examCode !== '' ? $examCode : (string) ($this->defaults['exam_code'] ?? $this->template->badge_code),
                'paper' => $paper !== '' ? $paper : (string) ($this->defaults['paper'] ?? ''),
                'level_set' => $levelSet !== '' ? $levelSet : (string) ($this->defaults['level_set'] ?? ''),
                'course_title' => $courseTitle !== '' ? $courseTitle : (string) ($this->defaults['course_title'] ?? ''),
                'exam_date' => $examDate !== '' ? $examDate : (string) ($this->defaults['exam_date'] ?? ''),
                'exam_time' => $examTime !== '' ? $examTime : (string) ($this->defaults['exam_time'] ?? ''),
                'selected' => true,
            ];
        }
    }

    /**
     * Extract the first non-empty column value from candidate aliases.
     *
     * @param  array<string, string>  $row
     * @param  array<int, string>  $keys
     */
    private function firstNonEmpty(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            if (! empty($row[$key])) {
                return $row[$key];
            }
        }

        return '';
    }

    /**
     * Normalize Windows-1252 / Latin-1 CSV strings into valid UTF-8.
     */
    private function cleanUtf8(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }
}
