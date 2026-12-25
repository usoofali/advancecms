<?php

namespace App\Services;

use App\Models\AdmissionPin;
use App\Models\AdmissionPinBatch;
use App\Models\Applicant;
use App\Models\ApplicationForm;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\User;
use App\Notifications\ApplicationSubmittedNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AdmissionPinService
{
    private const PIN_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Generate a new batch of general (or optionally scoped) admission PINs.
     */
    public function generateBatch(
        Institution $institution,
        int $quantity,
        string $title,
        ?int $academicSessionId = null,
        ?int $applicationFormId = null,
        ?string $prefix = null,
        ?CarbonInterface $expiresAt = null,
        ?string $notes = null,
        ?User $createdBy = null,
    ): AdmissionPinBatch {
        if ($quantity < 1 || $quantity > 500) {
            throw new \InvalidArgumentException('Quantity must be between 1 and 500 PINs per batch.');
        }

        $cleanTitle = trim($title);
        if ($cleanTitle === '') {
            throw new \InvalidArgumentException('Batch title is required.');
        }

        $cleanPrefix = $this->sanitizePrefix($prefix);

        if ($applicationFormId !== null) {
            $form = ApplicationForm::find($applicationFormId);
            if (! $form || (int) $form->institution_id !== (int) $institution->id) {
                throw new \InvalidArgumentException('Selected application form does not belong to this institution.');
            }
        }

        $batch = DB::transaction(function () use (
            $institution,
            $quantity,
            $cleanTitle,
            $academicSessionId,
            $applicationFormId,
            $cleanPrefix,
            $expiresAt,
            $notes,
            $createdBy,
        ): AdmissionPinBatch {
            do {
                $batchCode = 'PINB-'.date('Y').'-'.strtoupper(Str::random(6));
            } while (AdmissionPinBatch::query()->where('batch_code', $batchCode)->exists());

            $batch = AdmissionPinBatch::create([
                'institution_id' => $institution->id,
                'academic_session_id' => $academicSessionId,
                'application_form_id' => $applicationFormId,
                'batch_code' => $batchCode,
                'title' => $cleanTitle,
                'prefix' => $cleanPrefix,
                'quantity' => $quantity,
                'expires_at' => $expiresAt,
                'notes' => $notes ? trim($notes) : null,
                'created_by' => $createdBy?->id,
            ]);

            $instTag = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) ($institution->acronym ?: 'ADM')));
            $instTag = substr($instTag ?: 'ADM', 0, 6);
            $year = date('Y');
            $serialPrefix = "PIN-{$instTag}-{$year}-";

            $latestSerial = AdmissionPin::query()
                ->where('serial_number', 'like', $serialPrefix.'%')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('serial_number');

            $sequence = 0;
            if (is_string($latestSerial) && preg_match('/(\d+)$/', $latestSerial, $matches) === 1) {
                $sequence = (int) $matches[1];
            }

            $now = now();
            $usedCodes = [];
            $rows = [];

            for ($i = 0; $i < $quantity; $i++) {
                $sequence++;

                do {
                    $serialNumber = sprintf('%s%05d', $serialPrefix, $sequence);
                    if (AdmissionPin::query()->where('serial_number', $serialNumber)->exists()) {
                        $sequence++;
                        $serialNumber = null;
                    }
                } while ($serialNumber === null);

                do {
                    $pinCode = ($cleanPrefix ?? '').$this->generateRandomToken(12);
                } while (
                    isset($usedCodes[$pinCode])
                    || AdmissionPin::query()->where('pin_code', $pinCode)->exists()
                );

                $usedCodes[$pinCode] = true;

                $rows[] = [
                    'admission_pin_batch_id' => $batch->id,
                    'institution_id' => $institution->id,
                    'academic_session_id' => $academicSessionId,
                    'application_form_id' => $applicationFormId,
                    'serial_number' => $serialNumber,
                    'pin_code' => $pinCode,
                    'status' => AdmissionPin::STATUS_ACTIVE,
                    'expires_at' => $expiresAt,
                    'print_count' => 0,
                    'created_by' => $createdBy?->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 100) as $chunk) {
                AdmissionPin::insert($chunk);
            }

            return $batch;
        });

        ActivityLogger::log(
            action: 'created',
            module: 'Admission PINs',
            description: "Generated batch {$batch->batch_code} ({$batch->quantity} PINs): {$batch->title}",
            subject: $batch,
            subjectLabel: $batch->batch_code,
            properties: [
                'batch_id' => $batch->id,
                'quantity' => $batch->quantity,
                'academic_session_id' => $batch->academic_session_id,
                'application_form_id' => $batch->application_form_id,
                'prefix' => $batch->prefix,
            ],
            institutionId: (int) $institution->id,
        );

        return $batch;
    }

    /**
     * Void a single unused admission PIN.
     */
    public function voidPin(AdmissionPin $pin, ?User $voidedBy = null, ?string $reason = null): AdmissionPin
    {
        $updatedPin = DB::transaction(function () use ($pin, $voidedBy, $reason): AdmissionPin {
            $lockedPin = AdmissionPin::query()
                ->lockForUpdate()
                ->findOrFail($pin->id);

            if ($lockedPin->status === AdmissionPin::STATUS_USED || $lockedPin->used_at !== null || $lockedPin->applicant_id !== null) {
                throw new \DomainException('Cannot void a PIN that has already been redeemed.');
            }

            if ($lockedPin->status === AdmissionPin::STATUS_VOIDED) {
                return $lockedPin;
            }

            $lockedPin->update([
                'status' => AdmissionPin::STATUS_VOIDED,
                'voided_at' => now(),
                'voided_by' => $voidedBy?->id,
                'void_reason' => $reason ? trim($reason) : null,
            ]);

            return $lockedPin->fresh();
        });

        ActivityLogger::log(
            action: 'voided',
            module: 'Admission PINs',
            description: "Voided admission PIN {$updatedPin->serial_number}".($reason ? " ({$reason})" : ''),
            subject: $updatedPin,
            subjectLabel: $updatedPin->serial_number,
            properties: [
                'pin_id' => $updatedPin->id,
                'batch_id' => $updatedPin->admission_pin_batch_id,
                'reason' => $reason,
            ],
            institutionId: (int) $updatedPin->institution_id,
        );

        return $updatedPin;
    }

    /**
     * Void all remaining unused PINs in a batch.
     */
    public function voidUnusedBatchPins(AdmissionPinBatch $batch, ?User $voidedBy = null, ?string $reason = null): int
    {
        $voidedCount = DB::transaction(function () use ($batch, $voidedBy, $reason): int {
            $activePins = AdmissionPin::query()
                ->where('admission_pin_batch_id', $batch->id)
                ->where('status', AdmissionPin::STATUS_ACTIVE)
                ->whereNull('used_at')
                ->whereNull('applicant_id')
                ->lockForUpdate()
                ->get();

            if ($activePins->isEmpty()) {
                return 0;
            }

            return AdmissionPin::query()
                ->whereIn('id', $activePins->pluck('id'))
                ->update([
                    'status' => AdmissionPin::STATUS_VOIDED,
                    'voided_at' => now(),
                    'voided_by' => $voidedBy?->id,
                    'void_reason' => $reason ? trim($reason) : null,
                ]);
        });

        if ($voidedCount > 0) {
            ActivityLogger::log(
                action: 'voided',
                module: 'Admission PINs',
                description: "Voided {$voidedCount} unused PIN(s) in batch {$batch->batch_code}".($reason ? " ({$reason})" : ''),
                subject: $batch,
                subjectLabel: $batch->batch_code,
                properties: [
                    'batch_id' => $batch->id,
                    'voided_count' => $voidedCount,
                    'reason' => $reason,
                ],
                institutionId: (int) $batch->institution_id,
            );
        }

        return $voidedCount;
    }

    /**
     * Safely delete an admission PIN batch if no PINs have been redeemed and no printed PINs remain active.
     *
     * @throws \DomainException
     */
    public function deleteBatch(AdmissionPinBatch $batch): void
    {
        $snapshot = DB::transaction(function () use ($batch): array {
            $lockedBatch = AdmissionPinBatch::query()
                ->lockForUpdate()
                ->findOrFail($batch->id);

            $usedCount = AdmissionPin::query()
                ->where('admission_pin_batch_id', $lockedBatch->id)
                ->where(function ($q) {
                    $q->where('status', AdmissionPin::STATUS_USED)
                        ->orWhereNotNull('used_at')
                        ->orWhereNotNull('applicant_id');
                })
                ->lockForUpdate()
                ->count();

            if ($usedCount > 0) {
                throw new \DomainException(
                    "Cannot delete this batch because {$usedCount} PIN(s) have already been redeemed by applicants. Use 'Void Unused' instead to invalidate the remaining unused PINs while keeping redemption records."
                );
            }

            $printedActiveCount = AdmissionPin::query()
                ->where('admission_pin_batch_id', $lockedBatch->id)
                ->where('status', AdmissionPin::STATUS_ACTIVE)
                ->whereNotNull('printed_at')
                ->lockForUpdate()
                ->count();

            if ($printedActiveCount > 0) {
                throw new \DomainException(
                    "This batch has already been printed and still has {$printedActiveCount} active PIN(s). Void the unused PINs first so distributed cards are invalidated before deleting."
                );
            }

            $info = [
                'batch_id' => $lockedBatch->id,
                'batch_code' => $lockedBatch->batch_code,
                'title' => $lockedBatch->title,
                'quantity' => $lockedBatch->quantity,
                'institution_id' => (int) $lockedBatch->institution_id,
            ];

            $lockedBatch->delete();

            return $info;
        });

        ActivityLogger::log(
            action: 'deleted',
            module: 'Admission PINs',
            description: "Deleted admission PIN batch {$snapshot['batch_code']} ({$snapshot['title']})",
            subjectLabel: $snapshot['batch_code'],
            properties: $snapshot,
            institutionId: $snapshot['institution_id'],
        );
    }

    /**
     * Mark all PINs in a batch as printed and increment print count.
     */
    public function markBatchPrinted(AdmissionPinBatch $batch): int
    {
        $updated = DB::transaction(function () use ($batch): int {
            $now = now();

            return AdmissionPin::query()
                ->where('admission_pin_batch_id', $batch->id)
                ->update([
                    'printed_at' => $now,
                    'print_count' => DB::raw('print_count + 1'),
                ]);
        });

        ActivityLogger::log(
            action: 'printed',
            module: 'Admission PINs',
            description: "Marked batch {$batch->batch_code} ({$updated} PINs) as printed",
            subject: $batch,
            subjectLabel: $batch->batch_code,
            properties: [
                'batch_id' => $batch->id,
                'pin_count' => $updated,
            ],
            institutionId: (int) $batch->institution_id,
        );

        return $updated;
    }

    /**
     * Redeem a general admission PIN to create a paid Applicant and bypass the online payment gateway.
     *
     * @param  array{full_name: string, email: string, phone: string}  $applicantData
     * @return array{applicant: Applicant, pin: AdmissionPin, payment: Payment, receipt: Receipt}
     */
    public function redeemForNewApplication(
        string $rawPin,
        ApplicationForm $form,
        Program $program,
        array $applicantData,
    ): array {
        $normalizedPin = AdmissionPin::normalizeCode($rawPin);
        if ($normalizedPin === '') {
            throw new \DomainException('Please enter a valid admission PIN.');
        }

        $form->loadMissing('institution');

        if (! $form->is_active) {
            throw new \DomainException('This application form is no longer active.');
        }

        if (! $form->institution?->isAdmissionActive()) {
            throw new \DomainException('Admissions are currently closed for this institution.');
        }

        if ((int) $program->institution_id !== (int) $form->institution_id || $program->status !== 'active') {
            throw new \DomainException('The selected program is not available for this institution.');
        }

        if ($form->program_id !== null && (int) $form->program_id !== (int) $program->id) {
            throw new \DomainException('The selected program does not match this application form.');
        }

        $email = strtolower(trim($applicantData['email']));
        $fullName = trim($applicantData['full_name']);
        $phone = trim($applicantData['phone']);

        $result = DB::transaction(function () use ($normalizedPin, $form, $program, $email, $fullName, $phone): array {
            $pin = AdmissionPin::query()
                ->where('pin_code', $normalizedPin)
                ->lockForUpdate()
                ->first();

            $this->assertPinRedeemableForForm($pin, $form);

            $existingApplicant = Applicant::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->latest()
                ->first();

            if ($existingApplicant) {
                throw new \DomainException(
                    'An application already exists for this email (Ref: '.$existingApplicant->application_number.'). Please resume your application instead.'
                );
            }

            if (DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw new \DomainException(
                    'This email address is already registered as a system user. Please use a different email or contact the admissions office.'
                );
            }

            do {
                $applicationNumber = 'APP-'.date('Y').'-'.strtoupper(Str::random(6));
            } while (Applicant::query()->where('application_number', $applicationNumber)->exists());

            $pinReference = 'PIN-'.$pin->pin_code;

            $applicant = Applicant::create([
                'application_number' => $applicationNumber,
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone,
                'institution_id' => $form->institution_id,
                'program_id' => $program->id,
                'application_form_id' => $form->id,
                'payment_status' => 'paid',
                'admission_status' => 'pending',
                'gateway_reference' => $pinReference,
            ]);

            $payment = Payment::create([
                'institution_id' => $form->institution_id,
                'applicant_id' => $applicant->id,
                'amount_paid' => $form->amount,
                'payment_method' => 'cash',
                'payment_type' => 'manual',
                'reference' => $pinReference,
                'status' => 'success',
                'metadata' => [
                    'payment_source' => 'general_admission_pin',
                    'admission_pin_id' => $pin->id,
                    'serial_number' => $pin->serial_number,
                    'batch_id' => $pin->admission_pin_batch_id,
                ],
            ]);

            do {
                $receiptNumber = 'APP-REC-'.strtoupper(Str::random(10));
            } while (Receipt::query()->where('receipt_number', $receiptNumber)->exists());

            $receipt = Receipt::create([
                'institution_id' => $form->institution_id,
                'payment_id' => $payment->id,
                'receipt_number' => $receiptNumber,
                'issued_at' => now(),
            ]);

            $pin->update([
                'status' => AdmissionPin::STATUS_USED,
                'applicant_id' => $applicant->id,
                'application_form_id' => $form->id,
                'program_id' => $program->id,
                'used_at' => now(),
            ]);

            return [
                'applicant' => $applicant,
                'pin' => $pin->fresh(),
                'payment' => $payment,
                'receipt' => $receipt,
            ];
        });

        try {
            $result['applicant']->notify(new ApplicationSubmittedNotification($result['applicant']));
        } catch (\Throwable $e) {
            Log::warning('Failed to send application submitted notification after PIN redemption.', [
                'applicant_id' => $result['applicant']->id,
                'error' => $e->getMessage(),
            ]);
        }

        ActivityLogger::log(
            action: 'redeemed',
            module: 'Admission PINs',
            description: "Admission PIN {$result['pin']->serial_number} redeemed by {$result['applicant']->full_name} ({$result['applicant']->application_number})",
            subject: $result['pin'],
            subjectLabel: $result['pin']->serial_number,
            properties: [
                'pin_id' => $result['pin']->id,
                'applicant_id' => $result['applicant']->id,
                'application_number' => $result['applicant']->application_number,
                'program_id' => $program->id,
                'application_form_id' => $form->id,
            ],
            institutionId: (int) $form->institution_id,
        );

        return $result;
    }

    /**
     * Redeem a general admission PIN for an existing applicant whose application fee payment is still pending.
     *
     * @return array{applicant: Applicant, pin: AdmissionPin, payment: Payment, receipt: Receipt}
     */
    public function redeemForPendingApplicant(string $rawPin, Applicant $applicant): array
    {
        $normalizedPin = AdmissionPin::normalizeCode($rawPin);
        if ($normalizedPin === '') {
            throw new \DomainException('Please enter a valid admission PIN.');
        }

        $result = DB::transaction(function () use ($normalizedPin, $applicant): array {
            $lockedApplicant = Applicant::query()
                ->with(['applicationForm.institution', 'program'])
                ->lockForUpdate()
                ->findOrFail($applicant->id);

            if ($lockedApplicant->payment_status === 'paid') {
                throw new \DomainException('Application form payment has already been completed.');
            }

            $form = $lockedApplicant->applicationForm;
            if (! $form || ! $form->is_active) {
                throw new \DomainException('This application form is no longer active.');
            }

            if (! $form->institution?->isAdmissionActive()) {
                throw new \DomainException('Admissions are currently closed for this institution.');
            }

            $pin = AdmissionPin::query()
                ->where('pin_code', $normalizedPin)
                ->lockForUpdate()
                ->first();

            $this->assertPinRedeemableForForm($pin, $form);

            $pinReference = 'PIN-'.$pin->pin_code;

            $lockedApplicant->update([
                'payment_status' => 'paid',
                'gateway_reference' => $pinReference,
            ]);

            $payment = Payment::create([
                'institution_id' => $lockedApplicant->institution_id,
                'applicant_id' => $lockedApplicant->id,
                'amount_paid' => $form->amount,
                'payment_method' => 'cash',
                'payment_type' => 'manual',
                'reference' => $pinReference,
                'status' => 'success',
                'metadata' => [
                    'payment_source' => 'general_admission_pin',
                    'admission_pin_id' => $pin->id,
                    'serial_number' => $pin->serial_number,
                    'batch_id' => $pin->admission_pin_batch_id,
                ],
            ]);

            do {
                $receiptNumber = 'APP-REC-'.strtoupper(Str::random(10));
            } while (Receipt::query()->where('receipt_number', $receiptNumber)->exists());

            $receipt = Receipt::create([
                'institution_id' => $lockedApplicant->institution_id,
                'payment_id' => $payment->id,
                'receipt_number' => $receiptNumber,
                'issued_at' => now(),
            ]);

            $pin->update([
                'status' => AdmissionPin::STATUS_USED,
                'applicant_id' => $lockedApplicant->id,
                'application_form_id' => $form->id,
                'program_id' => $lockedApplicant->program_id,
                'used_at' => now(),
            ]);

            return [
                'applicant' => $lockedApplicant->fresh(),
                'pin' => $pin->fresh(),
                'payment' => $payment,
                'receipt' => $receipt,
            ];
        });

        ActivityLogger::log(
            action: 'redeemed',
            module: 'Admission PINs',
            description: "Admission PIN {$result['pin']->serial_number} redeemed on portal by {$result['applicant']->full_name} ({$result['applicant']->application_number})",
            subject: $result['pin'],
            subjectLabel: $result['pin']->serial_number,
            properties: [
                'pin_id' => $result['pin']->id,
                'applicant_id' => $result['applicant']->id,
                'application_number' => $result['applicant']->application_number,
                'program_id' => $result['applicant']->program_id,
                'application_form_id' => $result['applicant']->application_form_id,
            ],
            institutionId: (int) $result['applicant']->institution_id,
        );

        return $result;
    }

    private function assertPinRedeemableForForm(?AdmissionPin $pin, ApplicationForm $form): void
    {
        if (! $pin) {
            throw new \DomainException('Invalid admission PIN. Please check the code and try again.');
        }

        if ($pin->status === AdmissionPin::STATUS_USED || $pin->used_at !== null || $pin->applicant_id !== null) {
            throw new \DomainException('This admission PIN has already been used.');
        }

        if ($pin->status === AdmissionPin::STATUS_VOIDED) {
            throw new \DomainException('This admission PIN has been voided and can no longer be used.');
        }

        if ($pin->isExpired()) {
            throw new \DomainException('This admission PIN has expired.');
        }

        if ((int) $pin->institution_id !== (int) $form->institution_id) {
            throw new \DomainException('This admission PIN is not valid for the selected institution.');
        }

        if ($pin->academic_session_id !== null && (int) $pin->academic_session_id !== (int) $form->academic_session_id) {
            throw new \DomainException('This admission PIN is not valid for the selected academic session.');
        }

        if ($pin->application_form_id !== null && (int) $pin->application_form_id !== (int) $form->id) {
            throw new \DomainException('This admission PIN is restricted to a different application form.');
        }
    }

    private function sanitizePrefix(?string $prefix): ?string
    {
        if ($prefix === null) {
            return null;
        }

        $clean = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($prefix)));

        if ($clean === '') {
            return null;
        }

        return substr($clean, 0, 8);
    }

    private function generateRandomToken(int $length): string
    {
        $alphabet = self::PIN_ALPHABET;
        $maxIndex = strlen($alphabet) - 1;
        $token = '';

        for ($i = 0; $i < $length; $i++) {
            $token .= $alphabet[random_int(0, $maxIndex)];
        }

        return $token;
    }
}
