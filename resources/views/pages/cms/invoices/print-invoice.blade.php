<?php

use App\Models\StudentInvoice;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.guest')] #[Title('Print Official Invoice')] class extends Component {
    public StudentInvoice $studentInvoice;
    public ?string $adminSignatureUrl = null;

    public function mount(StudentInvoice $studentInvoice)
    {
        $this->studentInvoice = $studentInvoice->load(['student', 'applicant', 'invoice.items', 'institution']);

        if (! $this->studentInvoice->invoice) {
            abort(404, 'Parent invoice template no longer exists.');
        }
        
        $institution = $this->studentInvoice->institution;
        if ($institution) {
            $adminStaff = \App\Models\Staff::where('institution_id', $institution->id)
                ->where('role_id', 2)
                ->whereNotNull('signature_path')
                ->first();
            if ($adminStaff) {
                $this->adminSignatureUrl = asset('storage/' . $adminStaff->signature_path);
            }
        }
    }
};
?>

@php
    $printFilename = \App\Support\PrintFilename::make([
        'Invoice',
        $studentInvoice->invoice?->title,
        $studentInvoice->student?->matric_number ?? $studentInvoice->applicant?->application_number,
        $studentInvoice->student?->full_name ?? $studentInvoice->applicant?->full_name,
    ], 'Invoice');
@endphp

