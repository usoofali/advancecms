@php
    /** @var \App\Models\Payment $payment */
    $payer = $payment->studentInvoice?->student ?? $payment->studentInvoice?->applicant;
    $payerName = $payer?->full_name ?? 'Valued Payer';
    $isApplicantOnly = ! $payment->studentInvoice?->student && $payment->studentInvoice?->applicant;
    $resolvedInstitutionName = $institutionName
        ?? $payment->studentInvoice?->applicant?->applicationForm?->institution?->name
        ?? $payment->studentInvoice?->applicant?->institution?->name
        ?? $payment->studentInvoice?->student?->institution?->name
        ?? $payment->institution?->name
        ?? config('app.name');
@endphp
<x-mail::message :brand-name="$resolvedInstitutionName" :institution="$institution ?? null">
# Payment Approved

Dear {{ $payerName }},

Your payment record has been verified and approved by the Bursary department.

**Payment Details:**
- **Invoice:** {{ $payment->studentInvoice?->invoice?->title ?? 'Registration Invoice' }}
- **Amount Paid:** ₦{{ number_format($payment->amount_paid, 2) }}
- **Reference:** {{ $payment->reference }}
- **Date:** {{ $payment->created_at->format('M d, Y') }}

@if($payment->receipt)
**Receipt Number:** {{ $payment->receipt->receipt_number }}

@if($isApplicantOnly)
<x-mail::button :url="route('applicant.portal', ['application_number' => $payment->studentInvoice->applicant->application_number])">
Open Applicant Portal
</x-mail::button>
@else
<x-mail::button :url="route('cms.invoices.receipt.print', $payment->receipt->receipt_number)">
View Official Receipt
</x-mail::button>
@endif
@endif

@if($isApplicantOnly)
You can also track your admission fee balance and enrollment status on your applicant portal.
@else
You can also view your payment history and balance on the student portal.
@endif

Thanks,<br>
{{ $resolvedInstitutionName }} Bursary
</x-mail::message>
