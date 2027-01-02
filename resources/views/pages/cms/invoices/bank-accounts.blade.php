<?php

use App\Models\Institution;
use App\Models\InstitutionBankAccount;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Bank Accounts')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public ?int $institutionFilter = null;

    public ?int $editingId = null;

    public ?int $institution_id = null;

    public string $label = '';

    public string $bank_name = '';

    public string $account_name = '';

    public string $account_number = '';

    public bool $is_default = false;

    public bool $is_active = true;

    public ?int $deletingId = null;

    public function mount(): void
    {
        Gate::authorize('bank_accounts.view');

        $user = auth()->user();
        if (! $user->hasRole('Super Admin')) {
            $this->institutionFilter = $user->institution_id;
            $this->institution_id = $user->institution_id;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedInstitutionFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        Gate::authorize('bank_accounts.manage');

        $user = auth()->user();
        $this->resetValidation();
        $this->editingId = null;
        $this->institution_id = $user->hasRole('Super Admin')
            ? ($this->institutionFilter ?: Institution::query()->orderBy('name')->value('id'))
            : $user->institution_id;
        $this->label = '';
        $this->bank_name = '';
        $this->account_name = '';
        $this->account_number = '';
        $this->is_default = false;
        $this->is_active = true;

        $this->js('$flux.modal("bank-account-form").show()');
    }

    public function openEditModal(int $id): void
    {
        Gate::authorize('bank_accounts.manage');

        $account = $this->scopedAccountQuery()->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $account->id;
        $this->institution_id = (int) $account->institution_id;
        $this->label = (string) ($account->label ?? '');
        $this->bank_name = $account->bank_name;
        $this->account_name = $account->account_name;
        $this->account_number = $account->account_number;
        $this->is_default = (bool) $account->is_default;
        $this->is_active = (bool) $account->is_active;

        $this->js('$flux.modal("bank-account-form").show()');
    }

    public function save(): void
    {
        Gate::authorize('bank_accounts.manage');

        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');

        $effectiveInstitutionId = $isSuperAdmin
            ? $this->institution_id
            : $user->institution_id;

        $this->validate([
            'institution_id' => $isSuperAdmin ? ['required', 'integer', 'exists:institutions,id'] : ['nullable'],
            'label' => ['nullable', 'string', 'max:120'],
            'bank_name' => ['required', 'string', 'max:255'],
            'account_name' => ['required', 'string', 'max:255'],
            'account_number' => ['required', 'string', 'max:30'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        if (! $effectiveInstitutionId) {
            $this->addError('institution_id', __('An institution is required.'));

            return;
        }

        $payload = [
            'institution_id' => (int) $effectiveInstitutionId,
            'label' => trim($this->label) !== '' ? trim($this->label) : null,
            'bank_name' => trim($this->bank_name),
            'account_name' => trim($this->account_name),
            'account_number' => trim($this->account_number),
            'is_default' => $this->is_active && $this->is_default,
            'is_active' => $this->is_active,
        ];

        $isEditing = $this->editingId !== null;

        DB::transaction(function () use ($payload, $isEditing): void {
            if ($payload['is_default']) {
                InstitutionBankAccount::query()
                    ->where('institution_id', $payload['institution_id'])
                    ->when($isEditing, fn ($q) => $q->where('id', '!=', $this->editingId))
                    ->update(['is_default' => false]);
            }

            if ($isEditing) {
                $account = $this->scopedAccountQuery()->findOrFail($this->editingId);
                $account->update($payload);
            } else {
                $account = InstitutionBankAccount::create($payload);
            }

            ActivityLogger::log(
                action: $isEditing ? 'updated' : 'created',
                module: 'Finance',
                description: ($isEditing ? 'Updated' : 'Created')." bank account {$account->bank_name} ({$account->account_number})",
                subjectLabel: $account->display_label,
                institutionId: (int) $account->institution_id
            );
        });

        $this->editingId = null;
        $this->js('$flux.modal("bank-account-form").close()');

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $isEditing
                ? __('Bank account updated successfully.')
                : __('Bank account created successfully.'),
        ]);
    }

    public function setDefault(int $id): void
    {
        Gate::authorize('bank_accounts.manage');

        $account = $this->scopedAccountQuery()->findOrFail($id);

        DB::transaction(function () use ($account): void {
            InstitutionBankAccount::query()
                ->where('institution_id', $account->institution_id)
                ->update(['is_default' => false]);

            $account->update([
                'is_default' => true,
                'is_active' => true,
            ]);
        });

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => __('Default bank account updated.'),
        ]);
    }

    public function toggleActive(int $id): void
    {
        Gate::authorize('bank_accounts.manage');

        $account = $this->scopedAccountQuery()->findOrFail($id);
        $newActive = ! $account->is_active;

        $account->update([
            'is_active' => $newActive,
            'is_default' => $newActive ? $account->is_default : false,
        ]);

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $newActive
                ? __('Bank account activated.')
                : __('Bank account deactivated.'),
        ]);
    }

    public function confirmDelete(int $id): void
    {
        Gate::authorize('bank_accounts.manage');

        $account = $this->scopedAccountQuery()->findOrFail($id);
        $this->deletingId = $account->id;
        $this->js('$flux.modal("delete-bank-account").show()');
    }

    public function delete(): void
    {
        Gate::authorize('bank_accounts.manage');

        if (! $this->deletingId) {
            return;
        }

        $account = $this->scopedAccountQuery()->find($this->deletingId);
        if ($account) {
            $label = $account->display_label;
            $instId = (int) $account->institution_id;
            $account->delete();

            ActivityLogger::log(
                action: 'deleted',
                module: 'Finance',
                description: "Deleted bank account {$label}",
                subjectLabel: $label,
                institutionId: $instId
            );

            $this->dispatch('notify', [
                'type' => 'success',
                'message' => __('Bank account deleted. Existing invoices retain their saved bank details.'),
            ]);
        }

        $this->deletingId = null;
        $this->js('$flux.modal("delete-bank-account").close()');
    }

    private function scopedAccountQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $user = auth()->user();

        return InstitutionBankAccount::query()
            ->when(
                $user->hasRole('Super Admin'),
                fn ($q) => $q->when($this->institutionFilter, fn ($iq, $id) => $iq->where('institution_id', $id)),
                fn ($q) => $q->where('institution_id', $user->institution_id)
            );
    }

    public function with(): array
    {
        $user = auth()->user();

        $accounts = $this->scopedAccountQuery()
            ->with('institution')
            ->withCount('invoices')
            ->when(trim($this->search) !== '', function ($q): void {
                $term = '%'.trim($this->search).'%';
                $q->where(function ($sq) use ($term): void {
                    $sq->where('label', 'like', $term)
                        ->orWhere('bank_name', 'like', $term)
                        ->orWhere('account_name', 'like', $term)
                        ->orWhere('account_number', 'like', $term);
                });
            })
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderBy('bank_name')
            ->paginate(15);

        return [
            'accounts' => $accounts,
            'institutions' => $user->hasRole('Super Admin') ? Institution::query()->orderBy('name')->get() : collect(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Bank Accounts') }}</flux:heading>
            <flux:subheading>{{ __('Manage reusable institution bank accounts for invoices and payment receipts.') }}</flux:subheading>
        </div>

        @can('bank_accounts.manage')
            <flux:button variant="primary" icon="plus" wire:click="openCreateModal" class="w-full sm:w-auto justify-center">
                {{ __('Add Bank Account') }}
            </flux:button>
        @endcan
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search bank, account name, or number...')" />

        @if (auth()->user()->hasRole('Super Admin'))
            <flux:select wire:model.live="institutionFilter" :placeholder="__('All Institutions')">
                <flux:select.option value="">{{ __('All Institutions') }}</flux:select.option>
                @foreach ($institutions as $inst)
                    <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>

    <flux:card class="p-3 sm:p-6">
        {{-- Mobile Card List (< md) --}}
        <div class="space-y-3 md:hidden">
            @forelse ($accounts as $account)
                <div wire:key="bank-account-mobile-{{ $account->id }}" class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50/50 dark:bg-zinc-900/40 p-4 space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-semibold text-zinc-900 dark:text-zinc-100 break-words">{{ $account->bank_name }}</span>
                                @if ($account->is_default)
                                    <flux:badge size="sm" color="emerald">{{ __('Default') }}</flux:badge>
                                @endif
                                <flux:badge size="sm" :color="$account->is_active ? 'green' : 'zinc'">
                                    {{ $account->is_active ? __('Active') : __('Inactive') }}
                                </flux:badge>
                            </div>
                            @if ($account->label)
                                <div class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5 break-words">{{ $account->label }}</div>
                            @endif
                        </div>

                        @can('bank_accounts.manage')
                            <flux:dropdown position="bottom" align="end">
                                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil" wire:click="openEditModal({{ $account->id }})">
                                        {{ __('Edit') }}
                                    </flux:menu.item>
                                    @if (! $account->is_default)
                                        <flux:menu.item icon="star" wire:click="setDefault({{ $account->id }})">
                                            {{ __('Set as Default') }}
                                        </flux:menu.item>
                                    @endif
                                    <flux:menu.item icon="power" wire:click="toggleActive({{ $account->id }})">
                                        {{ $account->is_active ? __('Deactivate') : __('Activate') }}
                                    </flux:menu.item>
                                    <flux:menu.separator />
                                    <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $account->id }})">
                                        {{ __('Delete') }}
                                    </flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @endcan
                    </div>

                    <div class="grid grid-cols-1 gap-2 pt-2 border-t border-zinc-200/70 dark:border-zinc-700/70 text-sm">
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">{{ __('Account Name') }}</div>
                            <div class="font-medium text-zinc-900 dark:text-zinc-100 break-words">{{ $account->account_name }}</div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">{{ __('Account Number') }}</div>
                                <div class="font-mono font-bold text-base text-zinc-900 dark:text-zinc-100 break-all">{{ $account->account_number }}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">{{ __('Invoices') }}</div>
                                <flux:badge size="sm" color="zinc">{{ $account->invoices_count }}</flux:badge>
                            </div>
                        </div>
                        @if (auth()->user()->hasRole('Super Admin'))
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ __('Institution:') }} <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $account->institution?->acronym ?? $account->institution?->name }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="py-10 px-4 text-center text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('No bank accounts configured yet. Add an account to select it quickly when creating invoices.') }}
                </div>
            @endforelse
        </div>

        {{-- Desktop Table (>= md) --}}
        <div class="hidden md:block relative overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b border-zinc-200 dark:border-zinc-700 text-xs uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                        <th class="py-3 px-3">{{ __('Bank & Label') }}</th>
                        <th class="py-3 px-3">{{ __('Account Name') }}</th>
                        <th class="py-3 px-3">{{ __('Account Number') }}</th>
                        @if (auth()->user()->hasRole('Super Admin'))
                            <th class="py-3 px-3">{{ __('Institution') }}</th>
                        @endif
                        <th class="py-3 px-3">{{ __('Invoices') }}</th>
                        <th class="py-3 px-3">{{ __('Status') }}</th>
                        @can('bank_accounts.manage')
                            <th class="py-3 px-3 text-right">{{ __('Actions') }}</th>
                        @endcan
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse ($accounts as $account)
                        <tr wire:key="bank-account-{{ $account->id }}">
                            <td class="py-3 px-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $account->bank_name }}</span>
                                    @if ($account->is_default)
                                        <flux:badge size="sm" color="emerald">{{ __('Default') }}</flux:badge>
                                    @endif
                                </div>
                                @if ($account->label)
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">{{ $account->label }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-3 font-medium text-zinc-800 dark:text-zinc-200">
                                {{ $account->account_name }}
                            </td>
                            <td class="py-3 px-3 font-mono font-bold text-zinc-900 dark:text-zinc-100">
                                {{ $account->account_number }}
                            </td>
                            @if (auth()->user()->hasRole('Super Admin'))
                                <td class="py-3 px-3 text-zinc-600 dark:text-zinc-400">
                                    {{ $account->institution?->acronym ?? $account->institution?->name }}
                                </td>
                            @endif
                            <td class="py-3 px-3">
                                <flux:badge size="sm" color="zinc">{{ $account->invoices_count }}</flux:badge>
                            </td>
                            <td class="py-3 px-3">
                                <flux:badge size="sm" :color="$account->is_active ? 'green' : 'zinc'">
                                    {{ $account->is_active ? __('Active') : __('Inactive') }}
                                </flux:badge>
                            </td>
                            @can('bank_accounts.manage')
                                <td class="py-3 px-3 text-right">
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom" />
                                        <flux:menu>
                                            <flux:menu.item icon="pencil" wire:click="openEditModal({{ $account->id }})">
                                                {{ __('Edit') }}
                                            </flux:menu.item>
                                            @if (! $account->is_default)
                                                <flux:menu.item icon="star" wire:click="setDefault({{ $account->id }})">
                                                    {{ __('Set as Default') }}
                                                </flux:menu.item>
                                            @endif
                                            <flux:menu.item icon="power" wire:click="toggleActive({{ $account->id }})">
                                                {{ $account->is_active ? __('Deactivate') : __('Activate') }}
                                            </flux:menu.item>
                                            <flux:menu.separator />
                                            <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $account->id }})">
                                                {{ __('Delete') }}
                                            </flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->hasRole('Super Admin') ? 7 : 6 }}" class="py-10 text-center text-zinc-500 dark:text-zinc-400">
                                {{ __('No bank accounts configured yet. Add an account to select it quickly when creating invoices.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($accounts->hasPages())
            <div class="mt-4 pt-3 border-t border-zinc-100 dark:border-zinc-800">
                {{ $accounts->links() }}
            </div>
        @endif
    </flux:card>

    {{-- Create / Edit Modal --}}
    <flux:modal name="bank-account-form" variant="filled" class="w-full max-w-[calc(100vw-2rem)] sm:max-w-lg">
        <form wire:submit="save" class="space-y-4 sm:space-y-5">
            <div>
                <flux:heading size="lg">{{ $editingId ? __('Edit Bank Account') : __('Add Bank Account') }}</flux:heading>
                <flux:subheading>{{ __('Save bank details once and reuse them across invoices and receipts.') }}</flux:subheading>
            </div>

            @if (auth()->user()->hasRole('Super Admin'))
                <flux:field>
                    <flux:label>{{ __('Institution') }}</flux:label>
                    <flux:select wire:model="institution_id" required>
                        <flux:select.option value="">{{ __('Select Institution') }}</flux:select.option>
                        @foreach ($institutions as $inst)
                            <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="institution_id" />
                </flux:field>
            @endif

            <flux:field>
                <flux:label>{{ __('Account Label (Optional)') }}</flux:label>
                <flux:input wire:model="label" :placeholder="__('e.g. Tuition Account, Exam Fees Account')" />
                <flux:error name="label" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Bank Name') }}</flux:label>
                <flux:input wire:model="bank_name" :placeholder="__('e.g. Zenith Bank')" required />
                <flux:error name="bank_name" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Account Name') }}</flux:label>
                <flux:input wire:model="account_name" :placeholder="__('e.g. CSHT Student Fees')" required />
                <flux:error name="account_name" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Account Number') }}</flux:label>
                <flux:input wire:model="account_number" inputmode="numeric" :placeholder="__('e.g. 1234567890')" required />
                <flux:error name="account_number" />
            </flux:field>

            <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-4 sm:gap-6 pt-2">
                <flux:switch wire:model="is_default" :label="__('Default account for new invoices')" />
                <flux:switch wire:model="is_active" :label="__('Active')" />
            </div>

            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" class="w-full sm:w-auto justify-center">
                    {{ $editingId ? __('Update Account') : __('Save Account') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete Confirmation Modal --}}
    <flux:modal name="delete-bank-account" variant="filled" class="w-full max-w-[calc(100vw-2rem)] sm:max-w-md">
        <form wire:submit="delete" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete Bank Account?') }}</flux:heading>
                <flux:subheading>
                    {{ __('Existing invoices linked to this account will keep their saved bank details, but this account will no longer be selectable for new invoices.') }}
                </flux:subheading>
            </div>

            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="danger" class="w-full sm:w-auto justify-center">{{ __('Delete') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
