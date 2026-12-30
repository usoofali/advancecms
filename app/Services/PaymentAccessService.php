<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\Invoice;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentInvoice;
use Illuminate\Support\Collection;

class PaymentAccessService
{
    /**
     * Get missing required invoices for accessing exam card (current session/semester + any unpaid previous sessions).
     * Returns an empty collection if access is granted.
     */
    public function getMissingInvoicesForExamCard(Student $student, AcademicSession $session, Semester $semester): Collection
    {
        $currentMissing = $this->getMissingRequiredInvoices(
            $student,
            $session,
            $semester,
            'is_required_for_exams'
        );

        $previousMissing = $this->getMissingPreviousSessionExamInvoices($student, $session);

        return $currentMissing
            ->merge($previousMissing)
            ->unique('id')
            ->values();
    }

    /**
     * Batch-evaluate missing exam-required invoices for a collection of students in 2 SQL queries.
     *
     * @param  Collection<int, Student>  $students
     * @return array<int, Collection<int, Invoice>> Keyed by student ID
     */
    public function getMissingInvoicesForExamCardBatch(Collection $students, AcademicSession $session, Semester $semester): array
    {
        if ($students->isEmpty()) {
            return [];
        }

        $currentStartYear = Student::sessionStartYear($session);
        $institutionIds = $students->pluck('institution_id')->filter()->unique()->values()->all();
        $studentIds = $students->pluck('id')->all();

        $allExamTemplates = Invoice::query()
            ->with(['academicSession', 'semester', 'items'])
            ->where('is_required_for_exams', true)
            ->where('status', 'published')
            ->when($institutionIds !== [], fn ($q) => $q->whereIn('institution_id', $institutionIds))
            ->whereHas('academicSession')
            ->get();

        if ($allExamTemplates->isEmpty()) {
            $empty = [];
            foreach ($studentIds as $id) {
                $empty[$id] = collect();
            }

            return $empty;
        }

        $currentTemplates = $allExamTemplates->filter(function (Invoice $invoice) use ($session, $semester): bool {
            if ((int) $invoice->academic_session_id !== (int) $session->id) {
                return false;
            }

            return $invoice->semester_id === null || (int) $invoice->semester_id === (int) $semester->id;
        })->values();

        $previousTemplates = $allExamTemplates->filter(function (Invoice $invoice) use ($currentStartYear): bool {
            $invoiceSession = $invoice->academicSession;

            return $invoiceSession !== null && Student::sessionStartYear($invoiceSession) < $currentStartYear;
        })->values();

        $relevantTemplateIds = $currentTemplates->pluck('id')
            ->merge($previousTemplates->pluck('id'))
            ->unique()
            ->values()
            ->all();

        $studentInvoicesByKey = $relevantTemplateIds !== []
            ? StudentInvoice::query()
                ->whereIn('student_id', $studentIds)
                ->whereIn('invoice_id', $relevantTemplateIds)
                ->get()
                ->keyBy(fn (StudentInvoice $si): string => "{$si->student_id}:{$si->invoice_id}")
            : collect();

        $results = [];

        foreach ($students as $student) {
            $missing = collect();
            $studentDeptId = (int) ($student->program?->department_id ?? 0);

            if ($student->isEligibleForSessionRegistration($session)) {
                $sessionLevel = $student->levelInSession($session);

                foreach ($currentTemplates as $invoice) {
                    if ((int) $invoice->department_id !== $studentDeptId) {
                        continue;
                    }
                    if ($invoice->program_id && (int) $invoice->program_id !== (int) $student->program_id) {
                        continue;
                    }
                    if ($invoice->level !== null && (string) $invoice->level !== (string) $sessionLevel) {
                        continue;
                    }

                    $requiredPercent = isset($invoice->required_percent_for_exams)
                        ? (int) $invoice->required_percent_for_exams
                        : 100;

                    /** @var StudentInvoice|null $studentInvoice */
                    $studentInvoice = $studentInvoicesByKey->get("{$student->id}:{$invoice->id}");

                    if (! $studentInvoice) {
                        if ($requiredPercent > 0) {
                            $missing->push($invoice);
                        }

                        continue;
                    }

                    if ($studentInvoice->status === 'paid') {
                        continue;
                    }

                    $totalAmount = (float) ($studentInvoice->total_amount > 0 ? $studentInvoice->total_amount : $invoice->total_amount);
                    $amountPaid = (float) ($studentInvoice->amount_paid ?? 0);
                    $percentagePaid = $totalAmount > 0 ? ($amountPaid / $totalAmount) * 100.0 : 0.0;

                    if ($percentagePaid < ($requiredPercent - 0.001)) {
                        $missing->push($invoice);
                    }
                }
            }

            foreach ($previousTemplates as $invoice) {
                if ((int) $invoice->institution_id !== (int) $student->institution_id) {
                    continue;
                }

                $invoiceSession = $invoice->academicSession;
                if (! $invoiceSession || ! $student->isEligibleForSessionRegistration($invoiceSession)) {
                    continue;
                }

                $requiredPercent = isset($invoice->required_percent_for_exams)
                    ? (int) $invoice->required_percent_for_exams
                    : 100;

                if ($requiredPercent <= 0) {
                    continue;
                }

                /** @var StudentInvoice|null $studentInvoice */
                $studentInvoice = $studentInvoicesByKey->get("{$student->id}:{$invoice->id}");

                if ($studentInvoice) {
                    if ($studentInvoice->status === 'cancelled' || $studentInvoice->status === 'paid') {
                        continue;
                    }

                    $totalAmount = (float) ($studentInvoice->total_amount > 0 ? $studentInvoice->total_amount : $invoice->total_amount);
                    $amountPaid = (float) ($studentInvoice->amount_paid ?? 0);
                    $percentagePaid = $totalAmount > 0 ? ($amountPaid / $totalAmount) * 100.0 : 0.0;

                    if ($percentagePaid < ($requiredPercent - 0.001)) {
                        $missing->push($invoice);
                    }

                    continue;
                }

                if ((int) $invoice->department_id !== $studentDeptId) {
                    continue;
                }
                if ($invoice->program_id && (int) $invoice->program_id !== (int) $student->program_id) {
                    continue;
                }
                if ($invoice->level) {
                    $levelInThatSession = $student->levelInSession($invoiceSession);
                    if ($levelInThatSession === null || (string) $levelInThatSession !== (string) $invoice->level) {
                        continue;
                    }
                }

                $missing->push($invoice);
            }

            $results[$student->id] = $missing->unique('id')->values();
        }

        return $results;
    }

