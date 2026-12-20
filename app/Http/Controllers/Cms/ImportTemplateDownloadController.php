<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportTemplateDownloadController extends Controller
{
    /**
     * Stream an Excel (.xlsx) or CSV (.csv) import template with explicit download headers.
     */
    public function __invoke(string $type, string $format): StreamedResponse
    {
        $definitions = $this->templateDefinitions();

        if (! isset($definitions[$type]) || ! in_array($format, ['xlsx', 'csv'], true)) {
            abort(404);
        }

        $definition = $definitions[$type];

        if (! Gate::any($definition['permissions'])) {
            abort(403);
        }

        $filename = "{$type}-import-template.{$format}";

        if ($format === 'xlsx') {
            return $this->downloadXlsx($definition['headers'], $definition['rows'], $filename, $definition['sheet_title']);
        }

        return $this->downloadCsv($definition['headers'], $definition['rows'], $filename);
    }

    /**
     * Stream a properly formatted Excel (.xlsx) workbook.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int>>  $rows
     */
    private function downloadXlsx(array $headers, array $rows, string $filename, string $sheetTitle): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($sheetTitle);

        foreach ($headers as $colIdx => $header) {
            $columnLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
            $sheet->setCellValue("{$columnLetter}1", $header);
            $sheet->getStyle("{$columnLetter}1")->getFont()->setBold(true);
            $sheet->getColumnDimension($columnLetter)->setAutoSize(true);
        }

        foreach ($rows as $rowIdx => $row) {
            $excelRow = $rowIdx + 2;
            foreach ($row as $colIdx => $value) {
                $columnLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
                $sheet->setCellValue("{$columnLetter}{$excelRow}", $value);
            }
        }

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Stream a UTF-8 CSV file with explicit text/csv MIME type so browsers never save it as .txt.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int>>  $rows
     */
    private function downloadCsv(array $headers, array $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for clean Excel opening
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Template column headers, sample rows, and required permissions.
     *
     * @return array<string, array{
     *     sheet_title: string,
     *     permissions: array<int, string>,
     *     headers: array<int, string>,
     *     rows: array<int, array<int, string|int>>
     * }>
     */
    private function templateDefinitions(): array
    {
        return [
            'staff' => [
                'sheet_title' => 'Staff Import',
                'permissions' => ['staff.import', 'staff.create', 'staff.view'],
                'headers' => ['first_name', 'last_name', 'email', 'designation', 'role_name'],
                'rows' => [
                    ['John', 'Doe', 'john.doe@example.com', 'Lecturer', 'Lecturer'],
                    ['Jane', 'Smith', 'jane.smith@example.com', 'Senior Accountant', 'Accountant'],
                ],
            ],
            'students' => [
                'sheet_title' => 'Students Import',
                'permissions' => ['students.import', 'students.create', 'students.view', 'students.view_dept'],
                'headers' => ['first_name', 'last_name', 'email', 'gender', 'program_acronym', 'admission_year', 'entry_level', 'matric_number', 'phone', 'date_of_birth', 'status'],
                'rows' => [
                    ['John', 'Doe', 'john.doe@example.com', 'male', 'NUR', 2026, 100, '', '08012345678', '2000-01-01', 'active'],
                    ['Jane', 'Smith', 'jane.smith@example.com', 'female', 'NUR', 2026, 200, 'TEST/NUR/2026/001', '08087654321', '1999-05-20', 'active'],
                ],
            ],
            'courses' => [
                'sheet_title' => 'Courses Import',
                'permissions' => ['courses.import', 'courses.create', 'courses.view'],
                'headers' => ['course_code', 'title', 'credit_unit', 'level', 'semester', 'course_type', 'status', 'program_acronym'],
                'rows' => [
                    ['CSC101', 'Introduction to Computer Science', 3, 100, 1, 'compulsory', 'active', 'CSC'],
                    ['MTH101', 'General Mathematics I', 2, 100, 1, 'compulsory', 'active', 'CSC'],
                    ['ENG201', 'Technical Writing', 2, 200, 2, 'elective', 'active', 'PTH'],
                ],
            ],
        ];
    }
}
