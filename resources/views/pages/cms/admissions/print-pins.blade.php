<?php

use App\Models\AdmissionPin;
use App\Models\AdmissionPinBatch;
use App\Services\AdmissionPinService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.guest')] #[Title('Print Admission PIN Cards')] class extends Component
{
    public AdmissionPinBatch $batch;

    public bool $onlyActive = false;

    public function mount(AdmissionPinBatch $batch): void
    {
        Gate::authorize('admission_pins.print');

        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $batch->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized. This admission PIN batch belongs to another institution.');
        }

        $this->batch = $batch->load(['institution', 'academicSession', 'applicationForm']);
    }

    public function markPrinted(AdmissionPinService $pinService): void
    {
        Gate::authorize('admission_pins.print');

        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $this->batch->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized. This admission PIN batch belongs to another institution.');
        }

        $count = $pinService->markBatchPrinted($this->batch);
        $this->batch->refresh();

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => __('Marked :count PIN(s) in batch :code as printed.', [
                'count' => $count,
                'code' => $this->batch->batch_code,
            ]),
        ]);
    }

    public function with(): array
    {
        $pins = $this->batch->pins()
            ->when($this->onlyActive, fn ($q) => $q->where('status', AdmissionPin::STATUS_ACTIVE))
            ->orderBy('serial_number')
            ->get();

        return [
            'pins' => $pins,
            'applyUrl' => route('apply', ['institution' => $this->batch->institution_id]),
        ];
    }
}; ?>

@php
    $printFilename = \App\Support\PrintFilename::make([
        'Admission-PINs',
        $batch->batch_code,
        $batch->title,
        $onlyActive ? 'Active-Only' : null,
    ], 'Admission-PINs');
@endphp

