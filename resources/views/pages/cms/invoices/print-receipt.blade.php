<?php

use App\Models\Receipt;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.guest')] #[Title('Print Official Receipt')] class extends Component {
    public Receipt $receipt;

    public function mount(Receipt $receipt)
    {
        $this->receipt = $receipt->load([
            'payment.studentInvoice.student.program',
            'payment.studentInvoice.applicant.program',
            'payment.studentInvoice.invoice.academicSession',
            'payment.studentInvoice.invoice.bankAccount',
            'institution',
        ]);
    }
};
?>

@php
    $receiptStudent = $receipt->payment?->studentInvoice?->student;
    $receiptApplicant = $receipt->payment?->studentInvoice?->applicant;
    $printFilename = \App\Support\PrintFilename::make([
        'Receipt',
        $receipt->receipt_number,
        $receiptStudent?->matric_number ?? $receiptApplicant?->application_number,
        $receiptStudent?->full_name ?? $receiptApplicant?->full_name,
    ], 'Official-Receipt');
@endphp

<div class="p-4 bg-white text-zinc-900 min-h-screen print:p-0 print:min-h-0 print:h-auto" data-print-title="{{ $printFilename }}" data-print-title-immediate>
    <div class="max-w-3xl mx-auto border-2 border-zinc-200 p-6 rounded-lg shadow-sm">
        <div class="flex flex-col items-center mb-4 border-b-2 border-black pb-4">
            @if($receipt->institution?->logo_url)
                <img src="{{ $receipt->institution->logo_url }}" alt="{{ $receipt->institution->name }} Logo"
                    class="h-16 mb-2 object-contain">
            @endif
            <h1 class="text-2xl font-bold uppercase">{{ $receipt->institution->name ?? config('app.name') }}</h1>
            @if($receipt->institution?->meta)
                {!! $receipt->institution->meta !!}
            @endif
            <p class="text-[10px] text-zinc-600 uppercase text-center max-w-md leading-relaxed">
                {{ $receipt->institution->address }}
            </p>
            <p class="text-[10px] text-zinc-600 uppercase font-bold mt-1">
                @if($receipt->institution->email) EMAIL: {{ $receipt->institution->email }} @endif
                @if($receipt->institution->phone) | TEL: {{ $receipt->institution->phone }} @endif
            </p>
            <h2 class="text-xl font-bold uppercase tracking-widest mt-4">Official Payment Receipt</h2>
            <div class="mt-4 flex justify-between w-full text-sm font-bold border-t border-zinc-100 pt-2">
                <span class="text-zinc-600 uppercase">Receipt No: <span
                        class="text-black">{{ $receipt->receipt_number }}</span></span>
                <span class="text-zinc-600 uppercase">Date: <span
                        class="text-black">{{ $receipt->issued_at->format('d/m/Y') }}</span></span>
            </div>
        </div>

        @php
            $studentInvoice = $receipt->payment?->studentInvoice;
            $student = $studentInvoice?->student;
            $applicant = $studentInvoice?->applicant;
            $payerName = $student?->full_name ?? $applicant?->full_name ?? 'N/A';
            $payerIdentifierLabel = $student ? 'Matric Number:' : 'Application No:';
            $payerIdentifier = $student?->matric_number ?? $applicant?->application_number ?? 'N/A';
            $programName = $student?->program?->name ?? $applicant?->program?->name ?? 'N/A';
            $levelLabel = $student
                ? (($studentInvoice?->invoice?->academicSession ? $student->currentLevel($studentInvoice->invoice->academicSession) : $student->entry_level).' LEVEL')
                : 'ADMISSION APPLICANT';
            $paymentTypeLabel = ucfirst($receipt->payment?->payment_type ?? 'manual');
        @endphp

        <div class="grid grid-cols-1 gap-1 mb-4">
            <div class="space-y-1">
                <div class="flex border-b border-zinc-100 pb-1">
                    <span class="w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight">Received
                        From:</span>
                    <span
                        class="flex-1 uppercase font-bold text-base">{{ $payerName }}</span>
                </div>
                <div class="flex border-b border-zinc-100 pb-1">
                    <span class="w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight">{{ $payerIdentifierLabel }}</span>
                    <span
                        class="flex-1 uppercase font-mono font-bold text-sm">{{ $payerIdentifier }}</span>
                </div>
                <div class="flex border-b border-zinc-100 pb-1">
                    <span class="w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight">Program:</span>
                    <span
                        class="flex-1 uppercase font-semibold text-sm">{{ $programName }}</span>
                </div>
                <div class="flex border-b border-zinc-100 pb-1">
                    <span class="w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight">Level:</span>
                    <span
                        class="flex-1 uppercase font-bold text-sm">{{ $levelLabel }}</span>
                </div>
                <div class="flex border-b border-zinc-100 pb-1">
                    <span class="w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight">Payment For:</span>
                    <span
                        class="flex-1 uppercase font-semibold text-zinc-800 text-sm">{{ $receipt->payment?->studentInvoice?->invoice?->title }}</span>
                </div>
                <div class="flex border-b border-zinc-100 pb-1">
                    <span class="w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight">Amount Paid:</span>
                    <span
                        class="flex-1 text-xl font-black italic">₦{{ number_format($receipt->payment?->amount_paid, 2) }}</span>
                </div>
                <div class="flex border-b border-zinc-100 pb-1">
                    <span class="w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight">Payment
                        Method:</span>
                    <span
                        class="flex-1 uppercase font-semibold text-zinc-700 text-xs">{{ str_replace('_', ' ', ucfirst($receipt->payment?->payment_method)) }}
                        ({{ $paymentTypeLabel }})</span>
                </div>
                <div class="flex border-b border-zinc-100 pb-1">
                    <span class="w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight">Reference:</span>
                    <span
                        class="flex-1 font-mono text-zinc-700 uppercase text-xs">{{ $receipt->payment?->reference }}</span>
                </div>
                @if($receipt->payment?->studentInvoice?->invoice?->hasBankDetails())
                    <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 border-b border-zinc-100 py-1.5 px-1 bg-zinc-50">
                        <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Paid To:</span>
                        <span class="flex-1 text-xs font-semibold break-words">
                            {{ $receipt->payment->studentInvoice->invoice->resolvedBankName() }} |
                            {{ $receipt->payment->studentInvoice->invoice->resolvedAccountName() }} |
                            <span class="font-mono break-all">{{ $receipt->payment->studentInvoice->invoice->resolvedAccountNumber() }}</span>
                        </span>
                    </div>
                @endif
            </div>
        </div>

        <div class="mt-6 pt-4 text-center border-t border-zinc-100">
            <p class="text-xs text-zinc-500 italic mb-4">This is an electronically generated receipt. No physical
                signature is required.</p>

            <div class="flex flex-col sm:flex-row print:flex-row justify-between items-center sm:items-end print:items-end gap-6 sm:gap-4 px-2 sm:px-4">
                <div class="text-center">
                    <div class="w-32 border-b border-black mb-1 italic text-xs">Digitally Signed</div>
                    <span class="text-[10px] text-zinc-400 uppercase tracking-tighter">Bursar / Accountant</span>
                </div>

                <div class="flex flex-col items-center">
                    @php
                        $qrData = "Receipt: {$receipt->receipt_number}\n"
                            . ($student ? "Student: {$payerIdentifier}\n" : "Applicant: {$payerIdentifier}\n")
                            . "Amount: ₦" . number_format($receipt->payment?->amount_paid ?? 0, 2) . "\n"
                            . "Date: " . ($receipt->issued_at?->format('Y-m-d') ?? '');
                    @endphp
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data={{ urlencode($qrData) }}"
                        alt="Verification QR Code" class="size-20 border border-zinc-100 p-1 bg-white">
                    <span class="text-[9px] text-zinc-400 uppercase tracking-tighter mt-1">Scan to Verify</span>
                </div>

                <div class="text-right">
                    <div class="text-[10px] text-zinc-400 uppercase tracking-tighter">Issue Timestamp</div>
                    <div class="text-xs font-mono">{{ $receipt->issued_at->format('Y-m-d H:i:s') }}</div>
                </div>
            </div>
        </div>
    </div>

    <style>
        @media print {
            *, *::before, *::after {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }

            .no-print {
                display: none !important;
            }

            body {
                padding: 0;
                margin: 0;
                background-color: white !important;
                background-image: none !important;
                color: black !important;
            }

            .min-h-screen {
                min-height: 0;
            }

            .max-w-3xl {
                max-width: 100%;
                border: none;
                box-shadow: none;
                margin: 0;
                padding: 0;
            }

            @page {
                margin: 1cm;
            }
        }
    </style>

    <div class="mt-8 sm:mt-10 no-print flex flex-col sm:flex-row justify-center gap-3 max-w-3xl mx-auto">
        <flux:button variant="primary" icon="printer" class="w-full sm:w-auto justify-center" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})">Print Official Receipt</flux:button>
        <flux:button variant="ghost" class="w-full sm:w-auto justify-center" onclick="window.history.back()">Go Back</flux:button>
    </div>
</div>