<?php

use App\Models\BookletItem;
use App\Models\BookletTemplate;
use App\Models\Institution;
use App\Services\BookletGenerationService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Booklet Serial Registry')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $filter_institution_id = '';

    #[Url]
    public string $filter_template_id = '';

    #[Url]
    public string $filter_status = '';

    public bool $showVoidModal = false;

    public ?int $voidingItemId = null;

    public string $void_reason = '';

    public function mount(): void
    {
        Gate::authorize('booklets.view');
    }

    private function canSwitchInstitution(): bool
    {
        $user = auth()->user();

        return $user->hasRole('Super Admin') || ! $user->institution_id;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterInstitutionId(): void
    {
        $this->filter_template_id = '';
        $this->resetPage();
    }

    public function updatedFilterTemplateId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function markPrinted(int $itemId): void
    {
        Gate::authorize('booklets.generate');
        $item = BookletItem::findOrFail($itemId);
        $this->authorizeItemAccess($item);

        if ($item->status !== 'voided') {
            $item->update([
                'status' => 'printed',
                'printed_at' => $item->printed_at ?: now(),
            ]);
            $this->dispatch('notify', ['type' => 'success', 'message' => __('Serial :serial marked as printed.', ['serial' => $item->serial_number])]);
        }
    }

    public function confirmVoidAndReissue(int $itemId): void
    {
        Gate::authorize('booklets.generate');
        $item = BookletItem::findOrFail($itemId);
        $this->authorizeItemAccess($item);

        $this->voidingItemId = $itemId;
        $this->void_reason = '';
        $this->showVoidModal = true;
    }

    public function executeVoidAndReissue(BookletGenerationService $service): void
    {
        Gate::authorize('booklets.generate');
        if (! $this->voidingItemId) {
            return;
        }

        $this->validate(['void_reason' => 'nullable|string|max:255']);
        $item = BookletItem::findOrFail($this->voidingItemId);
        $this->authorizeItemAccess($item);

        $replacement = $service->voidAndReissueItem($item, trim($this->void_reason) ?: null, auth()->id());

        $this->showVoidModal = false;
        $this->voidingItemId = null;
        $this->void_reason = '';

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => __('Serial :old voided. Issued replacement serial :new.', [
                'old' => $item->serial_number,
                'new' => $replacement->serial_number,
            ]),
        ]);
    }

    private function authorizeItemAccess(BookletItem $item): void
    {
        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $item->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized.');
        }
    }

    public function with(): array
    {
        $user = auth()->user();
        $canSwitchInstitution = $this->canSwitchInstitution();
        $effectiveInstId = $canSwitchInstitution
            ? ($this->filter_institution_id !== '' ? (int) $this->filter_institution_id : null)
            : (int) $user->institution_id;

        $search = trim($this->search);

        $items = BookletItem::query()
            ->with(['institution', 'template', 'batch'])
            ->when($effectiveInstId, fn ($q) => $q->where('institution_id', $effectiveInstId))
            ->when($this->filter_template_id !== '', fn ($q) => $q->where('booklet_template_id', (int) $this->filter_template_id))
            ->when($this->filter_status !== '', fn ($q) => $q->where('status', $this->filter_status))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sq) use ($search): void {
                    $sq->where('serial_number', 'like', "%{$search}%")
                        ->orWhere('admission_number', 'like', "%{$search}%")
                        ->orWhere('candidate_name', 'like', "%{$search}%")
                        ->orWhere('exam_code', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate(20);

        return [
            'canSwitchInstitution' => $canSwitchInstitution,
            'institutions' => $canSwitchInstitution ? Institution::orderBy('name')->get() : collect(),
            'templates' => BookletTemplate::query()
                ->when($effectiveInstId, fn ($q) => $q->where('institution_id', $effectiveInstId))
                ->orderBy('name')
                ->get(),
            'items' => $items,
            'voidingItem' => $this->voidingItemId ? BookletItem::find($this->voidingItemId) : null,
        ];
    }
}; ?>

