<?php

namespace App\Mail;

use App\Models\Institution;
use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentRejected extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(public Payment $payment)
    {
        //
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $institutionName = $this->resolveInstitutionName();

        return new Envelope(
            from: new Address((string) config('mail.from.address'), $institutionName),
            subject: '['.$institutionName.'] Payment Rejected - #'.$this->payment->reference,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'emails.payments.rejected',
            with: [
                'institutionName' => $this->resolveInstitutionName(),
                'institution' => $this->resolveInstitution(),
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    private function resolveInstitution(): ?Institution
    {
        $this->payment->loadMissing([
            'institution',
            'studentInvoice.student.institution',
            'studentInvoice.applicant.applicationForm.institution',
            'studentInvoice.applicant.institution',
        ]);

        return $this->payment->studentInvoice?->applicant?->applicationForm?->institution
            ?? $this->payment->studentInvoice?->applicant?->institution
            ?? $this->payment->studentInvoice?->student?->institution
            ?? $this->payment->institution;
    }

    private function resolveInstitutionName(): string
    {
        return $this->resolveInstitution()?->name ?? config('app.name');
    }
}
