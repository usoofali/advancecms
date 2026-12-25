<?php

namespace App\Services;

use App\Models\Applicant;
use App\Models\ApplicationForm;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Notifications\AdmissionDecisionNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AdmissionService
{
    /**
     * Resolve the published registration/admission invoice template compatible with the applicant's current program.
     */
    public function resolveAdmissionInvoice(Applicant $applicant): ?Invoice
    {
        $applicant->loadMissing(['applicationForm.invoice', 'program']);

        $form = $applicant->applicationForm;
        $program = $applicant->program;

        // 1. Check the invoice directly linked to the applicant's application form if compatible with current program & department
        if ($form?->invoice_id) {
            $formInvoice = $form->invoice;
            if ($this->isInvoiceCompatibleWithProgram($formInvoice, $program)) {
                return $formInvoice;
            }
        }

        // 2. Check if another active form exists for the same institution, session, current program, and category
        if ($form && $program) {
            $matchingForm = ApplicationForm::query()
                ->with('invoice')
                ->where('institution_id', $applicant->institution_id)
                ->where('academic_session_id', $form->academic_session_id)
                ->where('program_id', $program->id)
                ->where('category', $form->category)
                ->where('is_active', true)
                ->whereNotNull('invoice_id')
                ->latest()
                ->first();

            if ($matchingForm && $this->isInvoiceCompatibleWithProgram($matchingForm->invoice, $program)) {
                return $matchingForm->invoice;
            }
        }

        // 3. Fallback to finding a published registration/admission invoice matching the applicant's session and program
        return Invoice::query()
            ->where('institution_id', $applicant->institution_id)
            ->when($form?->academic_session_id, fn ($q, $sessionId) => $q->where('academic_session_id', $sessionId))
            ->where('status', 'published')
            ->where(function ($q) {
                $q->where('category', Invoice::CATEGORY_REGISTRATION)
                    ->orWhere('category', Invoice::CATEGORY_ADMISSION);
            })
            ->where(function ($q) use ($applicant, $program) {
                $q->where(function ($pq) use ($applicant) {
                    $pq->where('target_type', 'program')
                        ->where('program_id', $applicant->program_id);
                })->orWhere(function ($dq) use ($program) {
                    $dq->where('target_type', 'dept')
                        ->where('department_id', $program?->department_id);
                })->orWhere(function ($lq) {
                    $lq->where('target_type', 'level')
                        ->where('level', 100);
                });
            })
            ->orderByRaw("CASE
                WHEN target_type = 'program' THEN 1
                WHEN target_type = 'dept' THEN 2
                WHEN target_type = 'level' THEN 3
                ELSE 4 END")
            ->first();
    }

    /**
     * Determine whether an applicant has paid at least 50% of their active registration invoice.
     */
    public function meetsEnrollmentThreshold(Applicant $applicant): bool
    {
        $admissionInvoice = $applicant->studentInvoices()
            ->where('status', '!=', 'cancelled')
            ->latest()
            ->first();

        if (! $admissionInvoice) {
            return false;
        }

        $total = (float) $admissionInvoice->total_amount;
        $paid = (float) $admissionInvoice->amount_paid;

        return $total > 0 && (($paid / $total) * 100) >= 50.0;
    }

    /**
     * List published registration/admission invoice templates compatible with a given program and session.
     *
     * @return Collection<int, Invoice>
     */
    public function availableRegistrationInvoicesForProgram(
        int $institutionId,
        ?int $academicSessionId,
        Program $program,
    ): Collection {
        return Invoice::query()
            ->with('items')
            ->where('institution_id', $institutionId)
            ->when($academicSessionId, fn ($q, $sessionId) => $q->where('academic_session_id', $sessionId))
            ->where('status', 'published')
            ->where(function ($q) {
                $q->where('category', Invoice::CATEGORY_REGISTRATION)
                    ->orWhere('category', Invoice::CATEGORY_ADMISSION);
            })
            ->where(function ($q) use ($program) {
                $q->where(function ($pq) use ($program) {
                    $pq->where('target_type', 'program')
                        ->where('program_id', $program->id);
                })->orWhere(function ($dq) use ($program) {
                    $dq->where('target_type', 'dept')
                        ->where('department_id', $program->department_id)
                        ->whereNull('program_id');
                })->orWhere(function ($lq) {
                    $lq->where('target_type', 'level')
                        ->where('level', 100)
                        ->whereNull('program_id')
                        ->whereNull('department_id');
                });
            })
            ->orderByRaw("CASE
                WHEN target_type = 'program' THEN 1
                WHEN target_type = 'dept' THEN 2
                WHEN target_type = 'level' THEN 3
                ELSE 4 END")
            ->orderBy('title')
            ->get();
    }

    /**
     * Admit an applicant. Issues admission fees invoice and makes admission letter available.
     */
    public function admit(Applicant $applicant, ?Invoice $selectedInvoice = null): void
    {
        DB::transaction(function () use ($applicant, $selectedInvoice) {
            $applicant->loadMissing(['program', 'applicationForm']);
            $applicant->update(['admission_status' => 'admitted']);

            if ($selectedInvoice !== null) {
                $this->assertRegistrationInvoiceValidForProgram(
                    $selectedInvoice,
                    (int) $applicant->institution_id,
                    $applicant->program,
                );
                $invoice = $selectedInvoice;
            } else {
                $invoice = $this->resolveAdmissionInvoice($applicant);
            }

            if (! $invoice) {
                throw new \Exception("No registration fee invoice template found for the applicant's program. Please link or publish an Invoice template before admitting applicants.");
            }

            StudentInvoice::updateOrCreate(
                [
                    'applicant_id' => $applicant->id,
                    'invoice_id' => $invoice->id,
                ],
                [
                    'institution_id' => $applicant->institution_id,
                    'total_amount' => $invoice->total_amount,
                    'balance' => $invoice->total_amount,
                    'status' => 'pending',
                ]
            );
        });

        // Notify the applicant (queued)
        $applicant->notify(new AdmissionDecisionNotification($applicant, 'admitted'));
    }

    /**
     * Change an applicant's selected program at any time before enrollment, reconciling their invoice when admitted.
     *
     * @return array{
     *     applicant: Applicant,
     *     old_program_id: int,
     *     new_program_id: int,
     *     invoice_action: string,
     *     old_invoice_id: ?int,
     *     new_invoice_id: ?int
     * }
     */
    public function changeProgram(
        Applicant $applicant,
        Program $newProgram,
        bool $reconcileInvoice = true,
        ?string $reason = null,
        bool $notifyApplicant = false,
        ?Invoice $selectedInvoice = null,
    ): array {
        $result = DB::transaction(function () use ($applicant, $newProgram, $reconcileInvoice, $selectedInvoice): array {
            $lockedApplicant = Applicant::query()
                ->with(['program', 'applicationForm.invoice'])
                ->lockForUpdate()
                ->findOrFail($applicant->id);

            $normalizedEmail = strtolower(trim((string) $lockedApplicant->email));
            $hasStudentRecord = $normalizedEmail !== ''
                && Student::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists();

            if ($lockedApplicant->enrolled_at !== null || $hasStudentRecord) {
                throw new \DomainException('Cannot change program after the applicant has been enrolled as a student.');
            }

            if ((int) $newProgram->institution_id !== (int) $lockedApplicant->institution_id) {
                throw new \DomainException('The selected program does not belong to this institution.');
            }

            if ($newProgram->status !== 'active') {
                throw new \DomainException('The selected program is not active.');
            }

            $oldProgramId = (int) $lockedApplicant->program_id;
            $oldProgramName = $lockedApplicant->program?->name ?? "Program #{$oldProgramId}";

            if ($oldProgramId === (int) $newProgram->id) {
                return [
                    'applicant' => $lockedApplicant,
                    'old_program_id' => $oldProgramId,
                    'old_program_name' => $oldProgramName,
                    'new_program_id' => (int) $newProgram->id,
                    'new_program_name' => $newProgram->name,
                    'invoice_action' => 'no_change',
                    'old_invoice_id' => null,
                    'new_invoice_id' => null,
                ];
            }

            $lockedApplicant->update([
                'program_id' => $newProgram->id,
            ]);
            $lockedApplicant->setRelation('program', $newProgram);

            $invoiceAction = 'not_applicable';
            $oldInvoiceId = null;
            $newInvoiceId = null;

            if ($lockedApplicant->admission_status === 'admitted') {
                $existingInvoice = $lockedApplicant->studentInvoices()
                    ->where('status', '!=', 'cancelled')
                    ->lockForUpdate()
                    ->latest()
                    ->first();

                $oldInvoiceId = $existingInvoice?->invoice_id ? (int) $existingInvoice->invoice_id : null;

                if ($selectedInvoice !== null) {
                    $this->assertRegistrationInvoiceValidForProgram(
                        $selectedInvoice,
                        (int) $lockedApplicant->institution_id,
                        $newProgram,
                    );
                    $targetInvoice = $selectedInvoice;
                } else {
                    $targetInvoice = $this->resolveAdmissionInvoice($lockedApplicant);
                }

                if (! $reconcileInvoice) {
                    $invoiceAction = 'skipped';
                    $newInvoiceId = $oldInvoiceId;
                } elseif (! $existingInvoice) {
                    if ($targetInvoice) {
                        StudentInvoice::create([
                            'applicant_id' => $lockedApplicant->id,
                            'invoice_id' => $targetInvoice->id,
                            'institution_id' => $lockedApplicant->institution_id,
                            'total_amount' => $targetInvoice->total_amount,
                            'amount_paid' => 0,
                            'balance' => $targetInvoice->total_amount,
                            'status' => 'pending',
                        ]);
                        $invoiceAction = 'created';
                        $newInvoiceId = (int) $targetInvoice->id;
                    } else {
                        $invoiceAction = 'unchanged';
                    }
                } elseif (! $targetInvoice || (int) $existingInvoice->invoice_id === (int) $targetInvoice->id) {
                    $invoiceAction = 'unchanged';
                    $newInvoiceId = $oldInvoiceId;
                } else {
                    if ($existingInvoice->payments()->where('status', 'pending')->exists()) {
                        throw new \DomainException(
                            'Cannot switch registration invoice while a pending payment exists. Please approve, reject, or cancel the pending payment first.'
                        );
                    }

                    $amountPaid = round((float) $existingInvoice->amount_paid, 2);
                    $newTotal = round((float) $targetInvoice->total_amount, 2);
                    $hasSettledOrPendingPayments = $existingInvoice->payments()->whereIn('status', ['pending', 'success'])->exists();

                    if ($amountPaid <= 0.0 && ! $hasSettledOrPendingPayments) {
                        $existingInvoice->update([
                            'invoice_id' => $targetInvoice->id,
                            'total_amount' => $newTotal,
                            'amount_paid' => 0,
                            'balance' => $newTotal,
                            'status' => 'pending',
                        ]);
                        $invoiceAction = 'updated_unpaid';
                        $newInvoiceId = (int) $targetInvoice->id;
                    } elseif ($amountPaid <= $newTotal) {
                        $newBalance = max(0.0, round($newTotal - $amountPaid, 2));
                        $existingInvoice->update([
                            'invoice_id' => $targetInvoice->id,
                            'total_amount' => $newTotal,
                            'balance' => $newBalance,
                            'status' => $newBalance <= 0.0 ? 'paid' : 'partial',
                        ]);
                        $invoiceAction = 'recalculated_with_payments';
                        $newInvoiceId = (int) $targetInvoice->id;
                    } else {
                        throw new \DomainException(
                            "Paid amount exceeds the target program's invoice total. Please resolve the overpayment before switching to a lower-fee invoice."
                        );
                    }
                }
            }

            return [
                'applicant' => $lockedApplicant->fresh(['institution', 'program', 'applicationForm']),
                'old_program_id' => $oldProgramId,
                'old_program_name' => $oldProgramName,
                'new_program_id' => (int) $newProgram->id,
                'new_program_name' => $newProgram->name,
                'invoice_action' => $invoiceAction,
                'old_invoice_id' => $oldInvoiceId,
                'new_invoice_id' => $newInvoiceId,
            ];
        });

        if ($result['invoice_action'] !== 'no_change') {
            $updatedApplicant = $result['applicant'];

            ActivityLogger::log(
                action: 'program_changed',
                module: 'Admissions',
                description: "Changed program for {$updatedApplicant->full_name} ({$updatedApplicant->application_number}) from {$result['old_program_name']} to {$result['new_program_name']}",
                subject: $updatedApplicant,
                subjectLabel: $updatedApplicant->application_number,
                properties: [
                    'old_program_id' => $result['old_program_id'],
                    'old_program_name' => $result['old_program_name'],
                    'new_program_id' => $result['new_program_id'],
                    'new_program_name' => $result['new_program_name'],
                    'admission_status' => $updatedApplicant->admission_status,
                    'invoice_action' => $result['invoice_action'],
                    'old_invoice_id' => $result['old_invoice_id'],
                    'new_invoice_id' => $result['new_invoice_id'],
                    'reason' => $reason ? trim($reason) : null,
                ],
                institutionId: (int) $updatedApplicant->institution_id,
            );

            if ($notifyApplicant && $updatedApplicant->admission_status === 'admitted') {
                try {
                    $updatedApplicant->notify(new AdmissionDecisionNotification($updatedApplicant, 'admitted'));
                } catch (\Throwable $e) {
                    Log::warning('Failed to notify applicant after program change.', [
                        'applicant_id' => $updatedApplicant->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return [
            'applicant' => $result['applicant'],
            'old_program_id' => $result['old_program_id'],
            'new_program_id' => $result['new_program_id'],
            'invoice_action' => $result['invoice_action'],
            'old_invoice_id' => $result['old_invoice_id'],
            'new_invoice_id' => $result['new_invoice_id'],
        ];
    }

    /**
     * Safely delete an eligible admission application while preserving any enrolled student's financial records.
     *
     * @throws \DomainException
     */
    public function deleteApplicant(Applicant $applicant): void
    {
        $snapshot = DB::transaction(function () use ($applicant): array {
            $lockedApplicant = Applicant::query()
                ->with(['program'])
                ->lockForUpdate()
                ->findOrFail($applicant->id);

            $isEnrolled = $lockedApplicant->enrolled_at !== null;

            if ($isEnrolled) {
                $normalizedEmail = strtolower(trim((string) $lockedApplicant->email));
                $hasStudent = $normalizedEmail !== ''
                    && Student::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists();

                if (! $hasStudent) {
                    throw new \DomainException(
                        'Cannot delete this enrolled application because no matching student record was found.'
                    );
                }

                // Detach student-linked invoices and payments before deleting the applicant so cascadeOnDelete never wipes student financial history
                $lockedApplicant->studentInvoices()
                    ->whereNotNull('student_id')
                    ->update(['applicant_id' => null]);

                Payment::query()
                    ->where('applicant_id', $lockedApplicant->id)
                    ->whereNotNull('student_invoice_id')
                    ->update(['applicant_id' => null]);

                $hasUnlinkedPaidInvoice = $lockedApplicant->studentInvoices()
                    ->whereNull('student_id')
                    ->whereHas('payments', fn ($q) => $q->whereIn('status', ['pending', 'success']))
                    ->exists();

                if ($hasUnlinkedPaidInvoice) {
                    throw new \DomainException(
                        'Cannot delete this application because it still has unlinked registration invoice payments.'
                    );
                }
            } else {
                if (in_array($lockedApplicant->admission_status, ['under_review', 'admitted'], true)) {
                    throw new \DomainException(
                        'Cannot delete an active application that is under review or admitted. Reject the application first, or complete enrollment before deleting.'
                    );
                }

                $hasRegistrationPayments = $lockedApplicant->studentInvoices()
                    ->whereHas('payments', fn ($q) => $q->whereIn('status', ['pending', 'success']))
                    ->exists();

                if ($hasRegistrationPayments) {
                    throw new \DomainException(
                        'Cannot delete this application because registration fee payments exist on its invoice.'
                    );
                }

                if ($lockedApplicant->admission_status === 'pending' && $lockedApplicant->payment_status === 'paid') {
                    throw new \DomainException(
                        'Cannot delete a paid application awaiting credential submission. Review or reject it first.'
                    );
                }
            }

            $info = [
                'id' => $lockedApplicant->id,
                'institution_id' => (int) $lockedApplicant->institution_id,
                'application_number' => $lockedApplicant->application_number,
                'full_name' => $lockedApplicant->full_name,
                'admission_status' => $lockedApplicant->admission_status,
                'was_enrolled' => $isEnrolled,
            ];

            $lockedApplicant->delete();

            return $info;
        });

        ActivityLogger::log(
            action: 'deleted',
            module: 'Admissions',
            description: "Deleted application {$snapshot['application_number']} ({$snapshot['full_name']})",
            subjectLabel: $snapshot['application_number'],
            properties: $snapshot,
            institutionId: $snapshot['institution_id'],
        );
    }

    /**
     * Reject an applicant.
     */
    public function reject(Applicant $applicant, ?string $reason = null): void
    {
        $applicant->update(['admission_status' => 'rejected']);

        // Notify the applicant
        $applicant->notify(new AdmissionDecisionNotification($applicant, 'rejected', $reason));
    }

    /**
     * Enroll an admitted applicant into the system as a fully registered student.
     *
     * @throws \Exception
     */
    public function enrollApplicant(Applicant $applicant): ?Student
    {
        if ($applicant->admission_status !== 'admitted') {
            throw new \Exception('Only admitted applicants can be enrolled.');
        }

        if ($applicant->enrolled_at) {
            // Already enrolled
            return Student::whereRaw('LOWER(email) = ?', [strtolower(trim((string) $applicant->email))])->first();
        }

        try {
            return DB::transaction(function () use ($applicant) {
                // Parse full name to first and last name (simple split)
                $nameParts = explode(' ', trim($applicant->full_name), 2);
                $firstName = $nameParts[0];
                $lastName = $nameParts[1] ?? '';

                $credentials = $applicant->credential;
                $photoPath = $this->persistApplicantPhotoForStudent($applicant);

                // Create the student profile
                $student = Student::create([
                    'institution_id' => $applicant->institution_id,
                    'program_id' => $applicant->program_id,
                    // matric_number is automatically generated by the Student model's booted event
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => strtolower(trim((string) $applicant->email)),
                    'phone' => $applicant->phone,
                    'photo_path' => $photoPath,
                    'admission_year' => $applicant->applicationForm->academicSession->name ? (int) explode('/', $applicant->applicationForm->academicSession->name)[0] : date('Y'),
                    'entry_level' => $applicant->applicationForm->category === 'retrainee' ? 200 : 100,
                    'status' => 'active',
                    // Map credentials if available
                    'sitting_1_exam_type' => $credentials?->sitting_1_exam_type,
                    'sitting_1_exam_number' => $credentials?->sitting_1_exam_number,
                    'sitting_1_exam_year' => $credentials?->sitting_1_exam_year,
                    'sitting_2_exam_type' => $credentials?->sitting_2_exam_type,
                    'sitting_2_exam_number' => $credentials?->sitting_2_exam_number,
                    'sitting_2_exam_year' => $credentials?->sitting_2_exam_year,
                    'subject_english' => $credentials?->subject_english,
                    'subject_mathematics' => $credentials?->subject_mathematics,
                    'subject_biology' => $credentials?->subject_biology,
                    'subject_chemistry' => $credentials?->subject_chemistry,
                    'subject_physics' => $credentials?->subject_physics,
                ]);

                // Update applicant to mark as enrolled
                $applicant->update(['enrolled_at' => now()]);

                // Link existing applicant invoices to the new student record
                $applicant->studentInvoices()->update(['student_id' => $student->id]);

                Log::info("Applicant {$applicant->application_number} successfully enrolled as Student {$student->matric_number}");

                return $student;
            });
        } catch (\Exception $e) {
            Log::error("Failed to enroll applicant {$applicant->application_number}: ".$e->getMessage());
            throw $e;
        }
    }

    /**
     * Decode an applicant's Base64 data URI photo and store it on the public disk for the enrolled Student.
     */
    private function persistApplicantPhotoForStudent(Applicant $applicant): ?string
    {
        if (! is_string($applicant->photo) || $applicant->photo === '') {
            return null;
        }

        if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/=\r\n]+)$/', trim($applicant->photo), $matches) !== 1) {
            return null;
        }

        $bytes = base64_decode($matches[2], true);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $extension = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
        $path = 'students/photos/applicant-'.$applicant->id.'-'.Str::lower(Str::random(10)).'.'.$extension;

        try {
            Storage::disk('public')->put($path, $bytes);

            return $path;
        } catch (\Throwable $e) {
            Log::warning("Failed to transfer applicant photo for {$applicant->application_number}: ".$e->getMessage());

            return null;
        }
    }

    private function assertRegistrationInvoiceValidForProgram(Invoice $invoice, int $institutionId, ?Program $program): void
    {
        if ((int) $invoice->institution_id !== $institutionId) {
            throw new \DomainException('The selected registration invoice does not belong to this institution.');
        }

        if (! in_array($invoice->category, [Invoice::CATEGORY_REGISTRATION, Invoice::CATEGORY_ADMISSION], true)) {
            throw new \DomainException('The selected invoice is not a registration or admission fee invoice.');
        }

        if (! $this->isInvoiceCompatibleWithProgram($invoice, $program)) {
            throw new \DomainException('The selected registration invoice is not published or not compatible with the selected program.');
        }
    }

    private function isInvoiceCompatibleWithProgram(?Invoice $invoice, ?Program $program): bool
    {
        if (! $invoice || $invoice->status !== 'published') {
            return false;
        }

        if ($invoice->program_id !== null && (! $program || (int) $invoice->program_id !== (int) $program->id)) {
            return false;
        }

        if ($invoice->department_id !== null && (! $program || (int) $invoice->department_id !== (int) $program->department_id)) {
            return false;
        }

        return true;
    }
}
