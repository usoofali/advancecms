@php
    /** @var \App\Models\Payment $payment */
    $payer = $payment->studentInvoice?->student ?? $payment->studentInvoice?->applicant;
    $payerName = $payer?->full_name ?? 'Valued Payer';
    $isApplicantOnly = ! $payment->studentInvoice?->student && $payment->studentInvoice?->applicant;
    $portalUrl = $isApplicantOnly
        ? route('applicant.portal', ['application_number' => $payment->studentInvoice->applicant->application_number])
        : route('cms.students.portal-invoices');
    $resolvedInstitutionName = $institutionName
        ?? $payment->studentInvoice?->applicant?->applicationForm?->institution?->name
        ?? $payment->studentInvoice?->applicant?->institution?->name
        ?? $payment->studentInvoice?->student?->institution?->name
        ?? $payment->institution?->name
        ?? config('app.name');
@endphp
<x-mail::message :brand-name="$resolvedInstitutionName" :institution="$institution ?? null">
# Payment Rejected

Dear {{ $payerName }},

We regret to inform you that your payment record has been rejected by the Bursary department.

**Payment Details:**
- **Invoice:** {{ $payment->studentInvoice?->invoice?->title ?? 'Registration Invoice' }}
- **Amount:** ₦{{ number_format($payment->amount_paid, 2) }}
- **Reference:** {{ $payment->reference }}
- **Date Submitted:** {{ $payment->created_at->format('M d, Y') }}

**Common reasons for rejection include:**
- Incorrect payment reference
- Non-matching amount between record and bank statement
- Unclear transfer/deposit details

@if($isApplicantOnly)
Please return to your applicant portal or contact the admissions/bursary office to review your payment details.
@else
Please log in to the student portal to edit your payment record with the correct details or submit a new one.
@endif

<x-mail::button :url="$portalUrl">
{{ $isApplicantOnly ? 'Open Applicant Portal' : 'View My Invoices' }}
</x-mail::button>

If you believe this is an error, please contact the Bursary department with your proof of payment.

Thanks,<br>
{{ $resolvedInstitutionName }} Bursary
</x-mail::message>
