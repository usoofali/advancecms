<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\BookletBatch;
use App\Models\BookletItem;
use App\Models\BookletTemplate;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Student;
use App\Models\StudentInvoice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BookletGenerationService
{
    /**
     * Color presets modeled on institutional booklet cover themes.
     *
     * @var array<string, array{label: string, hex: string, sample_code: string}>
     */
    public const INK_PRESETS = [
        'maroon' => ['label' => 'Maroon (ENG)', 'hex' => '#7C2456', 'sample_code' => 'ENG'],
        'teal' => ['label' => 'Teal (HAU)', 'hex' => '#2E6B62', 'sample_code' => 'HAU'],
        'royal_blue' => ['label' => 'Royal Blue (SOS)', 'hex' => '#0A74BD', 'sample_code' => 'SOS'],
        'orange' => ['label' => 'Burnt Orange (ISC)', 'hex' => '#D97F28', 'sample_code' => 'ISC'],
        'charcoal' => ['label' => 'Charcoal (EDU)', 'hex' => '#222222', 'sample_code' => 'EDU'],
        'gold' => ['label' => 'Gold (CSC)', 'hex' => '#9E8040', 'sample_code' => 'CSC'],
        'navy' => ['label' => 'Deep Navy (BIO)', 'hex' => '#211D6C', 'sample_code' => 'BIO'],
        'green' => ['label' => 'Forest Green (GSE)', 'hex' => '#10803F', 'sample_code' => 'GSE'],
    ];

    /**
     * Preview candidates for system-based booklet generation with payment % and duplicate status.
     *
     * @param  array{exam_code?: ?string, paper?: ?string, level_set?: ?string, course_title?: ?string, exam_date?: ?string, exam_time?: ?string}  $defaults
     * @return Collection<int, array<string, mixed>>
     */
    public function previewSystemCandidates(
        int $institutionId,
        BookletTemplate $template,
        ?int $sessionId = null,
        ?int $semesterId = null,
        ?int $courseId = null,
        ?int $programId = null,
        ?int $level = null,
        ?int $invoiceId = null,
        ?int $minPaymentPercentage = null,
        array $defaults = []
    ): Collection {
        $session = $sessionId ? AcademicSession::find($sessionId) : null;
        $course = $courseId ? Course::with('department')->find($courseId) : null;

        if ($courseId) {
            $students = CourseRegistration::query()
                ->with(['student.program.department'])
                ->where('institution_id', $institutionId)
                ->where('course_id', $courseId)
                ->when($sessionId, fn ($q) => $q->where('academic_session_id', $sessionId))
                ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
                ->whereHas('student', function ($sq) use ($programId): void {
                    $sq->when($programId, fn ($pq) => $pq->where('program_id', $programId));
                })
                ->get()
                ->pluck('student')
                ->filter()
                ->unique('id')
                ->when($level && $session, function (Collection $col) use ($level, $session) {
                    return $col->filter(fn (Student $s) => (int) $s->cappedLevel($session) === (int) $level);
                })
                ->sortBy(fn (Student $s) => $s->matric_number ?? $s->full_name)
                ->values();
        } else {
            $students = Student::query()
                ->with(['program.department'])
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->when($programId, fn ($q) => $q->where('program_id', $programId))
                ->orderBy('matric_number')
                ->get()
                ->when($level, function (Collection $col) use ($level, $session) {
                    return $col->filter(function (Student $s) use ($level, $session): bool {
                        $studentLevel = $session ? $s->cappedLevel($session) : (int) ($s->entry_level ?? 100);

                        return (int) $studentLevel === (int) $level;
                    });
                })
                ->values();
        }

        if ($students->isEmpty()) {
            return collect();
        }

        $studentIds = $students->pluck('id')->all();

        $invoiceMap = collect();
        if ($invoiceId) {
            $invoiceMap = StudentInvoice::query()
                ->where('invoice_id', $invoiceId)
                ->whereIn('student_id', $studentIds)
                ->where('status', '!=', 'cancelled')
                ->get()
                ->keyBy('student_id');
        }

        $existingItems = BookletItem::query()
            ->where('institution_id', $institutionId)
            ->whereIn('student_id', $studentIds)
            ->where('status', '!=', 'voided')
            ->when($courseId, fn ($q) => $q->where('course_id', $courseId), fn ($q) => $q->where('booklet_template_id', $template->id))
            ->when($sessionId, fn ($q) => $q->where('academic_session_id', $sessionId))
            ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
            ->latest('id')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');

        return $students->map(function (Student $student) use (
            $template,
            $session,
            $course,
            $invoiceId,
            $minPaymentPercentage,
            $invoiceMap,
            $existingItems,
            $defaults
        ): array {
            $paymentPercentage = null;
            $meetsInvoiceRule = true;

            if ($invoiceId) {
                /** @var ?StudentInvoice $studentInvoice */
                $studentInvoice = $invoiceMap->get($student->id);
                if ($studentInvoice) {
                    $total = (float) $studentInvoice->total_amount;
                    $paid = (float) $studentInvoice->amount_paid;
                    $paymentPercentage = $total > 0
                        ? round(min(100, ($paid / $total) * 100), 2)
                        : 100.0;
                } else {
                    $paymentPercentage = 0.0;
                }

                if ($minPaymentPercentage !== null && $paymentPercentage < $minPaymentPercentage) {
                    $meetsInvoiceRule = false;
                }
            }

            /** @var ?BookletItem $existingItem */
            $existingItem = $existingItems->get($student->id);
            $alreadyIssued = $existingItem !== null;

            $deptName = $template->department_field_source === 'department'
                ? ($student->program?->department?->name ?? $course?->department?->name ?? $student->program?->name ?? '')
                : ($student->program?->name ?? $student->program?->department?->name ?? '');

            $computedLevel = $session ? $student->cappedLevel($session) : (int) ($student->entry_level ?? 100);
            $defaultLevelSet = $computedLevel.'L'.($student->admission_year ? " ({$student->admission_year})" : '');

            $examCode = ($defaults['exam_code'] ?? '') !== ''
                ? (string) $defaults['exam_code']
                : ($course?->course_code ?? $template->badge_code);

            $courseTitle = ($defaults['course_title'] ?? '') !== ''
                ? (string) $defaults['course_title']
                : ($course?->title ?? '');

            return [
                'key' => 'student_'.$student->id,
                'student_id' => $student->id,
                'admission_number' => $student->matric_number ?: ($student->application_number ?? "STU-{$student->id}"),
                'candidate_name' => $student->full_name,
                'department_name' => $deptName,
                'exam_code' => $examCode,
                'paper' => (string) ($defaults['paper'] ?? ''),
                'level_set' => ($defaults['level_set'] ?? '') !== '' ? (string) $defaults['level_set'] : $defaultLevelSet,
                'course_title' => $courseTitle,
                'exam_date' => (string) ($defaults['exam_date'] ?? ''),
                'exam_time' => (string) ($defaults['exam_time'] ?? ''),
                'payment_percentage' => $paymentPercentage,
                'meets_invoice_rule' => $meetsInvoiceRule,
                'already_issued' => $alreadyIssued,
                'existing_serial' => $existingItem?->serial_number,
                'existing_item_id' => $existingItem?->id,
                'selected' => ! $alreadyIssued && $meetsInvoiceRule,
            ];
        })->values();
    }

    /**
     * Atomically allocate sequential serial numbers and persist a BookletBatch with BookletItems.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<int, array<string, mixed>>  $candidateRows
     */
    public function createBatch(
        BookletTemplate $template,
        array $meta,
        array $candidateRows,
        ?int $createdById = null
    ): BookletBatch {
        if (empty($candidateRows)) {
            throw new \InvalidArgumentException('At least one booklet entry is required to create a batch.');
        }

        return DB::transaction(function () use ($template, $meta, $candidateRows, $createdById): BookletBatch {
            $lockedTemplate = BookletTemplate::whereKey($template->id)->lockForUpdate()->firstOrFail();

            $startSeq = max(1, (int) $lockedTemplate->next_serial_number);
            $count = count($candidateRows);
            $endSeq = $startSeq + $count - 1;

            $batch = BookletBatch::create([
                'institution_id' => $lockedTemplate->institution_id,
                'booklet_template_id' => $lockedTemplate->id,
                'academic_session_id' => $meta['academic_session_id'] ?? null,
                'semester_id' => $meta['semester_id'] ?? null,
                'course_id' => $meta['course_id'] ?? null,
                'invoice_id' => $meta['invoice_id'] ?? null,
                'min_payment_percentage' => $meta['min_payment_percentage'] ?? null,
                'title' => (string) ($meta['title'] ?? "{$lockedTemplate->badge_code} Booklet Batch"),
                'source_type' => (string) ($meta['source_type'] ?? 'system'),
                'exam_code' => $meta['exam_code'] ?? null,
                'paper' => $meta['paper'] ?? null,
                'level_set' => $meta['level_set'] ?? null,
                'exam_date' => $meta['exam_date'] ?? null,
                'exam_time' => $meta['exam_time'] ?? null,
                'start_serial' => $startSeq,
                'end_serial' => $endSeq,
                'total_booklets' => $count,
                'created_by_id' => $createdById,
            ]);

            $now = now();
            $itemsPayload = [];
            $currentSeq = $startSeq;

            foreach ($candidateRows as $row) {
                $serialNumber = $lockedTemplate->formatSerial($currentSeq);

                $itemsPayload[] = [
                    'booklet_batch_id' => $batch->id,
                    'booklet_template_id' => $lockedTemplate->id,
                    'institution_id' => $lockedTemplate->institution_id,
                    'student_id' => $row['student_id'] ?? null,
                    'academic_session_id' => $meta['academic_session_id'] ?? null,
                    'semester_id' => $meta['semester_id'] ?? null,
                    'course_id' => $meta['course_id'] ?? null,
                    'serial_sequence' => $currentSeq,
                    'serial_number' => $serialNumber,
                    'admission_number' => $row['admission_number'] ?? null,
                    'candidate_name' => $row['candidate_name'] ?? null,
                    'department_name' => $row['department_name'] ?? null,
                    'exam_code' => $row['exam_code'] ?? ($meta['exam_code'] ?? null),
                    'paper' => $row['paper'] ?? ($meta['paper'] ?? null),
                    'level_set' => $row['level_set'] ?? ($meta['level_set'] ?? null),
                    'course_title' => $row['course_title'] ?? ($meta['course_title'] ?? null),
                    'exam_date' => $row['exam_date'] ?? ($meta['exam_date'] ?? null),
                    'exam_time' => $row['exam_time'] ?? ($meta['exam_time'] ?? null),
                    'payment_percentage' => $row['payment_percentage'] ?? null,
                    'status' => 'generated',
                    'reprint_count' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $currentSeq++;
            }

            BookletItem::insert($itemsPayload);

            $lockedTemplate->update([
                'next_serial_number' => $endSeq + 1,
            ]);

            return $batch->load(['template', 'items']);
        });
    }

    /**
     * Void a damaged/invalidated booklet serial and issue a fresh replacement serial.
     */
    public function voidAndReissueItem(BookletItem $item, ?string $reason = null, ?int $actorId = null): BookletItem
    {
        return DB::transaction(function () use ($item, $reason, $actorId): BookletItem {
            $lockedItem = BookletItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $lockedTemplate = BookletTemplate::whereKey($lockedItem->booklet_template_id)->lockForUpdate()->firstOrFail();

            if ($lockedItem->status !== 'voided') {
                $lockedItem->update([
                    'status' => 'voided',
                    'void_reason' => $reason ?: 'Voided & reissued',
                    'voided_by_id' => $actorId,
                    'voided_at' => now(),
                ]);
            }

            $newSeq = max(1, (int) $lockedTemplate->next_serial_number);
            $newSerial = $lockedTemplate->formatSerial($newSeq);

            $replacement = BookletItem::create([
                'booklet_batch_id' => $lockedItem->booklet_batch_id,
                'booklet_template_id' => $lockedTemplate->id,
                'institution_id' => $lockedItem->institution_id,
                'student_id' => $lockedItem->student_id,
                'academic_session_id' => $lockedItem->academic_session_id,
                'semester_id' => $lockedItem->semester_id,
                'course_id' => $lockedItem->course_id,
                'serial_sequence' => $newSeq,
                'serial_number' => $newSerial,
                'admission_number' => $lockedItem->admission_number,
                'candidate_name' => $lockedItem->candidate_name,
                'department_name' => $lockedItem->department_name,
                'exam_code' => $lockedItem->exam_code,
                'paper' => $lockedItem->paper,
                'level_set' => $lockedItem->level_set,
                'course_title' => $lockedItem->course_title,
                'exam_date' => $lockedItem->exam_date,
                'exam_time' => $lockedItem->exam_time,
                'payment_percentage' => $lockedItem->payment_percentage,
                'status' => 'generated',
                'reprint_count' => 0,
            ]);

            $lockedTemplate->update([
                'next_serial_number' => $newSeq + 1,
            ]);

            return $replacement;
        });
    }

    /**
     * Build a deterministic course-registration attendance roster with linked Booklet Serial Nos.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function courseAttendanceRoster(
        int $institutionId,
        int $sessionId,
        int $semesterId,
        int $courseId,
        ?int $programId = null,
        ?int $level = null,
        bool $includeCarryover = true,
        ?int $batchId = null
    ): Collection {
        $session = AcademicSession::find($sessionId);

        $registrations = CourseRegistration::query()
            ->with(['student.program.department'])
            ->where('institution_id', $institutionId)
            ->where('academic_session_id', $sessionId)
            ->where('semester_id', $semesterId)
            ->where('course_id', $courseId)
            ->when(! $includeCarryover, fn ($q) => $q->where('is_carryover', false))
            ->whereHas('student', function ($sq) use ($programId): void {
                $sq->when($programId, fn ($pq) => $pq->where('program_id', $programId));
            })
            ->get()
            ->filter(fn (CourseRegistration $reg) => $reg->student !== null)
            ->when($level && $session, function (Collection $col) use ($level, $session) {
                return $col->filter(fn (CourseRegistration $reg) => (int) $reg->student->cappedLevel($session) === (int) $level);
            })
            ->sortBy(fn (CourseRegistration $reg) => $reg->student->matric_number ?? $reg->student->full_name)
            ->values();

        if ($registrations->isEmpty()) {
            return collect();
        }

        $studentIds = $registrations->pluck('student_id')->all();

        $serialItems = BookletItem::query()
            ->where('institution_id', $institutionId)
            ->where('status', '!=', 'voided')
            ->whereIn('student_id', $studentIds)
            ->when($batchId, fn ($q) => $q->where('booklet_batch_id', $batchId), function ($q) use ($courseId, $sessionId, $semesterId): void {
                $q->where('course_id', $courseId)
                    ->where('academic_session_id', $sessionId)
                    ->where('semester_id', $semesterId);
            })
            ->latest('id')
            ->get()
            ->unique('student_id')
            ->keyBy('student_id');

        return $registrations->map(function (CourseRegistration $reg) use ($session, $serialItems): array {
            $student = $reg->student;
            /** @var ?BookletItem $bookletItem */
            $bookletItem = $serialItems->get($student->id);

            return [
                'student_id' => $student->id,
                'admission_number' => $student->matric_number ?: ($student->application_number ?? "STU-{$student->id}"),
                'full_name' => $student->full_name,
                'program_acronym' => $student->program?->acronym ?? $student->program?->name ?? '—',
                'department_name' => $student->program?->department?->name ?? '—',
                'level' => $session ? $student->cappedLevel($session) : (int) ($student->entry_level ?? 100),
                'is_carryover' => (bool) $reg->is_carryover,
                'serial_number' => $bookletItem?->serial_number,
                'booklet_status' => $bookletItem?->status,
            ];
        })->values();
    }
}