<div class="p-4 sm:p-6 space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex-1 min-w-0 space-y-1">
            <flux:heading size="xl">{{ __('Booklet Serial Registry') }}</flux:heading>
            <flux:subheading>{{ __('Audit issued serial numbers, reprint individual covers, or void & reissue damaged booklets.') }}</flux:subheading>
        </div>
        <flux:button variant="ghost" icon="arrow-left" :href="route('cms.booklets.index')" wire:navigate class="w-full sm:w-auto justify-center shrink-0">
            {{ __('Back to Generator') }}
        </flux:button>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :label="__('Search')"
            placeholder="{{ __('Serial No., Adm. No., Name, Exam Code...') }}" />

        @if ($canSwitchInstitution)
            <flux:select wire:model.live="filter_institution_id" :label="__('Institution')">
                <option value="">{{ __('All Institutions') }}</option>
                @foreach ($institutions as $inst)
                    <option value="{{ $inst->id }}">{{ $inst->acronym ?: $inst->name }}</option>
                @endforeach
            </flux:select>
        @endif

        <flux:select wire:model.live="filter_template_id" :label="__('Template')">
            <option value="">{{ __('All Templates') }}</option>
            @foreach ($templates as $tpl)
                <option value="{{ $tpl->id }}">{{ $tpl->badge_code }} - {{ $tpl->name }}</option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="filter_status" :label="__('Status')">
            <option value="">{{ __('All Statuses') }}</option>
            <option value="generated">{{ __('Generated') }}</option>
            <option value="printed">{{ __('Printed') }}</option>
            <option value="voided">{{ __('Voided') }}</option>
        </flux:select>
    </div>

    <div class="overflow-x-auto">
    <flux:table :paginate="$items">
        <flux:table.columns>
            <flux:table.column>{{ __('Serial No.') }}</flux:table.column>
            <flux:table.column>{{ __('Candidate / Course') }}</flux:table.column>
            <flux:table.column class="hidden md:table-cell">{{ __('Template') }}</flux:table.column>
            <flux:table.column>{{ __('Status / Reprints') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($items as $item)
                <flux:table.row :key="$item->id">
                    <flux:table.cell>
                        <div class="font-mono font-bold text-zinc-900 dark:text-white whitespace-nowrap">{{ $item->serial_number }}</div>
                        @if ($canSwitchInstitution && $item->institution)
                            <div class="text-[11px] text-zinc-500">{{ $item->institution->acronym ?: $item->institution->name }}</div>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>
                        <div class="flex flex-col text-xs min-w-0">
                            <span class="font-semibold text-zinc-900 dark:text-white">
                                {{ $item->admission_number ?: __('Blank Reserve') }}
                                @if ($item->candidate_name)
                                    &bull; {{ $item->candidate_name }}
                                @endif
                            </span>
                            <span class="text-zinc-500">
                                {{ $item->exam_code }}{{ $item->course_title ? ' - ' . $item->course_title : '' }}
                            </span>
                            @if ($item->template)
                                <div class="mt-1 md:hidden">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-black text-white" style="background-color: {{ $item->template->accent_color }};">
                                        {{ $item->template->badge_code }}
                                    </span>
                                </div>
                            @endif
                        </div>
                    </flux:table.cell>

                    <flux:table.cell class="hidden md:table-cell">
                        @if ($item->template)
                            <span class="px-2 py-0.5 rounded text-xs font-black text-white" style="background-color: {{ $item->template->accent_color }};">
                                {{ $item->template->badge_code }}
                            </span>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>
                        <div class="flex flex-col items-start gap-1">
                            @php
                                $statusColor = match ($item->status) {
                                    'printed' => 'emerald',
                                    'voided' => 'rose',
                                    default => 'amber',
                                };
                            @endphp
                            <flux:badge size="sm" :color="$statusColor">{{ ucfirst($item->status) }}</flux:badge>
                            @if ($item->reprint_count > 0)
                                <span class="text-[10px] text-zinc-500">{{ __('Reprints:') }} {{ $item->reprint_count }}</span>
                            @endif
                            @if ($item->void_reason)
                                <span class="text-[10px] text-rose-500">{{ $item->void_reason }}</span>
                            @endif
                        </div>
                    </flux:table.cell>

                    <flux:table.cell>
                        <flux:dropdown>
                            <flux:button variant="ghost" size="sm" icon="ellipsis-vertical" />
                            <flux:menu>
                                @if ($item->status !== 'voided')
                                    <flux:menu.item icon="printer"
                                        :href="route('cms.booklets.print', ['batch' => $item->booklet_batch_id, 'item' => $item->id])"
                                        target="_blank">
                                        {{ __('Reprint Single Cover') }}
                                    </flux:menu.item>
                                    @can('booklets.generate')
                                        @if ($item->status !== 'printed')
                                            <flux:menu.item icon="check-circle" wire:click="markPrinted({{ $item->id }})">
                                                {{ __('Mark Printed') }}
                                            </flux:menu.item>
                                        @endif
                                        <flux:menu.separator />
                                        <flux:menu.item icon="arrow-path" variant="danger" wire:click="confirmVoidAndReissue({{ $item->id }})">
                                            {{ __('Void & Reissue Serial') }}
                                        </flux:menu.item>
                                    @endcan
                                @endif
                            </flux:menu>
                        </flux:dropdown>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center py-14 text-zinc-500">
                        {{ __('No booklet serials found.') }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
    </div>

    <flux:modal wire:model="showVoidModal" class="w-full max-w-sm">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Void & Reissue Serial') }}</flux:heading>
                <flux:subheading>
                    {{ __('Mark serial :serial as voided and allocate a fresh replacement serial for this candidate.', ['serial' => $voidingItem?->serial_number]) }}
                </flux:subheading>
            </div>
            <flux:input wire:model="void_reason" :label="__('Reason (Optional)')" placeholder="{{ __('e.g. Paper jam / misprint') }}" />
            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="executeVoidAndReissue" class="w-full sm:w-auto justify-center">{{ __('Void & Reissue') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