    /**
     * Get missing required invoices for accessing results.
     * Returns an empty collection if access is granted.
     */
    public function getMissingInvoicesForResults(Student $student, AcademicSession $session, Semester $semester): Collection
    {
        return $this->getMissingRequiredInvoices(
            $student,
            $session,
            $semester,
            'is_required_for_results'
        );
    }

    /**
     * Get missing required invoices for course registration (session-scoped, no semester filter).
     * Returns an empty collection if access is granted.
     */
    public function getMissingInvoicesForRegistration(Student $student, AcademicSession $session): Collection
    {
        return $this->getMissingRequiredInvoices(
            $student,
            $session,
            null,
            'is_required_for_registration'
        );
    }

    /**
     * Get missing required invoices for printing the course form (semester-scoped).
     * Returns an empty collection if access is granted.
     */
    public function getMissingInvoicesForCourseForm(Student $student, AcademicSession $session, Semester $semester): Collection
    {
        return $this->getMissingRequiredInvoices(
            $student,
            $session,
            $semester,
            'is_required_for_course_form'
        );
    }

    /**
     * Get missing required invoices for accessing student placements (session-scoped).
     * Returns an empty collection if access is granted.
     */
    public function getMissingInvoicesForPlacements(Student $student, AcademicSession $session): Collection
    {
        return $this->getMissingRequiredInvoices(
            $student,
            $session,
            null,
            'is_required_for_placements'
        );
    }

    /**
     * Get missing required invoices for accessing final year projects (session-scoped).
     * Returns an empty collection if access is granted.
     */
    public function getMissingInvoicesForProjects(Student $student, AcademicSession $session): Collection
    {
        return $this->getMissingRequiredInvoices(
            $student,
            $session,
            null,
            'is_required_for_projects'
        );
    }