<div class="min-h-screen pb-12 print:min-h-0 print:h-auto print:pb-0 print:bg-white print:p-0" data-print-title="{{ $printFilename }}" data-print-title-immediate>
    {{-- Screen Action Toolbar --}}
    <div class="no-print sticky top-0 z-30 mb-6 border-b border-zinc-200/80 dark:border-zinc-800/80 bg-white/90 dark:bg-zinc-950/90 backdrop-blur-md">
        <div class="max-w-3xl mx-auto px-4 py-3 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
            @auth
                <flux:button variant="ghost" icon="arrow-left" href="{{ url()->previous() }}" class="w-full sm:w-auto justify-center">
                    {{ __('Go Back') }}
                </flux:button>
            @else
                @if($studentInvoice->applicant)
                    <flux:button variant="ghost" icon="arrow-left"
                        href="{{ route('applicant.portal', $studentInvoice->applicant->application_number) }}"
                        class="w-full sm:w-auto justify-center">
                        {{ __('Back to Portal') }}
                    </flux:button>
                @else
                    <flux:button variant="ghost" icon="arrow-left" href="{{ route('home') }}" class="w-full sm:w-auto justify-center">
                        {{ __('Home') }}
                    </flux:button>
                @endif
            @endauth

            <flux:button variant="primary" icon="printer" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})" class="w-full sm:w-auto justify-center">
                {{ __('Print This Invoice') }}
            </flux:button>
        </div>
    </div>

    <div class="px-3 sm:px-4 print:px-0">
        <div class="max-w-3xl mx-auto bg-white text-zinc-900 border border-zinc-200 border-t-4 border-t-accent p-5 sm:p-8 rounded-xl shadow-lg print:border-none print:border-t-0 print:shadow-none print:rounded-none print:p-0">
            <div class="flex flex-col items-center mb-4 border-b-2 border-black pb-3 text-center">
                @if($studentInvoice->institution?->logo_url)
                    <img src="{{ $studentInvoice->institution->logo_url }}" alt="{{ $studentInvoice->institution->name }} Logo"
                        class="h-14 sm:h-16 mb-2 object-contain">
                @endif
                <h1 class="text-lg sm:text-2xl font-bold uppercase tracking-tight">{{ $studentInvoice->institution->name ?? config('app.name') }}</h1>
                @if($studentInvoice->institution?->meta)
                    {!! $studentInvoice->institution->meta !!}
                @endif
                @if($studentInvoice->institution?->address)
                    <p class="text-[10px] text-zinc-600 uppercase max-w-md mt-0.5">{{ $studentInvoice->institution->address }}</p>
                @endif
                <p class="text-[10px] text-zinc-600 uppercase font-bold mt-1">
                    @if($studentInvoice->institution?->email) EMAIL: {{ $studentInvoice->institution->email }} @endif
                    @if($studentInvoice->institution?->phone) | TEL: {{ $studentInvoice->institution->phone }} @endif
                </p>
                <span class="inline-block mt-3 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-widest bg-zinc-100 border border-zinc-200 text-zinc-800 print:bg-transparent print:border-0 print:p-0">
                    {{ __('Official Student Invoice') }}
                </span>
                <div class="mt-4 flex flex-col sm:flex-row print:flex-row justify-between w-full text-xs sm:text-sm font-bold border-t border-zinc-100 pt-2.5 gap-1">
                    <span class="text-zinc-600 uppercase">Invoice No: <span class="text-black font-mono">#INV-{{ $studentInvoice->id }}</span></span>
                    <span class="text-zinc-600 uppercase">Date Issued: <span class="text-black">{{ $studentInvoice->created_at?->format('d/m/Y') }}</span></span>
                </div>
            </div>

            <div class="mb-4 divide-y divide-zinc-100 text-sm">
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-1.5">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Name:</span>
                    <span class="flex-1 uppercase font-bold text-sm sm:text-base break-words">
                        @if($studentInvoice->student)
                            {{ $studentInvoice->student->first_name }} {{ $studentInvoice->student->last_name }}
                        @else
                            {{ $studentInvoice->applicant?->full_name }}
                        @endif
                    </span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-1.5">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">
                        {{ $studentInvoice->student ? 'Matric Number' : 'Application No' }}:
                    </span>
                    <span class="flex-1 uppercase font-mono font-bold text-sm break-all">
                        {{ $studentInvoice->student ? $studentInvoice->student->matric_number : $studentInvoice->applicant?->application_number }}
                    </span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-1.5">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Program:</span>
                    <span class="flex-1 uppercase font-semibold text-sm break-words">
                        {{ $studentInvoice->student ? $studentInvoice->student->program?->name : $studentInvoice->applicant?->program?->name }}
                    </span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-1.5">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Level / Status:</span>
                    <span class="flex-1 uppercase font-bold text-sm">
                        @if($studentInvoice->student)
                            {{ $studentInvoice->student->currentLevel($studentInvoice->invoice->academicSession) }} LEVEL
                        @else
                            ADMISSION APPLICANT
                        @endif
                    </span>
                </div>
                <div class="flex flex-col sm:flex-row print:flex-row gap-0.5 sm:gap-2 py-1.5">
                    <span class="sm:w-36 print:w-36 text-zinc-500 uppercase text-[10px] font-bold tracking-tight shrink-0">Invoice Status:</span>
                    <span class="flex-1 uppercase font-bold text-sm {{ $studentInvoice->status === 'paid' ? 'text-green-600' : ($studentInvoice->status === 'cancelled' ? 'text-red-600' : 'text-orange-600') }}">
                        {{ $studentInvoice->status }}
                    </span>
                </div>
            </div>

            <div class="mb-4">
                <h3 class="text-xs font-bold uppercase tracking-widest text-zinc-500 mb-2">Invoice Items</h3>
                <table class="w-full text-left">
                    <thead>
                        <tr class="border-b-2 border-zinc-200">
                            <th class="py-2 text-xs font-bold uppercase">Item Description</th>
                            <th class="py-2 text-right text-xs font-bold uppercase whitespace-nowrap">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        @foreach($studentInvoice->invoice->items as $item)
                            <tr>
                                <td class="py-2 pr-3 text-sm font-medium">{{ $item->item_name }}</td>
                                <td class="py-2 text-right font-medium text-zinc-900 whitespace-nowrap">₦{{ number_format($item->amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        @php $actualTotal = $studentInvoice->invoice->items->sum('amount'); @endphp
                        <tr class="border-t-2 border-zinc-200 font-bold">
                            <td class="py-3 text-xs uppercase tracking-widest">Total Amount Payable</td>
                            <td class="py-3 text-right text-base sm:text-lg whitespace-nowrap">₦{{ number_format($actualTotal, 2) }}</td>
                        </tr>
                        @if($studentInvoice->amount_paid > 0)
                            <tr class="border-t border-zinc-100 text-xs sm:text-sm">
                                <td class="py-1.5 text-zinc-600 uppercase font-semibold">Amount Paid</td>
                                <td class="py-1.5 text-right font-bold text-green-700 whitespace-nowrap">₦{{ number_format($studentInvoice->amount_paid, 2) }}</td>
                            </tr>
                            <tr class="border-t border-zinc-100 text-xs sm:text-sm">
                                <td class="py-1.5 text-zinc-600 uppercase font-semibold">Balance Due</td>
                                <td class="py-1.5 text-right font-bold text-red-600 whitespace-nowrap">₦{{ number_format($studentInvoice->balance, 2) }}</td>
                            </tr>
                        @endif
                    </tfoot>
                </table>
            </div>

            @if($studentInvoice->invoice->account_name || $studentInvoice->invoice->account_number || $studentInvoice->invoice->bank_name)
                <div class="mb-4 p-3.5 bg-zinc-50 border border-zinc-200 rounded-lg">
                    <h3 class="text-[10px] font-bold uppercase tracking-widest text-zinc-500 mb-2">Payment Information (Bank Transfer)</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-3 print:grid-cols-3 gap-3 sm:gap-4">
                        <div>
                            <span class="block text-[9px] text-zinc-400 uppercase font-bold">Bank Name</span>
                            <span class="text-xs font-semibold break-words">{{ $studentInvoice->invoice->bank_name }}</span>
                        </div>
                        <div>
                            <span class="block text-[9px] text-zinc-400 uppercase font-bold">Account Name</span>
                            <span class="text-xs font-semibold break-words">{{ $studentInvoice->invoice->account_name }}</span>
                        </div>
                        <div>
                            <span class="block text-[9px] text-zinc-400 uppercase font-bold">Account Number</span>
                            <span class="text-sm font-mono font-bold break-all">{{ $studentInvoice->invoice->account_number }}</span>
                        </div>
                    </div>
                </div>
            @endif

            <div class="mt-4 pt-4 text-center border-t border-zinc-100">
                <p class="text-xs text-zinc-500 italic mb-5">
                    This is an official document generated by the institution. Verification required for registration.
                </p>

                <div class="flex flex-col sm:flex-row print:flex-row justify-between items-center sm:items-end gap-6 sm:gap-4 px-2 sm:px-4">
                    <div class="text-center w-36 flex flex-col items-center">
                        <div class="h-12 flex items-end justify-center mb-1 w-full border-b border-black">
                            @if($adminSignatureUrl)
                                <img src="{{ $adminSignatureUrl }}" alt="Official Stamp" class="max-h-12 max-w-full object-contain mb-1">
                            @else
                                <span class="italic text-xs pb-1">Official Stamp</span>
                            @endif
                        </div>
                        <span class="text-[10px] text-zinc-500 uppercase tracking-tighter">Academic Registry</span>
                    </div>

                    <div class="flex flex-col items-center">
                        @php
                            $identifier = $studentInvoice->student
                                ? $studentInvoice->student->matric_number
                                : ($studentInvoice->applicant?->application_number ?? 'N/A');
                            $qrData = "Invoice: #INV-{$studentInvoice->id}\n"
                                . "Holder: {$identifier}\n"
                                . "Total: ₦" . number_format($studentInvoice->total_amount, 2) . "\n"
                                . "Status: {$studentInvoice->status}";
                        @endphp
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data={{ urlencode($qrData) }}"
                            alt="Verification QR Code" class="size-20 border border-zinc-200 p-1 bg-white">
                        <span class="text-[9px] text-zinc-400 uppercase tracking-tighter mt-1">Scan to Verify</span>
                    </div>

                    <div class="text-center sm:text-right print:text-right">
                        <div class="text-[10px] text-zinc-400 uppercase tracking-tighter">Issue Timestamp</div>
                        <div class="text-xs font-mono">{{ $studentInvoice->created_at?->format('Y-m-d H:i:s') }}</div>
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
        <flux:button variant="primary" icon="printer" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})" class="w-full sm:w-auto justify-center">Print This Invoice</flux:button>

        @auth
            <flux:button variant="ghost" icon="arrow-left" href="{{ url()->previous() }}" class="w-full sm:w-auto justify-center">Go Back</flux:button>
        @else
            @if($studentInvoice->applicant)
                <flux:button variant="ghost" icon="arrow-left"
                    href="{{ route('applicant.portal', $studentInvoice->applicant->application_number) }}"
                    class="w-full sm:w-auto justify-center">Back to Portal
                </flux:button>
            @endif
        @endauth
    </div>
</div>