<div class="min-h-screen bg-zinc-100 text-zinc-900 pb-12 print:min-h-0 print:bg-white print:p-0" data-print-title="{{ $printFilename }}" data-print-title-immediate>
    {{-- Screen Toolbar --}}
    <div class="print:hidden sticky top-0 z-30 mb-6 border-b border-zinc-200 bg-white/95 backdrop-blur-md">
        <div class="max-w-5xl mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <flux:button variant="ghost" icon="arrow-left" :href="route('cms.admissions.pins.index')" wire:navigate>
                    {{ __('Back to PINs') }}
                </flux:button>
                <div>
                    <div class="text-sm font-bold text-zinc-900">{{ $batch->title }}</div>
                    <div class="text-xs font-mono text-zinc-500">{{ $batch->batch_code }} · {{ $pins->count() }} {{ __('PIN(s)') }}</div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <flux:checkbox wire:model.live="onlyActive" :label="__('Active PINs Only')" />
                <flux:button variant="outline" icon="check-circle" wire:click="markPrinted" wire:loading.attr="disabled">
                    {{ __('Mark as Printed') }}
                </flux:button>
                <flux:button variant="primary" icon="printer" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})">
                    {{ __('Print / Save PDF') }}
                </flux:button>
            </div>
        </div>
    </div>

    {{-- Cut-Ready A4 Voucher Grid --}}
    <div class="max-w-5xl mx-auto px-4 print:max-w-none print:px-0">
        <div class="grid grid-cols-1 sm:grid-cols-2 print:grid-cols-2 gap-4 print:gap-3">
            @foreach($pins as $pin)
                @php
                    $effectiveStatus = $pin->effectiveStatus();
                    $watermark = match ($effectiveStatus) {
                        'used' => 'USED',
                        'voided' => 'VOIDED',
                        'expired' => 'EXPIRED',
                        default => null,
                    };
                    $pinQrUrl = route('apply', [
                        'institution' => $batch->institution_id,
                        'mode' => 'pin',
                        'pin' => $pin->formattedPin(),
                    ]);
                @endphp
                <div class="relative overflow-hidden bg-white border-2 border-dashed border-zinc-400 rounded-xl p-4 break-inside-avoid print:rounded-none print:border-zinc-500">
                    @if($watermark)
                        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <span class="-rotate-12 text-4xl font-black tracking-widest text-red-600/20 uppercase border-4 border-red-600/20 px-4 py-1 rounded">
                                {{ $watermark }}
                            </span>
                        </div>
                    @endif

                    <div class="flex items-center justify-between gap-2 border-b border-zinc-200 pb-2.5 mb-3">
                        <div class="flex items-center gap-2 min-w-0">
                            @if($batch->institution?->logo_url)
                                <img src="{{ $batch->institution->logo_url }}" alt="{{ $batch->institution->name }}" class="size-9 object-contain shrink-0">
                            @endif
                            <div class="min-w-0">
                                <div class="text-xs font-extrabold uppercase tracking-tight text-zinc-900 truncate">
                                    {{ $batch->institution?->name ?? config('app.name') }}
                                </div>
                                <div class="text-[10px] font-semibold uppercase tracking-wider text-zinc-500">
                                    {{ __('Admission Application PIN Card') }}
                                </div>
                            </div>
                        </div>
                        <span class="font-mono text-[10px] font-bold text-zinc-600 shrink-0">{{ $pin->serial_number }}</span>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <div class="flex-1 min-w-0 space-y-2">
                            <div class="rounded-lg bg-zinc-50 border border-zinc-300 px-3 py-2 text-center">
                                <div class="text-[9px] font-bold uppercase tracking-widest text-zinc-500">{{ __('Application PIN') }}</div>
                                <div class="font-mono text-base font-black tracking-wider text-zinc-950 select-all">
                                    {{ $pin->formattedPin() }}
                                </div>
                            </div>

                            <div class="text-[10px] text-zinc-600 space-y-0.5 leading-snug">
                                <div>
                                    <strong class="text-zinc-800">{{ __('Validity:') }}</strong>
                                    {{ $batch->applicationForm?->name ?? __('General — Any Active Form') }}
                                    @if($batch->academicSession)
                                        ({{ $batch->academicSession->name }})
                                    @endif
                                </div>
                                @if($pin->expires_at)
                                    <div><strong class="text-zinc-800">{{ __('Expires:') }}</strong> {{ $pin->expires_at->format('M j, Y') }}</div>
                                @endif
                                <div>
                                    <strong class="text-zinc-800">{{ __('How to Apply:') }}</strong>
                                    {{ __('Scan the QR code to auto-fill this PIN, or visit') }} <span class="font-mono break-all">{{ $applyUrl }}</span> {{ __('and choose "Use Admission PIN".') }}
                                </div>
                            </div>
                        </div>

                        <div class="shrink-0 flex flex-col items-center">
                            <img src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data={{ urlencode($pinQrUrl) }}"
                                alt="Apply QR" class="size-16 border border-zinc-200 p-0.5 bg-white">
                            <span class="text-[8px] font-semibold uppercase tracking-wider text-zinc-400 mt-0.5">{{ __('Scan to Apply') }}</span>
                        </div>
                    </div>

                    <div class="print:hidden mt-3 pt-2 border-t border-zinc-100 flex items-center justify-end gap-2">
                        <a href="{{ route('cms.admissions.pins.download', ['pin' => $pin, 'format' => 'jpeg']) }}"
                            class="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-semibold bg-zinc-100 hover:bg-zinc-200 text-zinc-700 transition-colors">
                            {{ __('JPEG') }}
                        </a>
                        <a href="{{ route('cms.admissions.pins.download', ['pin' => $pin, 'format' => 'pdf']) }}"
                            class="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-semibold bg-zinc-100 hover:bg-zinc-200 text-zinc-700 transition-colors">
                            {{ __('PDF') }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <style>
        @media print {
            *, *::before, *::after {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            body {
                margin: 0;
                padding: 0;
                background: #fff !important;
            }

            @page {
                size: A4 portrait;
                margin: 0.8cm;
            }
        }
    </style>
</div>