    /**
     * Generic logic to retrieve missing required invoices based on a boolean flag.
     * When $semester is null, the query is session-scoped only (no semester filtering).
     */
    protected function getMissingRequiredInvoices(Student $student, AcademicSession $session, ?Semester $semester, string $flagColumn): Collection
    {
        if (! $student->isEligibleForSessionRegistration($session)) {
            return collect();
        }

        $sessionLevel = $student->levelInSession($session);

        // 1. Check if there are ANY invoice templates flagged for this context/session/semester
        // that apply to this student (matching program/level etc.)
        $applicableInvoices = Invoice::where($flagColumn, true)
            ->with(['academicSession', 'semester', 'items'])
            ->where('academic_session_id', $session->id)
            ->when($semester !== null, function ($q) use ($semester) {
                $q->where(function ($inner) use ($semester) {
                    $inner->whereNull('semester_id')->orWhere('semester_id', $semester->id);
                });
            })
            ->where('status', 'published')
            ->where('department_id', $student->program?->department_id)
            ->where(function ($q) use ($student) {
                $q->whereNull('program_id')
                    ->orWhere('program_id', $student->program_id);
            })
            ->where(function ($q) use ($sessionLevel) {
                $q->whereNull('level')
                    ->orWhere('level', (string) $sessionLevel);
            })
            ->get();

        // If no templates exist, none are missing (access is granted)
        if ($applicableInvoices->isEmpty()) {
            return collect();
        }

        $missingInvoices = collect();

        // 2. If templates exist, check if student meets the required payment percentage for EACH template
        foreach ($applicableInvoices as $invoice) {
            $percentColumn = match ($flagColumn) {
                'is_required_for_results' => 'required_percent_for_results',
                'is_required_for_exams' => 'required_percent_for_exams',
                'is_required_for_registration' => 'required_percent_for_registration',
                'is_required_for_course_form' => 'required_percent_for_course_form',
                'is_required_for_placements' => 'required_percent_for_placements',
                'is_required_for_projects' => 'required_percent_for_projects',
                default => null,
            };

            $requiredPercent = ($percentColumn && isset($invoice->{$percentColumn}))
                ? (int) $invoice->{$percentColumn}
                : 100;

            $studentInvoice = StudentInvoice::where('student_id', $student->id)
                ->where('invoice_id', $invoice->id)
                ->first();

            if (! $studentInvoice) {
                if ($requiredPercent > 0) {
                    $missingInvoices->push($invoice);
                }

                continue;
            }

            if ($studentInvoice->status === 'paid') {
                continue;
            }

            $totalAmount = (float) ($studentInvoice->total_amount > 0 ? $studentInvoice->total_amount : $invoice->total_amount);
            $amountPaid = (float) ($studentInvoice->amount_paid ?? 0);

            $percentagePaid = $totalAmount > 0 ? ($amountPaid / $totalAmount) * 100.0 : 0.0;

            if ($percentagePaid < ($requiredPercent - 0.001)) {
                $missingInvoices->push($invoice);
            }
        }

        return $missingInvoices;
    }

    /**
     * Retrieve any unpaid/under-threshold exam-required invoices from academic sessions prior to the selected session.
     */
    protected function getMissingPreviousSessionExamInvoices(Student $student, AcademicSession $currentSession): Collection
    {
        $currentStartYear = Student::sessionStartYear($currentSession);

        $previousTemplates = Invoice::query()
            ->with(['academicSession', 'semester', 'items'])
            ->where('is_required_for_exams', true)
            ->where('status', 'published')
            ->where('institution_id', $student->institution_id)
            ->whereHas('academicSession')
            ->get()
            ->filter(function (Invoice $invoice) use ($student, $currentStartYear): bool {
                $invoiceSession = $invoice->academicSession;
                if (! $invoiceSession) {
                    return false;
                }

                $invoiceStartYear = Student::sessionStartYear($invoiceSession);
                if ($invoiceStartYear >= $currentStartYear) {
                    return false;
                }

                return $student->isEligibleForSessionRegistration($invoiceSession);
            });

        if ($previousTemplates->isEmpty()) {
            return collect();
        }

        $existingStudentInvoices = StudentInvoice::query()
            ->where('student_id', $student->id)
            ->whereIn('invoice_id', $previousTemplates->pluck('id'))
            ->get()
            ->keyBy('invoice_id');

        $missing = collect();

        foreach ($previousTemplates as $invoice) {
            $requiredPercent = isset($invoice->required_percent_for_exams)
                ? (int) $invoice->required_percent_for_exams
                : 100;

            if ($requiredPercent <= 0) {
                continue;
            }

            /** @var StudentInvoice|null $studentInvoice */
            $studentInvoice = $existingStudentInvoices->get($invoice->id);

            if ($studentInvoice) {
                if ($studentInvoice->status === 'cancelled' || $studentInvoice->status === 'paid') {
                    continue;
                }

                $totalAmount = (float) ($studentInvoice->total_amount > 0 ? $studentInvoice->total_amount : $invoice->total_amount);
                $amountPaid = (float) ($studentInvoice->amount_paid ?? 0);
                $percentagePaid = $totalAmount > 0 ? ($amountPaid / $totalAmount) * 100.0 : 0.0;

                if ($percentagePaid < ($requiredPercent - 0.001)) {
                    $missing->push($invoice);
                }

                continue;
            }

            // Unmaterialized previous-session template: verify it targeted this student's department, program, and level in that session
            if ((int) $invoice->department_id !== (int) $student->program?->department_id) {
                continue;
            }

            if ($invoice->program_id && (int) $invoice->program_id !== (int) $student->program_id) {
                continue;
            }

            if ($invoice->level) {
                $levelInThatSession = $student->levelInSession($invoice->academicSession);
                if ($levelInThatSession === null || (string) $levelInThatSession !== (string) $invoice->level) {
                    continue;
                }
            }

            $missing->push($invoice);
        }

        return $missing;
    }
}
