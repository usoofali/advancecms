<?php

namespace App\Services;

use App\Mail\PaymentApproved;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\StudentInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class StudentPaymentService
{
    /**
     * Record a manual payment against a student invoice as either pending or immediately paid/approved.
     */
    public function recordPayment(
        StudentInvoice $studentInvoice,
        float $amount,
        string $paymentMethod,
        ?string $reference,
        bool $markAsPaid
    ): Payment {
        $lockedInvoice = null;

        $payment = DB::transaction(function () use ($studentInvoice, $amount, $paymentMethod, $reference, $markAsPaid, &$lockedInvoice): Payment {
            $lockedInvoice = StudentInvoice::query()
                ->with(['invoice', 'student', 'applicant'])
                ->lockForUpdate()
                ->findOrFail($studentInvoice->id);

            if ($lockedInvoice->isOrphan()) {
                throw new \InvalidArgumentException(__('Cannot record a payment for an orphaned invoice.'));
            }

            if ($lockedInvoice->status === 'cancelled') {
                throw new \InvalidArgumentException(__('Cannot record a payment for a cancelled invoice.'));
            }

            $remainingBalance = round((float) $lockedInvoice->balance, 2);
            if ($remainingBalance <= 0) {
                throw new \InvalidArgumentException(__('This invoice is already fully paid.'));
            }

            $normalizedAmount = round($amount, 2);
            if ($normalizedAmount <= 0) {
                throw new \InvalidArgumentException(__('Payment amount must be greater than zero.'));
            }

            if ($normalizedAmount > $remainingBalance) {
                throw new \InvalidArgumentException(
                    __('Payment amount cannot exceed the remaining balance of ₦').number_format($remainingBalance, 2).'.'
                );
            }

            $cleanReference = trim((string) $reference);
            if ($cleanReference === '') {
                do {
                    $cleanReference = 'MAN-'.strtoupper(Str::random(10));
                } while (Payment::query()->where('reference', $cleanReference)->exists());
            } elseif (Payment::query()->where('reference', $cleanReference)->exists()) {
                throw new \InvalidArgumentException(__('A payment with this reference already exists.'));
            }

            $payment = $lockedInvoice->payments()->create([
                'institution_id' => $lockedInvoice->institution_id,
                'applicant_id' => $lockedInvoice->applicant_id,
                'amount_paid' => $normalizedAmount,
                'payment_method' => $paymentMethod,
                'payment_type' => 'manual',
                'reference' => $cleanReference,
                'status' => $markAsPaid ? 'success' : 'pending',
            ]);

            if ($markAsPaid) {
                $newAmountPaid = round((float) $lockedInvoice->amount_paid + $normalizedAmount, 2);
                $newBalance = max(0.0, round((float) $lockedInvoice->total_amount - $newAmountPaid, 2));
                $newStatus = $newBalance <= 0 ? 'paid' : 'partial';

                $lockedInvoice->update([
                    'amount_paid' => $newAmountPaid,
                    'balance' => $newBalance,
                    'status' => $newStatus,
                ]);

                do {
                    $receiptNumber = 'REC-'.strtoupper(Str::random(10));
                } while (Receipt::query()->where('receipt_number', $receiptNumber)->exists());

                Receipt::create([
                    'institution_id' => $payment->institution_id,
                    'payment_id' => $payment->id,
                    'receipt_number' => $receiptNumber,
                    'issued_at' => now(),
                ]);
            }

            return $payment;
        });

        $recipientEmail = $lockedInvoice?->student?->email ?? $lockedInvoice?->applicant?->email;
        if ($markAsPaid && $recipientEmail) {
            $payment->load(['studentInvoice.student', 'studentInvoice.applicant', 'studentInvoice.invoice', 'receipt']);
            try {
                Mail::to($recipientEmail)->send(new PaymentApproved($payment));
            } catch (\Throwable $e) {
                Log::warning('Failed to send payment approved notification email.', [
                    'payment_id' => $payment->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $payerName = $lockedInvoice?->student?->full_name
            ?? $lockedInvoice?->applicant?->full_name
            ?? ($studentInvoice->student_id ? "Student #{$studentInvoice->student_id}" : "Applicant #{$studentInvoice->applicant_id}");
        $invoiceTitle = $lockedInvoice?->invoice?->title ?? "Invoice #{$studentInvoice->invoice_id}";

        ActivityLogger::log(
            action: $markAsPaid ? 'approved' : 'created',
            module: 'Payments',
            description: ($markAsPaid ? 'Recorded and verified' : 'Recorded pending').' payment of ₦'.number_format((float) $payment->amount_paid, 2)." for {$payerName} ({$invoiceTitle})",
            subject: $payment,
            subjectLabel: $payment->reference,
            institutionId: (int) ($lockedInvoice?->institution_id ?? $payment->institution_id)
        );

        return $payment;
    }
}
