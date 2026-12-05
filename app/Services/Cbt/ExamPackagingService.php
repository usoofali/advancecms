<?php

namespace App\Services\Cbt;

use App\Models\CbtExam;
use App\Models\CourseRegistration;
use App\Models\Program;
use App\Models\StudentCbtProfile;
use ZipArchive;

class ExamPackagingService
{
    /**
     * Resolve a concise uppercase acronym for a program.
     */
    public function resolveProgramAcronym(Program $program): string
    {
        $acronym = trim((string) $program->acronym);
        if ($acronym !== '') {
            return strtoupper(substr($acronym, 0, 20));
        }

        $words = preg_split('/\s+/', trim($program->name)) ?: [];
        $initials = '';
        foreach ($words as $word) {
            if ($word !== '') {
                $initials .= strtoupper($word[0]);
            }
        }

        if ($initials !== '') {
            return substr($initials, 0, 20);
        }

        return strtoupper(substr(preg_replace('/\s+/', '', $program->name), 0, 10));
    }

    /**
     * Resolve the canonical program for an exam's course.
     */
    private function resolveExamProgram(CbtExam $exam): ?Program
    {
        $course = $exam->course;

        if (! $course) {
            return null;
        }

        if ($course->program) {
            return $course->program;
        }

        $pivotProgram = $course->programs->first();
        if ($pivotProgram) {
            return $pivotProgram;
        }

        if ($course->department_id) {
            return Program::query()
                ->where('institution_id', $exam->institution_id)
                ->where('department_id', $course->department_id)
                ->where('status', 'active')
                ->orderBy('id')
                ->first();
        }

        return null;
    }

    /**
     * Create a secure ZIP package for an exam.
     */
    public function createPackage(CbtExam $exam, ?array $studentIds = null): array
    {
        $exam->load(['questions.options', 'academicSession', 'semester', 'institution', 'course.program', 'course.programs']);
        $program = $this->resolveExamProgram($exam);

        // 1. Prepare JSON Data
        $data = [
            'exam' => [
                'uuid' => $exam->uuid,
                'institution_id' => $exam->institution_id,
                'title' => $exam->course->title,
                'course_code' => $exam->course->course_code,
                'level' => $exam->course->level,
                'dept' => $program?->id ?? $exam->course->program_id ?? $exam->course->department_id,
                'program' => $program ? [
                    'id' => $program->id,
                    'name' => $program->name,
                    'acronym' => $this->resolveProgramAcronym($program),
                ] : null,
                'session' => $exam->academicSession->name,
                'semester' => $exam->semester->name,
                'exam_date' => $exam->exam_date?->format('Y-m-d'),
                'duration' => $exam->duration_minutes,
                'total_questions' => $exam->total_questions,
                'pass_mark' => $exam->pass_mark,
                'randomize' => $exam->randomize_questions,
                'randomize_options' => $exam->randomize_options,
            ],
            'questions' => $exam->questions->map(fn ($q) => [
                'uuid' => $q->uuid,
                'text' => $q->question_text,
                'type' => $q->type,
                'marks' => $q->marks,
                'media' => $q->media_path,
                'options' => $q->options->map(fn ($o) => [
                    'uuid' => $o->uuid,
                    'text' => $o->option_text,
                    'is_correct' => $o->is_correct,
                ]),
            ]),
            'students' => $this->getEligibleStudents($exam, $studentIds),
        ];

        $jsonContent = json_encode($data, JSON_PRETTY_PRINT);

        // 2. Prepare ZIP
        $zipName = "exam_{$exam->uuid}.zip";
        $zipPath = storage_path("app/exams/{$zipName}");

        if (! is_dir(dirname($zipPath))) {
            mkdir(dirname($zipPath), 0755, true);
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            // Add JSON
            $zip->addFromString('manifest.json', $jsonContent);

            // Add Media
            foreach ($exam->questions as $question) {
                if ($question->media_path) {
                    $fullMediaPath = storage_path("app/public/{$question->media_path}");
                    if (file_exists($fullMediaPath)) {
                        $zip->addFile($fullMediaPath, 'media/'.basename($question->media_path));
                    }
                }
            }

            $zip->close();
        } else {
            return ['success' => false, 'message' => 'Could not create ZIP file.'];
        }

        return [
            'success' => true,
            'path' => $zipPath,
            'filename' => $zipName,
        ];
    }

    /**
     * Get students registered for the course in the given session/semester with their PINs.
     */
    private function getEligibleStudents(CbtExam $exam, ?array $studentIds = null): array
    {
        $query = CourseRegistration::where('course_id', $exam->course_id)
            ->where('academic_session_id', $exam->academic_session_id)
            ->where('semester_id', $exam->semester_id)
            ->where('status', 'registered');

        if ($studentIds) {
            $query->whereIn('student_id', $studentIds);
        }

        return $query->with(['student' => function ($q) use ($exam) {
            $q->with(['cbtProfiles' => function ($pq) use ($exam) {
                $pq->where('academic_session_id', $exam->academic_session_id)
                    ->where('semester_id', $exam->semester_id);
            }]);
        }])
            ->get()
            ->map(function ($reg) use ($exam) {
                $student = $reg->student;
                $profile = $student->cbtProfiles->first();

                if (! $profile) {
                    $profile = StudentCbtProfile::firstOrCreate([
                        'student_id' => $student->id,
                        'academic_session_id' => $exam->academic_session_id,
                        'semester_id' => $exam->semester_id,
                    ], [
                        'cbt_pin' => (string) random_int(111111, 999999),
                        'last_generated_at' => now(),
                    ]);
                }

                $pivotLevel = $exam->course?->programs
                    ?->firstWhere('id', $student->program_id)
                    ?->pivot
                    ?->level;
                $courseLevel = $pivotLevel ?? $exam->course?->level;
                $sessionLevel = $exam->academicSession
                    ? $student->currentLevel($exam->academicSession)
                    : null;

                return [
                    'matric_no' => $student->matric_number,
                    'name' => $student->full_name,
                    'pin' => $profile->cbt_pin,
                    'program_id' => $student->program_id,
                    'level' => (string) ($reg->level ?? $courseLevel ?? $sessionLevel ?? $student->entry_level ?? '100'),
                ];
            })
            ->toArray();
    }
}
