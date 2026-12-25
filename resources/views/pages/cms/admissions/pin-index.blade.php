<?php

use App\Models\AcademicSession;
use App\Models\AdmissionPin;
use App\Models\AdmissionPinBatch;
use App\Models\ApplicationForm;
use App\Models\Institution;
use App\Services\AdmissionPinService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Admission PINs')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public ?int $filterInstitution = null;

    #[Url]
    public ?int $filterBatch = null;

    #[Url]
    public string $filterStatus = '';

    /** @var array<int, bool> */
    public array $revealedPinIds = [];

    // Generate Batch Modal state
    public ?int $batchInstitutionId = null;

    public string $batchTitle = '';

    public int $batchQuantity = 20;

    public string $batchPrefix = '';

    public ?int $batchSessionId = null;

    public ?int $batchFormId = null;

    public string $batchExpiresAt = '';

    public string $batchNotes = '';

    // Void / Delete PIN & Batch Modal state
    public ?int $voidingPinId = null;

    public ?int $voidingBatchId = null;

    public ?int $deletingBatchId = null;

    public string $voidReason = '';

    public function mount(): void
    {
        Gate::authorize('admission_pins.view');

        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id) {
            $this->filterInstitution = (int) $user->institution_id;
            $this->batchInstitutionId = (int) $user->institution_id;
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterInstitution(): void
    {
        $this->filterBatch = null;
        $this->resetPage();
    }

    public function updatedFilterBatch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function updatedBatchInstitutionId(): void
    {
        $this->batchFormId = null;
    }

    public function toggleRevealPin(int $pinId): void
    {
        if (isset($this->revealedPinIds[$pinId])) {
            unset($this->revealedPinIds[$pinId]);
        } else {
            $this->revealedPinIds[$pinId] = true;
        }
    }

    public function openGenerateModal(): void
    {
        Gate::authorize('admission_pins.create');

        $user = auth()->user();
        $this->resetValidation();
        $this->batchInstitutionId = $user->hasRole('Super Admin')
            ? ($this->filterInstitution ?: null)
            : ($user->institution_id ? (int) $user->institution_id : null);
        $this->batchTitle = '';
        $this->batchQuantity = 20;
        $this->batchPrefix = '';
        $this->batchSessionId = null;
        $this->batchFormId = null;
        $this->batchExpiresAt = '';
        $this->batchNotes = '';

        $this->js('$flux.modal("generate-pin-batch").show()');
    }

    public function createBatch(AdmissionPinService $pinService): void
    {
        Gate::authorize('admission_pins.create');

        $user = auth()->user();
        $institutionId = $user->hasRole('Super Admin')
            ? $this->batchInstitutionId
            : ($user->institution_id ? (int) $user->institution_id : null);

        $this->batchInstitutionId = $institutionId;

        $this->validate([
            'batchInstitutionId' => ['required', 'exists:institutions,id'],
            'batchTitle' => ['required', 'string', 'max:255'],
            'batchQuantity' => ['required', 'integer', 'min:1', 'max:500'],
            'batchPrefix' => ['nullable', 'string', 'max:8', 'regex:/^[A-Za-z0-9]*$/'],
            'batchSessionId' => ['nullable', 'exists:academic_sessions,id'],
            'batchFormId' => ['nullable', 'exists:application_forms,id'],
            'batchExpiresAt' => ['nullable', 'date', 'after:now'],
            'batchNotes' => ['nullable', 'string', 'max:1000'],
        ], [
            'batchPrefix.regex' => __('Prefix may only contain letters and numbers.'),
        ]);

        $institution = Institution::findOrFail($institutionId);

        try {
            $batch = $pinService->generateBatch(
                institution: $institution,
                quantity: (int) $this->batchQuantity,
                title: $this->batchTitle,
                academicSessionId: $this->batchSessionId ?: null,
                applicationFormId: $this->batchFormId ?: null,
                prefix: $this->batchPrefix !== '' ? $this->batchPrefix : null,
                expiresAt: $this->batchExpiresAt !== '' ? Carbon::parse($this->batchExpiresAt) : null,
                notes: $this->batchNotes !== '' ? $this->batchNotes : null,
                createdBy: $user,
            );
        } catch (\InvalidArgumentException $e) {
            $this->addError('batchFormId', $e->getMessage());

            return;
        }

        $this->filterBatch = $batch->id;
        $this->js('$flux.modal("generate-pin-batch").close()');

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => __('Generated :count admission PINs in batch :code.', [
                'count' => $batch->quantity,
                'code' => $batch->batch_code,
            ]),
        ]);
    }

    public function openVoidPinModal(int $pinId): void
    {
        Gate::authorize('admission_pins.void');

        $pin = $this->scopedPinQuery()->find($pinId);
        if (! $pin) {
            return;
        }

        $this->voidingPinId = $pin->id;
        $this->voidReason = '';
        $this->resetValidation();
        $this->js('$flux.modal("void-pin-modal").show()');
    }

    public function voidPin(AdmissionPinService $pinService): void
    {
        Gate::authorize('admission_pins.void');

        $pin = $this->voidingPinId ? $this->scopedPinQuery()->find($this->voidingPinId) : null;
        if (! $pin) {
            $this->voidingPinId = null;
            $this->js('$flux.modal("void-pin-modal").close()');

            return;
        }

        $this->validate([
            'voidReason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $pinService->voidPin($pin, auth()->user(), $this->voidReason ?: null);
            $this->dispatch('notify', [
                'type' => 'success',
                'message' => __('Admission PIN :serial has been voided.', ['serial' => $pin->serial_number]),
            ]);
        } catch (\DomainException $e) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);
        }

        $this->voidingPinId = null;
        $this->voidReason = '';
        $this->js('$flux.modal("void-pin-modal").close()');
    }

    public function openVoidBatchModal(int $batchId): void
    {
        Gate::authorize('admission_pins.void');

        $batch = $this->scopedBatchQuery()->find($batchId);
        if (! $batch) {
            return;
        }

        $this->voidingBatchId = $batch->id;
        $this->voidReason = '';
        $this->resetValidation();
        $this->js('$flux.modal("void-batch-modal").show()');
    }

    public function voidBatchUnused(AdmissionPinService $pinService): void
    {
        Gate::authorize('admission_pins.void');

        $batch = $this->voidingBatchId ? $this->scopedBatchQuery()->find($this->voidingBatchId) : null;
        if (! $batch) {
            $this->voidingBatchId = null;
            $this->js('$flux.modal("void-batch-modal").close()');

            return;
        }

        $this->validate([
            'voidReason' => ['nullable', 'string', 'max:255'],
        ]);

        $count = $pinService->voidUnusedBatchPins($batch, auth()->user(), $this->voidReason ?: null);

        $this->voidingBatchId = null;
        $this->voidReason = '';
        $this->js('$flux.modal("void-batch-modal").close()');

        $this->dispatch('notify', [
            'type' => $count > 0 ? 'success' : 'info',
            'message' => $count > 0
                ? __('Voided :count unused PIN(s) in batch :code.', ['count' => $count, 'code' => $batch->batch_code])
                : __('No unused PINs remained in that batch.'),
        ]);
    }

    public function openDeleteBatchModal(int $batchId): void
    {
        Gate::authorize('admission_pins.delete');

        $batch = $this->scopedBatchQuery()->find($batchId);
        if (! $batch) {
            return;
        }

        $this->deletingBatchId = $batch->id;
        $this->js('$flux.modal("delete-batch-modal").show()');
    }

    public function deleteBatch(AdmissionPinService $pinService): void
    {
        Gate::authorize('admission_pins.delete');

        $batch = $this->deletingBatchId ? $this->scopedBatchQuery()->find($this->deletingBatchId) : null;
        if (! $batch) {
            $this->deletingBatchId = null;
            $this->js('$flux.modal("delete-batch-modal").close()');

            return;
        }

        try {
            $batchCode = $batch->batch_code;
            $batchId = $batch->id;
            $pinService->deleteBatch($batch);

            if ($this->filterBatch === $batchId) {
                $this->filterBatch = null;
            }

            $this->dispatch('notify', [
                'type' => 'success',
                'message' => __('Admission PIN batch :code deleted successfully.', ['code' => $batchCode]),
            ]);
        } catch (\DomainException $e) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);
        }

        $this->deletingBatchId = null;
        $this->js('$flux.modal("delete-batch-modal").close()');
    }

    private function scopedBatchQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $user = auth()->user();
        $query = AdmissionPinBatch::query();

        if (! $user->hasRole('Super Admin') && $user->institution_id) {
            $query->where('institution_id', $user->institution_id);
        } elseif ($this->filterInstitution) {
            $query->where('institution_id', $this->filterInstitution);
        }

        return $query;
    }

    private function scopedPinQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $user = auth()->user();
        $query = AdmissionPin::query();

        if (! $user->hasRole('Super Admin') && $user->institution_id) {
            $query->where('institution_id', $user->institution_id);
        } elseif ($this->filterInstitution) {
            $query->where('institution_id', $this->filterInstitution);
        }

        return $query;
    }

    public function with(): array
    {
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');

        $batches = $this->scopedBatchQuery()
            ->with(['institution', 'academicSession', 'applicationForm', 'creator'])
            ->withCount([
                'pins',
                'pins as active_pins_count' => fn ($q) => $q->where('status', AdmissionPin::STATUS_ACTIVE),
                'pins as used_pins_count' => fn ($q) => $q->where('status', AdmissionPin::STATUS_USED),
                'pins as voided_pins_count' => fn ($q) => $q->where('status', AdmissionPin::STATUS_VOIDED),
            ])
            ->latest()
            ->limit(25)
            ->get();

        $pinsQuery = $this->scopedPinQuery()
            ->with(['batch', 'institution', 'applicationForm', 'program', 'applicant'])
            ->when($this->filterBatch, fn ($q) => $q->where('admission_pin_batch_id', $this->filterBatch))
            ->when($this->filterStatus, function ($q) {
                if ($this->filterStatus === 'expired') {
                    $q->where('status', AdmissionPin::STATUS_ACTIVE)->whereNotNull('expires_at')->where('expires_at', '<', now());
                } elseif ($this->filterStatus === 'active') {
                    $q->where('status', AdmissionPin::STATUS_ACTIVE)->where(fn ($sq) => $sq->whereNull('expires_at')->orWhere('expires_at', '>=', now()));
                } else {
                    $q->where('status', $this->filterStatus);
                }
            })
            ->when($this->search, function ($q) {
                $term = trim($this->search);
                $normalized = AdmissionPin::normalizeCode($term);
                $q->where(function ($sq) use ($term, $normalized) {
                    $sq->where('serial_number', 'like', "%{$term}%")
                        ->orWhere('pin_code', 'like', "%{$normalized}%")
                        ->orWhereHas('applicant', fn ($aq) => $aq->where('full_name', 'like', "%{$term}%")->orWhere('application_number', 'like', "%{$term}%"));
                });
            });

        $statsBase = $this->scopedPinQuery();

        $modalForms = $this->batchInstitutionId
            ? ApplicationForm::query()->where('institution_id', $this->batchInstitutionId)->where('is_active', true)->orderBy('name')->get()
            : collect();

        return [
            'isSuperAdmin' => $isSuperAdmin,
            'institutions' => $isSuperAdmin ? Institution::query()->orderBy('name')->get() : collect(),
            'sessions' => AcademicSession::query()->orderByDesc('name')->get(),
            'modalForms' => $modalForms,
            'batches' => $batches,
            'pins' => $pinsQuery->latest()->paginate(20),
            'totalPins' => (clone $statsBase)->count(),
            'activePins' => (clone $statsBase)->where('status', AdmissionPin::STATUS_ACTIVE)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()))->count(),
            'usedPins' => (clone $statsBase)->where('status', AdmissionPin::STATUS_USED)->count(),
            'voidedPins' => (clone $statsBase)->where('status', AdmissionPin::STATUS_VOIDED)->count(),
            'canCreate' => $user->can('admission_pins.create'),
            'canPrint' => $user->can('admission_pins.print'),
            'canVoid' => $user->can('admission_pins.void'),
            'canDelete' => $user->can('admission_pins.delete'),
        ];
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Admission PINs') }}</flux:heading>
            <flux:subheading>{{ __('Generate, print, and track physical general admission PINs for offline form sales.') }}</flux:subheading>
        </div>

        @if($canCreate)
            <flux:button variant="primary" icon="plus" wire:click="openGenerateModal">
                {{ __('Generate PIN Batch') }}
            </flux:button>
        @endif
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <flux:card class="p-4">
            <div class="text-xs font-medium uppercase tracking-wider text-zinc-500">{{ __('Total PINs') }}</div>
            <div class="mt-1 text-2xl font-bold text-zinc-900 dark:text-white">{{ number_format($totalPins) }}</div>
        </flux:card>
        <flux:card class="p-4">
            <div class="text-xs font-medium uppercase tracking-wider text-emerald-600 dark:text-emerald-400">{{ __('Available') }}</div>
            <div class="mt-1 text-2xl font-bold text-emerald-700 dark:text-emerald-300">{{ number_format($activePins) }}</div>
        </flux:card>
        <flux:card class="p-4">
            <div class="text-xs font-medium uppercase tracking-wider text-blue-600 dark:text-blue-400">{{ __('Redeemed') }}</div>
            <div class="mt-1 text-2xl font-bold text-blue-700 dark:text-blue-300">{{ number_format($usedPins) }}</div>
        </flux:card>
        <flux:card class="p-4">
            <div class="text-xs font-medium uppercase tracking-wider text-red-600 dark:text-red-400">{{ __('Voided') }}</div>
            <div class="mt-1 text-2xl font-bold text-red-700 dark:text-red-300">{{ number_format($voidedPins) }}</div>
        </flux:card>
    </div>

    {{-- Batches Card --}}
    <flux:card>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
            <div>
                <flux:heading size="lg">{{ __('PIN Batches') }}</flux:heading>
                <flux:subheading>{{ __('Print cut-ready PIN voucher sheets or filter the PIN registry by batch.') }}</flux:subheading>
            </div>
            @if($filterBatch)
                <flux:button size="sm" variant="ghost" wire:click="$set('filterBatch', null)">
                    {{ __('Clear Batch Filter') }}
                </flux:button>
            @endif
        </div>

        <div class="relative overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Batch') }}</flux:table.column>
                    @if($isSuperAdmin)
                        <flux:table.column>{{ __('Institution') }}</flux:table.column>
                    @endif
                    <flux:table.column>{{ __('Scope') }}</flux:table.column>
                    <flux:table.column>{{ __('Usage') }}</flux:table.column>
                    <flux:table.column>{{ __('Created') }}</flux:table.column>
                    <flux:table.column class="text-right">{{ __('Actions') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse($batches as $batch)
                        <flux:table.row :key="'batch-'.$batch->id">
                            <flux:table.cell>
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $batch->title }}</div>
                                <div class="text-xs font-mono text-zinc-500">{{ $batch->batch_code }}</div>
                            </flux:table.cell>
                            @if($isSuperAdmin)
                                <flux:table.cell class="text-sm text-zinc-600 dark:text-zinc-400">
                                    {{ $batch->institution?->acronym ?? $batch->institution?->name }}
                                </flux:table.cell>
                            @endif
                            <flux:table.cell class="text-xs">
                                <div class="font-medium text-zinc-800 dark:text-zinc-200">
                                    {{ $batch->applicationForm?->name ?? __('General (All Active Forms)') }}
                                </div>
                                <div class="text-zinc-500">
                                    {{ $batch->academicSession?->name ?? __('Any Session') }}
                                    @if($batch->expires_at)
                                        · {{ __('Exp:') }} {{ $batch->expires_at->format('M j, Y') }}
                                    @endif
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                    <flux:badge size="sm" color="green">{{ $batch->active_pins_count }} {{ __('active') }}</flux:badge>
                                    <flux:badge size="sm" color="blue">{{ $batch->used_pins_count }} {{ __('used') }}</flux:badge>
                                    @if($batch->voided_pins_count > 0)
                                        <flux:badge size="sm" color="red">{{ $batch->voided_pins_count }} {{ __('void') }}</flux:badge>
                                    @endif
                                </div>
                            </flux:table.cell>
                            <flux:table.cell class="text-xs text-zinc-500">
                                {{ $batch->created_at->format('M j, Y') }}
                            </flux:table.cell>
                            <flux:table.cell class="text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <flux:button size="sm" variant="ghost" wire:click="$set('filterBatch', {{ $batch->id }})">
                                        {{ __('Filter') }}
                                    </flux:button>
                                    @if($canPrint)
                                        <flux:button size="sm" variant="outline" icon="printer" :href="route('cms.admissions.pins.print', $batch)" target="_blank">
                                            {{ __('Print') }}
                                        </flux:button>
                                    @endif
                                    @if($canVoid && $batch->active_pins_count > 0)
                                        <flux:button size="sm" variant="ghost" color="red" wire:click="openVoidBatchModal({{ $batch->id }})">
                                            {{ __('Void Unused') }}
                                        </flux:button>
                                    @endif
                                    @if($canDelete)
                                        <flux:button size="sm" variant="ghost" color="red" icon="trash" wire:click="openDeleteBatchModal({{ $batch->id }})" title="{{ __('Delete Batch') }}" />
                                    @endif
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell :colspan="$isSuperAdmin ? 6 : 5" class="py-8 text-center text-zinc-500">
                                {{ __('No admission PIN batches generated yet.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    {{-- Filters & PIN Registry --}}
    <flux:card class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search serial, PIN, applicant...')" />

            @if($isSuperAdmin)
                <flux:select wire:model.live="filterInstitution">
                    <flux:select.option value="">{{ __('All Institutions') }}</flux:select.option>
                    @foreach($institutions as $inst)
                        <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="filterBatch">
                <flux:select.option value="">{{ __('All Batches') }}</flux:select.option>
                @foreach($batches as $batch)
                    <flux:select.option :value="$batch->id">{{ $batch->batch_code }} — {{ $batch->title }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="filterStatus">
                <flux:select.option value="">{{ __('All Statuses') }}</flux:select.option>
                <flux:select.option value="active">{{ __('Available') }}</flux:select.option>
                <flux:select.option value="used">{{ __('Redeemed') }}</flux:select.option>
                <flux:select.option value="voided">{{ __('Voided') }}</flux:select.option>
                <flux:select.option value="expired">{{ __('Expired') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="relative overflow-x-auto">
            <flux:table :paginate="$pins">
                <flux:table.columns>
                    <flux:table.column>{{ __('Serial') }}</flux:table.column>
                    <flux:table.column>{{ __('PIN Code') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column>{{ __('Redeemed By') }}</flux:table.column>
                    <flux:table.column class="text-right">{{ __('Actions') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse($pins as $pin)
                        @php $effectiveStatus = $pin->effectiveStatus(); @endphp
                        <flux:table.row :key="'pin-'.$pin->id">
                            <flux:table.cell class="font-mono text-xs font-semibold">
                                {{ $pin->serial_number }}
                                <div class="text-[11px] font-sans font-normal text-zinc-500">{{ $pin->batch?->batch_code }}</div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-xs font-bold tracking-wider">
                                        {{ isset($revealedPinIds[$pin->id]) ? $pin->formattedPin() : $pin->maskedPin() }}
                                    </span>
                                    <flux:button
                                        size="xs"
                                        variant="ghost"
                                        :icon="isset($revealedPinIds[$pin->id]) ? 'eye-slash' : 'eye'"
                                        wire:click="toggleRevealPin({{ $pin->id }})"
                                        :title="isset($revealedPinIds[$pin->id]) ? __('Hide PIN') : __('Reveal PIN')"
                                        :aria-label="isset($revealedPinIds[$pin->id]) ? __('Hide PIN') : __('Reveal PIN')"
                                    />
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="match($effectiveStatus) {
                                    'active' => 'green',
                                    'used' => 'blue',
                                    'voided' => 'red',
                                    default => 'amber',
                                }">
                                    {{ ucfirst($effectiveStatus) }}
                                </flux:badge>
                            </flux:table.cell>
                            <flux:table.cell class="text-xs">
                                @if($pin->applicant)
                                    <a href="{{ route('cms.admissions.show', $pin->applicant) }}" wire:navigate class="font-medium text-blue-600 hover:underline">
                                        {{ $pin->applicant->full_name }}
                                    </a>
                                    <div class="text-zinc-500 font-mono">{{ $pin->applicant->application_number }} · {{ $pin->program?->acronym }}</div>
                                @else
                                    <span class="text-zinc-400">—</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if($canPrint)
                                        <flux:dropdown position="bottom" align="end">
                                            <flux:button size="xs" variant="outline" icon="arrow-down-tray">
                                                {{ __('Card') }}
                                            </flux:button>
                                            <flux:menu>
                                                <flux:menu.item icon="photo" :href="route('cms.admissions.pins.download', ['pin' => $pin, 'format' => 'jpeg'])">
                                                    {{ __('Download JPEG (WhatsApp / Image)') }}
                                                </flux:menu.item>
                                                <flux:menu.item icon="document-arrow-down" :href="route('cms.admissions.pins.download', ['pin' => $pin, 'format' => 'pdf'])">
                                                    {{ __('Download PDF (Card)') }}
                                                </flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @endif

                                    @if($canVoid && $pin->status === \App\Models\AdmissionPin::STATUS_ACTIVE)
                                        <flux:button size="xs" variant="ghost" color="red" wire:click="openVoidPinModal({{ $pin->id }})">
                                            {{ __('Void') }}
                                        </flux:button>
                                    @endif

                                    @if(! $canPrint && ! ($canVoid && $pin->status === \App\Models\AdmissionPin::STATUS_ACTIVE))
                                        <span class="text-xs text-zinc-400">—</span>
                                    @endif
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="py-10 text-center text-zinc-500">
                                {{ __('No admission PINs match your filters.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    {{-- Generate Batch Modal --}}
    <flux:modal name="generate-pin-batch" class="w-full max-w-lg">
        <form wire:submit="createBatch" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Generate General Admission PIN Batch') }}</flux:heading>
                <flux:subheading>{{ __('Create printable physical PIN cards applicants can use on /apply to bypass online payment.') }}</flux:subheading>
            </div>

            @if($isSuperAdmin)
                <flux:field>
                    <flux:label>{{ __('Institution') }}</flux:label>
                    <flux:select wire:model.live="batchInstitutionId" required>
                        <flux:select.option value="">{{ __('Select institution...') }}</flux:select.option>
                        @foreach($institutions as $inst)
                            <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="batchInstitutionId" />
                </flux:field>
            @endif

            <flux:field>
                <flux:label>{{ __('Batch Title') }}</flux:label>
                <flux:input wire:model="batchTitle" :placeholder="__('e.g. 2026/2027 Physical Admissions PINs — Batch 1')" required />
                <flux:error name="batchTitle" />
            </flux:field>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:field>
                    <flux:label>{{ __('Quantity (1–500)') }}</flux:label>
                    <flux:input type="number" wire:model="batchQuantity" min="1" max="500" required />
                    <flux:error name="batchQuantity" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Optional Prefix (Max 8)') }}</flux:label>
                    <flux:input wire:model="batchPrefix" maxlength="8" :placeholder="__('e.g. MSA26')" class="uppercase font-mono" />
                    <flux:error name="batchPrefix" />
                </flux:field>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:field>
                    <flux:label>{{ __('Academic Session (Optional)') }}</flux:label>
                    <flux:select wire:model="batchSessionId">
                        <flux:select.option value="">{{ __('Any Active Session (General)') }}</flux:select.option>
                        @foreach($sessions as $session)
                            <flux:select.option :value="$session->id">{{ $session->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="batchSessionId" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Restrict to Form (Optional)') }}</flux:label>
                    <flux:select wire:model="batchFormId">
                        <flux:select.option value="">{{ __('General — Any Active Form') }}</flux:select.option>
                        @foreach($modalForms as $form)
                            <flux:select.option :value="$form->id">{{ $form->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="batchFormId" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>{{ __('Expiration Date (Optional)') }}</flux:label>
                <flux:input type="datetime-local" wire:model="batchExpiresAt" />
                <flux:error name="batchExpiresAt" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Notes (Optional)') }}</flux:label>
                <flux:textarea wire:model="batchNotes" rows="2" :placeholder="__('Internal distribution notes...')" />
                <flux:error name="batchNotes" />
            </flux:field>

            <div class="flex justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                    {{ __('Generate PINs') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Void Single PIN Modal --}}
    <flux:modal name="void-pin-modal" class="w-full max-w-md">
        <form wire:submit="voidPin" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Void Admission PIN') }}</flux:heading>
                <flux:subheading>{{ __('Voiding permanently invalidates this unused PIN so it can no longer be redeemed on /apply.') }}</flux:subheading>
            </div>

            <flux:field>
                <flux:label>{{ __('Reason (Optional)') }}</flux:label>
                <flux:input wire:model="voidReason" :placeholder="__('e.g. Damaged card or lost voucher')" />
                <flux:error name="voidReason" />
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Void PIN') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Void Unused Batch PINs Modal --}}
    <flux:modal name="void-batch-modal" class="w-full max-w-md">
        <form wire:submit="voidBatchUnused" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Void All Unused PINs in Batch') }}</flux:heading>
                <flux:subheading>{{ __('Already-redeemed PINs will remain untouched; all remaining active PINs in this batch will be permanently voided.') }}</flux:subheading>
            </div>

            <flux:field>
                <flux:label>{{ __('Reason (Optional)') }}</flux:label>
                <flux:input wire:model="voidReason" :placeholder="__('e.g. Batch recalled after admission closed')" />
                <flux:error name="voidReason" />
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Void Unused PINs') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete Batch Modal --}}
    @if($canDelete)
        <flux:modal name="delete-batch-modal" class="w-full max-w-md">
            <form wire:submit="deleteBatch" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Delete Admission PIN Batch?') }}</flux:heading>
                    <flux:subheading>{{ __('A batch can only be deleted if none of its PINs have been redeemed and no printed PINs remain active.') }}</flux:subheading>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="danger" wire:loading.attr="disabled">
                        {{ __('Delete Batch') }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
