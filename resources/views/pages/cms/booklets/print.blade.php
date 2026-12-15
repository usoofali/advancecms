<?php

use App\Models\BookletBatch;
use App\Models\BookletItem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts.guest')] #[Title('Print Examination Booklets')] class extends Component
{
    public BookletBatch $batch;

    #[Url]
    public ?int $item = null;

    #[Url]
    public ?int $from = null;

    #[Url]
    public ?int $to = null;

    public function mount(BookletBatch $batch): void
    {
        Gate::authorize('booklets.view');

        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $batch->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized.');
        }

        $this->batch = $batch->load(['template.institution', 'institution', 'course', 'academicSession', 'semester']);
    }

    public function markPrinted(): void
    {
        Gate::authorize('booklets.generate');

        $query = BookletItem::query()
            ->where('booklet_batch_id', $this->batch->id)
            ->where('status', '!=', 'voided')
            ->when($this->item, fn ($q) => $q->where('id', $this->item))
            ->when($this->from, fn ($q) => $q->where('serial_sequence', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->where('serial_sequence', '<=', $this->to));

        $items = $query->get();
        foreach ($items as $booklet) {
            $booklet->update([
                'status' => 'printed',
                'printed_at' => $booklet->printed_at ?: now(),
                'reprint_count' => $booklet->printed_at ? ($booklet->reprint_count + 1) : 0,
            ]);
        }

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => __('Marked :count booklet(s) as printed.', ['count' => $items->count()]),
        ]);
    }

    public function with(): array
    {
        $items = BookletItem::query()
            ->where('booklet_batch_id', $this->batch->id)
            ->where('status', '!=', 'voided')
            ->when($this->item, fn ($q) => $q->where('id', $this->item))
            ->when($this->from, fn ($q) => $q->where('serial_sequence', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->where('serial_sequence', '<=', $this->to))
            ->orderBy('serial_sequence')
            ->get();

        $paperSize = $this->batch->template?->paper_size ?? 'a4_landscape';
        $pageCss = match ($paperSize) {
            'a3_landscape' => 'A3 landscape',
            'a4_portrait_front' => 'A4 portrait',
            default => 'A4 landscape',
        };

        $printFilename = Str::slug($this->batch->title.'-booklets');

        return [
            'items' => $items,
            'pageCss' => $pageCss,
            'printFilename' => $printFilename,
        ];
    }
}; ?>

<div class="min-h-screen bg-zinc-200 dark:bg-zinc-950 pb-10 print:bg-white print:min-h-0 print:pb-0">
    <style>
        @page {
            size: {{ $pageCss }};
            margin: 0;
        }
        @media print {
            html, body {
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .booklet-print-page {
                page-break-after: always;
                break-after: page;
            }
            .booklet-print-page:last-child {
                page-break-after: auto;
                break-after: auto;
            }
        }
    </style>

    {{-- Screen Print Control Bar --}}
    <div class="print:hidden sticky top-0 z-40 border-b border-zinc-300 dark:border-zinc-800 bg-white/95 dark:bg-zinc-900/95 backdrop-blur px-3 sm:px-4 py-3 mb-6">
        <div class="max-w-7xl mx-auto flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div class="flex items-start sm:items-center gap-3 min-w-0">
                <a href="{{ route('cms.booklets.index') }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-zinc-300 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 hover:bg-zinc-50 dark:hover:bg-zinc-800 shrink-0">
                    &larr; {{ __('Back') }}
                </a>
                <div class="min-w-0">
                    <div class="text-sm font-bold text-zinc-900 dark:text-white truncate">{{ $batch->title }}</div>
                    <div class="text-xs text-zinc-500">
                        {{ $items->count() }} {{ __('booklet(s)') }} &bull;
                        {{ __('Page:') }} {{ \App\Models\BookletTemplate::PAPER_SIZES[$batch->template?->paper_size ?? 'a4_landscape'] ?? '' }} &bull;
                        {{ __('Enable Background Graphics in Print Settings') }}
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
                @unless ($item)
                    <div class="flex items-center gap-1.5 text-xs">
                        <span class="text-zinc-500">{{ __('Seq:') }}</span>
                        <input type="number" wire:model.live="from" placeholder="{{ $batch->start_serial }}"
                            class="w-20 rounded border border-zinc-300 px-2 py-1 text-xs bg-white text-zinc-900" />
                        <span>-</span>
                        <input type="number" wire:model.live="to" placeholder="{{ $batch->end_serial }}"
                            class="w-20 rounded border border-zinc-300 px-2 py-1 text-xs bg-white text-zinc-900" />
                    </div>
                @endunless

                @can('booklets.generate')
                    <button type="button" wire:click="markPrinted"
                        class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border border-emerald-600 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 cursor-pointer">
                        {{ __('Mark Printed') }}
                    </button>
                @endcan

                <button type="button"
                    class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-4 py-1.5 rounded-lg text-xs font-semibold bg-zinc-900 text-white hover:bg-zinc-800 cursor-pointer shadow-xs"
                    onclick="(function(t){ var p=document.title; if(t){ document.title=t; } var r=function(){ document.title=p; window.removeEventListener('afterprint', r); }; window.addEventListener('afterprint', r); window.print(); setTimeout(r, 2500); })({{ \Illuminate\Support\Js::from($printFilename) }});">
                    {{ __('Print / Save PDF') }}
                </button>
            </div>
        </div>
    </div>

    {{-- Booklet Pages --}}
    <div class="w-full overflow-x-auto px-3 sm:px-6 print:overflow-visible print:px-0">
        <div class="flex flex-col items-center gap-6 min-w-fit mx-auto print:block print:gap-0 print:min-w-0">
            @forelse ($items as $bookletItem)
                <div class="booklet-print-page shadow-xl print:shadow-none">
                    <x-booklets.cover-sheet
                        :template="$batch->template"
                        :item="$bookletItem"
                        :institution="$batch->institution"
                        :uid="'sheet-'.$bookletItem->id" />
                </div>
            @empty
                <div class="bg-white rounded-xl p-10 text-center text-zinc-600 shadow">
                    {{ __('No printable non-voided booklets matched this batch or serial range.') }}
                </div>
            @endforelse
        </div>
    </div>
</div>
