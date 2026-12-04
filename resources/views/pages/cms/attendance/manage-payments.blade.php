<?php

use App\Models\Institution;
use App\Models\PayrollCategory;
use App\Models\PayrollStaffProfile;
use App\Models\Role;
use App\Models\Staff;
use App\Models\StaffAttendance;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Lecturer Payment Rates')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $rate_filter = '';

    #[Url]
    public ?int $selected_institution_id = null;

    public ?int $editing_staff_id = null;

    public string $editing_staff_name = '';

    public float $new_rate = 0;

    public bool $sync_payroll_custom_rate = true;

    public function mount(): void
    {
        Gate::authorize('attendance_payments.process');

        if (! $this->selected_institution_id && auth()->user()->institution_id) {
            $this->selected_institution_id = auth()->user()->institution_id;
        } elseif (! $this->selected_institution_id && auth()->user()->hasRole('Super Admin')) {
            $this->selected_institution_id = Institution::where('status', 'active')->value('id');
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRateFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSelectedInstitutionId(): void
    {
        $this->resetPage();
    }

    protected function resolveInstitutionId(): ?int
    {
        return auth()->user()->hasRole('Super Admin')
            ? $this->selected_institution_id
            : auth()->user()->institution_id;
    }

    protected function baseStaffQuery(int $institutionId)
    {
        $lecturerRoleId = Role::where('role_name', 'Lecturer')->value('role_id') ?? 4;

        $query = Staff::query()
            ->with(['hodDepartments', 'payrollProfile.category'])
            ->where('institution_id', $institutionId)
            ->where('status', 'active')
            ->where(function ($q) use ($lecturerRoleId, $institutionId): void {
                $q->where('role_id', $lecturerRoleId)
                    ->orWhereHas('staffAttendances', fn ($aq) => $aq->where('institution_id', $institutionId));
            });

        if ($this->search) {
            $search = '%'.$this->search.'%';
            $query->where(function ($q) use ($search): void {
                $q->where('first_name', 'like', $search)
                    ->orWhere('last_name', 'like', $search)
                    ->orWhere('staff_number', 'like', $search);
            });
        }

        if ($this->rate_filter === 'zero') {
            $query->where(function ($q): void {
                $q->whereNull('attendance_allowance')
                    ->orWhere('attendance_allowance', '<=', 0);
            });
        } elseif ($this->rate_filter === 'configured') {
            $query->where('attendance_allowance', '>', 0);
        }

        return $query;
    }

    public function getLecturersProperty()
    {
        $institutionId = $this->resolveInstitutionId();

        if (! $institutionId) {
            return new LengthAwarePaginator([], 0, 12);
        }

        $month = (int) now()->month;
        $year = (int) now()->year;

        $defaultCategory = PayrollCategory::query()
            ->where('institution_id', $institutionId)
            ->where('is_default', true)
            ->where('status', 'active')
            ->first();

        return $this->baseStaffQuery($institutionId)
            ->orderBy('first_name')
            ->paginate(12)
            ->through(function (Staff $staff) use ($institutionId, $month, $year, $defaultCategory): array {
                $contactsThisMonth = StaffAttendance::query()
                    ->where('staff_id', $staff->id)
                    ->where('institution_id', $institutionId)
                    ->inPeriod($month, $year)
                    ->payable()
                    ->count();

                $profile = $staff->payrollProfile;
                $payType = $profile ? $profile->effectivePayType($defaultCategory) : ($defaultCategory?->pay_type ?? 'fixed');
                $formula = $profile ? $profile->effectiveContactFormula($defaultCategory) : ($defaultCategory?->contact_formula ?? 'contact_x_credit_unit');
                $effectivePayrollRate = $profile ? $profile->effectiveRate($defaultCategory) : (float) ($defaultCategory?->default_rate ?? $staff->attendance_allowance ?? 0);

                return [
                    'staff' => $staff,
                    'attendance_rate' => (float) ($staff->attendance_allowance ?? 0),
                    'pay_type' => $payType,
                    'formula_label' => PayrollCategory::contactFormulaLabels()[$formula] ?? __('Per Contact'),
                    'payroll_rate' => $effectivePayrollRate,
                    'contacts_this_month' => $contactsThisMonth,
                ];
            });
    }

    public function openEditRateModal(int $staffId): void
    {
        Gate::authorize('attendance_payments.process');

        $staff = Staff::with('payrollProfile')->findOrFail($staffId);
        if (! auth()->user()->hasRole('Super Admin') && (int) $staff->institution_id !== (int) auth()->user()->institution_id) {
            abort(403);
        }

        $this->editing_staff_id = $staff->id;
        $this->editing_staff_name = trim("{$staff->first_name} {$staff->last_name}")." ({$staff->staff_number})";
        $this->new_rate = (float) ($staff->attendance_allowance ?? 0);
        $this->sync_payroll_custom_rate = true;
        $this->resetValidation();
        $this->js('$flux.modal("edit-rate-modal").show()');
    }

    public function updateRate(): void
    {
        Gate::authorize('attendance_payments.process');

        $this->validate([
            'new_rate' => ['required', 'numeric', 'min:0'],
        ]);

        $staff = Staff::with('payrollProfile')->findOrFail($this->editing_staff_id);
        if (! auth()->user()->hasRole('Super Admin') && (int) $staff->institution_id !== (int) auth()->user()->institution_id) {
            abort(403);
        }

        $staff->update([
            'attendance_allowance' => $this->new_rate,
        ]);

        if ($this->sync_payroll_custom_rate && $staff->payrollProfile) {
            $staff->payrollProfile->update([
                'custom_rate' => $this->new_rate,
            ]);
        }

        $this->reset(['editing_staff_id', 'editing_staff_name', 'new_rate']);
        $this->js('$flux.modal("edit-rate-modal").close()');

        $this->dispatch('notify', [
            'message' => __('Lecturer payment rate updated successfully.'),
            'variant' => 'success',
        ]);
    }

    public function applyInstitutionDefault(): void
    {
        Gate::authorize('attendance_payments.process');

        $institutionId = $this->resolveInstitutionId();
        if (! $institutionId) {
            return;
        }

        $institution = Institution::findOrFail($institutionId);
        $defaultAllowance = (float) ($institution->default_allowance ?? 0);
        $lecturerRoleId = Role::where('role_name', 'Lecturer')->value('role_id') ?? 4;

        $updated = Staff::query()
            ->where('institution_id', $institutionId)
            ->where('role_id', $lecturerRoleId)
            ->where('status', 'active')
            ->where(function ($q): void {
                $q->whereNull('attendance_allowance')
                    ->orWhere('attendance_allowance', '<=', 0);
            })
            ->update(['attendance_allowance' => $defaultAllowance]);

        $this->js('$flux.modal("apply-default-rate-modal").close()');
        $this->dispatch('notify', [
            'message' => __('Applied institution default rate (₦:rate) to :count lecturer(s).', [
                'rate' => number_format($defaultAllowance, 2),
                'count' => $updated,
            ]),
            'variant' => 'success',
        ]);
    }

    public function render(): View
    {
        $institutionId = $this->resolveInstitutionId();
        $institution = $institutionId ? Institution::find($institutionId) : null;

        return view('pages::cms.attendance.manage-payments', [
            'lecturers' => $this->lecturers,
            'activeInstitution' => $institution,
            'institutions' => auth()->user()->hasRole('Super Admin')
                ? Institution::query()->where('status', 'active')->orderBy('name')->get()
                : [],
        ]);
    }
}; ?>

<div class="mx-auto max-w-7xl space-y-6">
    <!-- Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Lecturer Payment Rates') }}</flux:heading>
            <flux:subheading>{{ __('Manage per-contact lecture allowance rates for lecturers. Monthly payouts are processed through Payroll.') }}</flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @if($activeInstitution)
                <flux:modal.trigger name="apply-default-rate-modal">
                    <flux:button variant="outline" icon="arrow-path" size="sm" class="w-full sm:w-auto justify-center">
                        {{ __('Apply Institution Default') }}
                    </flux:button>
                </flux:modal.trigger>
            @endif

            @can('payroll.view')
                <flux:button variant="primary" icon="calculator" size="sm" :href="route('cms.payroll.runs')" wire:navigate class="w-full sm:w-auto justify-center">
                    {{ __('Go to Monthly Payroll') }}
                </flux:button>
            @endcan
        </div>
    </div>

    <!-- Filters & Institution Default Info -->
    <flux:card>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
            <div class="sm:col-span-2">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :label="__('Search Lecturer')" placeholder="{{ __('Search name or Staff ID...') }}" clearable />
            </div>

            @if(auth()->user()->hasRole('Super Admin'))
                <flux:select wire:model.live="selected_institution_id" :label="__('Institution')">
                    <flux:select.option value="">{{ __('Select Institution...') }}</flux:select.option>
                    @foreach ($institutions as $inst)
                        <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="rate_filter" :label="__('Rate Filter')">
                <flux:select.option value="">{{ __('All Lecturers') }}</flux:select.option>
                <flux:select.option value="configured">{{ __('Rate Set (> ₦0)') }}</flux:select.option>
                <flux:select.option value="zero">{{ __('Unset (₦0.00)') }}</flux:select.option>
            </flux:select>
        </div>

        @if($activeInstitution)
            <div class="mt-4 pt-4 border-t border-zinc-100 dark:border-zinc-800 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500">
                <span>
                    {{ __('Institution Default Allowance Rate:') }}
                    <strong class="text-zinc-900 dark:text-white font-mono">₦{{ number_format((float) ($activeInstitution->default_allowance ?? 0), 2) }} / {{ __('contact') }}</strong>
                </span>
                @can('institutions.edit')
                    <a href="{{ route('cms.institutions.edit', $activeInstitution) }}" wire:navigate class="font-semibold text-accent-content hover:underline">
                        {{ __('Edit Institution Default →') }}
                    </a>
                @endcan
            </div>
        @endif
    </flux:card>

    @if(! $activeInstitution)
        <flux:card class="text-center py-12 text-zinc-500">
            <flux:icon.building-office-2 class="mx-auto size-8 mb-3 opacity-30" />
            <p class="font-medium text-zinc-700 dark:text-zinc-300">{{ __('Select an institution above to manage lecturer payment rates.') }}</p>
        </flux:card>
    @else
        <!-- Mobile Stacked Cards -->
        <div class="grid grid-cols-1 gap-3 md:hidden">
            @forelse ($lecturers as $item)
                <flux:card class="space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-bold text-zinc-900 dark:text-white truncate">{{ $item['staff']->first_name }} {{ $item['staff']->last_name }}</div>
                            <div class="text-xs font-mono text-zinc-500">{{ $item['staff']->staff_number }}</div>
                            @if($item['staff']->hodDepartments->isNotEmpty())
                                <div class="text-[11px] text-zinc-500">{{ $item['staff']->hodDepartments->first()->name }}</div>
                            @endif
                        </div>
                        <flux:badge size="sm" :color="$item['pay_type'] === 'fixed' ? 'emerald' : 'amber'">
                            {{ $item['pay_type'] === 'fixed' ? __('Fixed Salary') : __('Contact-Based') }}
                        </flux:badge>
                    </div>

                    <div class="grid grid-cols-2 gap-3 p-3 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 text-xs">
                        <div>
                            <span class="text-zinc-500 block">{{ __('Attendance Rate') }}</span>
                            <span class="text-base font-black text-zinc-900 dark:text-white font-mono">₦{{ number_format($item['attendance_rate'], 2) }}</span>
                        </div>
                        <div class="text-right">
                            <span class="text-zinc-500 block">{{ __('This Month Contacts') }}</span>
                            <span class="text-base font-black text-accent-content">{{ $item['contacts_this_month'] }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-1 text-xs">
                        <span class="text-zinc-500 truncate">
                            {{ $item['pay_type'] === 'contact_based' ? $item['formula_label'] : __('Managed via Payroll Profile') }}
                        </span>
                        <flux:dropdown position="bottom" align="end">
                            <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom" aria-label="{{ __('Actions') }}" />
                            <flux:menu>
                                <flux:menu.item icon="pencil-square" wire:click="openEditRateModal({{ $item['staff']->id }})">
                                    {{ __('Edit Rate') }}
                                </flux:menu.item>
                                @can('payroll.manage')
                                    <flux:menu.item icon="calculator" :href="route('cms.payroll.staff', ['search' => $item['staff']->staff_number])" wire:navigate>
                                        {{ __('Payroll Profile') }}
                                    </flux:menu.item>
                                @endcan
                            </flux:menu>
                        </flux:dropdown>
                    </div>
                </flux:card>
            @empty
                <flux:card class="text-center text-zinc-500 py-12">
                    <flux:icon.users class="mx-auto size-8 mb-3 opacity-20" />
                    <p>{{ __('No active lecturers found matching your filters.') }}</p>
                </flux:card>
            @endforelse
            <div>{{ $lecturers->links() }}</div>
        </div>

        <!-- Desktop Table Wrapped in flux:card -->
        <flux:card class="hidden md:block">
            <div class="relative overflow-x-auto">
                <flux:table :paginate="$lecturers">
                    <flux:table.columns>
                        <flux:table.column>{{ __('Lecturer') }}</flux:table.column>
                        <flux:table.column>{{ __('Payroll Setup') }}</flux:table.column>
                        <flux:table.column align="center">{{ __('This Month Contacts') }}</flux:table.column>
                        <flux:table.column align="right">{{ __('Attendance Rate') }}</flux:table.column>
                        <flux:table.column align="right">{{ __('Payroll Effective Rate') }}</flux:table.column>
                        <flux:table.column align="right">{{ __('Actions') }}</flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @forelse ($lecturers as $item)
                            <flux:table.row :key="$item['staff']->id">
                                <flux:table.cell>
                                    <div class="font-bold text-zinc-900 dark:text-white">{{ $item['staff']->first_name }} {{ $item['staff']->last_name }}</div>
                                    <div class="text-xs font-mono text-zinc-500">{{ $item['staff']->staff_number }}</div>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <flux:badge size="sm" :color="$item['pay_type'] === 'fixed' ? 'emerald' : 'amber'">
                                            {{ $item['pay_type'] === 'fixed' ? __('Fixed Salary') : __('Contact-Based') }}
                                        </flux:badge>
                                    </div>
                                    @if($item['pay_type'] === 'contact_based')
                                        <div class="text-[11px] text-zinc-500 mt-1">{{ $item['formula_label'] }}</div>
                                    @endif
                                </flux:table.cell>

                                <flux:table.cell align="center">
                                    <flux:badge color="zinc" size="sm">{{ $item['contacts_this_month'] }}</flux:badge>
                                </flux:table.cell>

                                <flux:table.cell align="right" class="font-mono font-bold text-zinc-900 dark:text-white">
                                    ₦{{ number_format($item['attendance_rate'], 2) }}
                                </flux:table.cell>

                                <flux:table.cell align="right" class="font-mono text-xs text-zinc-600 dark:text-zinc-300">
                                    @if($item['pay_type'] === 'contact_based')
                                        ₦{{ number_format($item['payroll_rate'], 2) }}
                                    @else
                                        <span class="text-zinc-400">{{ __('Fixed') }}</span>
                                    @endif
                                </flux:table.cell>

                                <flux:table.cell align="right">
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom" aria-label="{{ __('Actions') }}" />
                                        <flux:menu>
                                            <flux:menu.item icon="pencil-square" wire:click="openEditRateModal({{ $item['staff']->id }})">
                                                {{ __('Edit Rate') }}
                                            </flux:menu.item>
                                            @can('payroll.manage')
                                                <flux:menu.item icon="calculator" :href="route('cms.payroll.staff', ['search' => $item['staff']->staff_number])" wire:navigate>
                                                    {{ __('Payroll Profile') }}
                                                </flux:menu.item>
                                            @endcan
                                        </flux:menu>
                                    </flux:dropdown>
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="6" class="text-center text-zinc-500 py-12">
                                    <flux:icon.users class="mx-auto size-8 mb-3 opacity-20" />
                                    <p>{{ __('No active lecturers found matching your filters.') }}</p>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </div>
        </flux:card>
    @endif

    <!-- Edit Lecturer Rate Modal -->
    <flux:modal name="edit-rate-modal" class="w-[calc(100vw-2rem)] max-w-md">
        <form wire:submit="updateRate" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Update Lecturer Payment Rate') }}</flux:heading>
                <flux:subheading>{{ $editing_staff_name }}</flux:subheading>
            </div>

            <flux:input wire:model="new_rate" type="number" step="0.01" min="0" prefix="₦" :label="__('Attendance Allowance Rate')" required />
            <flux:error name="new_rate" />

            <flux:checkbox wire:model="sync_payroll_custom_rate" :label="__('Also sync this rate to Payroll custom rate (if Payroll Profile exists)')" />

            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">
                    {{ __('Save Rate') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Confirm Apply Institution Default Modal -->
    <flux:modal name="apply-default-rate-modal" class="w-[calc(100vw-2rem)] max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Apply Institution Default Rate?') }}</flux:heading>
                <flux:subheading>
                    {{ __('This will update all active lecturers whose Attendance Allowance is currently ₦0.00 to the institution default of') }}
                    <strong>₦{{ number_format((float) ($activeInstitution?->default_allowance ?? 0), 2) }}</strong>.
                </flux:subheading>
            </div>

            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" wire:click="applyInstitutionDefault" wire:loading.attr="disabled" class="w-full sm:w-auto">
                    {{ __('Apply Default') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
