<?php

use App\Models\Receipt;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.guest')] #[Title('Print Application Receipt')] class extends Component {
    public Receipt $receipt;

    public function mount(Receipt $receipt)
    {
        $receipt->load(['payment.applicant.program', 'payment.applicant.institution', 'institution']);

        if (auth()->check() && auth()->user()->hasRole('Student') && auth()->user()->email !== ($receipt->payment?->applicant?->email ?? '')) {
            abort(403, 'Unauthorized. You can only view your own application receipt.');
        }

        $this->receipt = $receipt;
    }
};
?>

@php
    $appApplicant = $receipt->payment?->applicant;
    $printFilename = \App\Support\PrintFilename::make([
        'Application-Receipt',
        $receipt->receipt_number,
        $appApplicant?->application_number,
        $appApplicant?->full_name,
    ], 'Application-Receipt');
@endphp

<div class="min-h-screen pb-12 print:min-h-0 print:h-auto print:pb-0 print:bg-white print:p-0" data-print-title="{{ $printFilename }}" data-print-title-immediate>
    {{-- Screen Action Toolbar --}}
    <div class="no-print sticky top-0 z-30 mb-6 border-b border-zinc-200/80 dark:border-zinc-800/80 bg-white/90 dark:bg-zinc-950/90 backdrop-blur-md">
        <div class="max-w-3xl mx-auto px-4 py-3 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
            @if($receipt->payment?->applicant)
                <flux:button variant="ghost" icon="arrow-left"
                    href="{{ route('applicant.portal', $receipt->payment->applicant->application_number) }}"
                    class="w-full sm:w-auto justify-center">
                    {{ __('Back to Portal') }}
                </flux:button>
            @else
                <flux:button variant="ghost" icon="arrow-left" onclick="window.history.back()" class="w-full sm:w-auto justify-center">
                    {{ __('Go Back') }}
                </flux:button>
            @endif

            <flux:button variant="primary" icon="printer" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})" class="w-full sm:w-auto justify-center">
                {{ __('Print Receipt') }}
            </flux:button>
        </div>
    </div>

    <div class="px-3 sm:px-4 print:px-0">
        <div class="max-w-3xl mx-auto bg-white text-zinc-900 border border-zinc-200 border-t-4 border-t-accent p-5 sm:p-8 rounded-xl shadow-lg print:border-none print:border-t-0 print:shadow-none print:rounded-none print:p-0">
            <div class="flex flex-col items-center mb-4 border-b-2 border-black pb-4 text-center">
                @if($receipt->institution?->logo_url)
                    <img src="{{ $receipt->institution->logo_url }}" alt="{{ $receipt->institution->name }} Logo"
                        class="h-14 sm:h-16 mb-2 object-contain">
                @endif
                <h1 class="text-lg sm:text-2xl font-bold uppercase tracking-tight">{{ $receipt->institution->name ?? config('app.name') }}</h1>
                @if($receipt->institution?->meta)
                    {!! $receipt->institution->meta !!}
                @endif
                @if($receipt->institution?->address)
                    <p class="text-[10px] text-zinc-600 uppercase max-w-md leading-relaxed mt-0.5">
                        {{ $receipt->institution->address }}
                    </p>
                @endif
                <p class="text-[10px] text-zinc-600 uppercase font-bold mt-1">
                    @if($receipt->institution?->email) EMAIL: {{ $receipt->institution->email }} @endif
                    @if($receipt->institution?->phone) | TEL: {{ $receipt->institution->phone }} @endif
                </p>
                <span class="inline-block mt-3 px-3 py-1 rounded-full text-xs sm:text-sm font-bold uppercase tracking-widest bg-zinc-100 border border-zinc-200 text-zinc-800 print:bg-transparent print:border-0 print:p-0">
                    {{ __('Application Payment Receipt') }}
                </span>
                <div class="mt-4 flex flex-col sm:flex-row print:flex-row justify-between w-full text-xs sm:text-sm font-bold border-t border-zinc-100 pt-2.5 gap-1">
                    <span class="text-zinc-600 uppercase">Receipt No: <span class="text-black font-mono break-all">{{ $receipt->receipt_number }}</span></span>
                    <span class="text-zinc-600 uppercase">Date: <span class="text-black">{{ $receipt->issued_at?->format('d/m/Y') }}</span></span>
                </div>
            </div>

            <div class="mb-4 divide-y divide-zinc-100 text-sm">
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-2">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Received From:</span>
                    <span class="flex-1 uppercase font-bold text-sm sm:text-base break-words">{{ $receipt->payment?->applicant?->full_name }}</span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-2">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Application No:</span>
                    <span class="flex-1 uppercase font-mono font-bold text-sm break-all">{{ $receipt->payment?->applicant?->application_number }}</span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-2">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Program:</span>
                    <span class="flex-1 uppercase font-semibold text-sm break-words">{{ $receipt->payment?->applicant?->program?->name }}</span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-2">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Payment For:</span>
                    <span class="flex-1 uppercase font-semibold text-zinc-800 text-sm">Application Form Purchase</span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-2">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Amount Paid:</span>
                    <span class="flex-1 text-lg sm:text-xl font-black italic">₦{{ number_format($receipt->payment?->amount_paid ?? 0, 2) }}</span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-2">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Payment Method:</span>
                    @php
                        $isPinPayment = ($receipt->payment?->metadata['payment_source'] ?? null) === 'general_admission_pin';
                        $pinSerial = $receipt->payment?->metadata['serial_number'] ?? null;
                    @endphp
                    <span class="flex-1 uppercase font-semibold text-zinc-700 text-xs">
                        @if($isPinPayment)
                            CASH (ADMISSION PIN){{ $pinSerial ? " · {$pinSerial}" : '' }}
                        @else
                            {{ str_replace('_', ' ', strtoupper($receipt->payment?->payment_method ?? '')) }}
                        @endif
                    </span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-2">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Reference:</span>
                    <span class="flex-1 font-mono text-zinc-700 uppercase text-xs break-all">{{ $receipt->payment?->reference }}</span>
                </div>
            </div>

            <div class="mt-6 pt-4 text-center border-t border-zinc-100">
                <p class="text-xs text-zinc-500 italic mb-5">
                    This is an electronically generated receipt. No physical signature is required.
                </p>

                <div class="flex flex-col sm:flex-row print:flex-row justify-between items-center sm:items-end gap-6 sm:gap-4 px-2 sm:px-4">
                    <div class="text-center">
                        <div class="w-36 border-b border-black mb-1 italic text-xs pb-1">Digitally Signed</div>
                        <span class="text-[10px] text-zinc-500 uppercase tracking-tighter">Admissions Officer</span>
                    </div>

                    <div class="flex flex-col items-center">
                        @php
                            $appNumber = $receipt->payment?->applicant?->application_number ?? 'N/A';
                            $qrData = "Receipt: {$receipt->receipt_number}\n"
                                . "Applicant: {$appNumber}\n"
                                . "Amount: ₦" . number_format($receipt->payment?->amount_paid ?? 0, 2) . "\n"
                                . "Date: " . ($receipt->issued_at?->format('Y-m-d') ?? '');
                        @endphp
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data={{ urlencode($qrData) }}"
                            alt="Verification QR Code" class="size-20 border border-zinc-200 p-1 bg-white">
                        <span class="text-[9px] text-zinc-400 uppercase tracking-tighter mt-1">Scan to Verify</span>
                    </div>

                    <div class="text-center sm:text-right print:text-right">
                        <div class="text-[10px] text-zinc-400 uppercase tracking-tighter">Issue Timestamp</div>
                        <div class="text-xs font-mono">{{ $receipt->issued_at?->format('Y-m-d H:i:s') }}</div>
                    </div>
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

    <div class="mt-8 no-print flex flex-col sm:flex-row justify-center items-stretch sm:items-center gap-3 px-4">
        <flux:button variant="primary" icon="printer" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})" class="w-full sm:w-auto justify-center">Print Receipt</flux:button>
        @if($receipt->payment?->applicant)
            <flux:button variant="ghost" icon="arrow-left"
                href="{{ route('applicant.portal', $receipt->payment->applicant->application_number) }}"
                class="w-full sm:w-auto justify-center">
                Back to Portal
            </flux:button>
        @else
            <flux:button variant="ghost" onclick="window.history.back()" class="w-full sm:w-auto justify-center">Go Back</flux:button>
        @endif
    </div>
</div>
