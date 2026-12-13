<?php

use App\Models\AcademicSession;
use App\Models\Invoice;
use App\Models\StudentInvoice;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Invoices')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'all';
    public ?int $sessionFilter = null;
    public ?int $institutionFilter = null;
    public ?int $departmentFilter = null;

    public ?int $deletingId = null;
    public array $scopedDepartmentIds = [];

    public function invoices()
    {
        $user = auth()->user();
        
        return Invoice::query()
            ->when($this->search, fn ($q) => $q->where('title', 'like', '%'.$this->search.'%'))
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->sessionFilter, fn ($q) => $q->where('academic_session_id', $this->sessionFilter))
            ->when($user->hasRole('Super Admin') && $this->institutionFilter, fn ($q) => $q->where('institution_id', $this->institutionFilter))
            ->when(!$user->hasRole('Super Admin'), fn ($q) => $q->where('institution_id', $user->institution_id))
            ->when($this->departmentFilter, fn ($q) => $q->where('department_id', $this->departmentFilter))
            ->when(!$this->departmentFilter && !empty($this->scopedDepartmentIds), fn ($q) => $q->whereIn('department_id', $this->scopedDepartmentIds))
            ->with(['academicSession', 'items', 'institution', 'department', 'program'])
            ->withCount(['items', 'studentInvoices'])
            ->withSum('studentInvoices', 'amount_paid')
            ->withSum('studentInvoices', 'balance')
            ->latest()
            ->paginate(10);
    }

    public function getStats(): array
    {
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');

        $query = StudentInvoice::query()
            ->has('invoice')
            ->when($isSuperAdmin && $this->institutionFilter, fn ($q) => $q->where('institution_id', $this->institutionFilter))
            ->when(! $isSuperAdmin, fn ($q) => $q->where('institution_id', $user->institution_id))
            ->when($this->departmentFilter, fn ($q) => $q->whereHas('invoice', fn ($iq) => $iq->where('department_id', $this->departmentFilter)))
            ->when(!$this->departmentFilter && !empty($this->scopedDepartmentIds), fn ($q) => $q->whereHas('invoice', fn ($iq) => $iq->whereIn('department_id', $this->scopedDepartmentIds)));

        $totalInvoiced = (float) (clone $query)->sum('total_amount');
        $totalPaid = (float) (clone $query)->sum('amount_paid');

        return [
            'total_invoiced' => $totalInvoiced,
            'total_paid' => $totalPaid,
            'outstanding' => $totalInvoiced - $totalPaid,
        ];
    }

    public function confirmDelete($id): void
    {
        Gate::authorize('invoices.delete');

        $user = auth()->user();
        $invoice = Invoice::query()
            ->when(! $user->hasRole('Super Admin'), fn ($q) => $q->where('institution_id', $user->institution_id))
            ->find($id);

        if (! $invoice) {
            return;
        }

        $this->deletingId = $invoice->id;
        $this->js('$flux.modal("delete-invoice").show()');
    }

    public function delete(): void
    {
        Gate::authorize('invoices.delete');

        if ($this->deletingId) {
            $user = auth()->user();
            $invoice = Invoice::query()
                ->when(! $user->hasRole('Super Admin'), fn ($q) => $q->where('institution_id', $user->institution_id))
                ->find($this->deletingId);

            if ($invoice) {
                if ($invoice->studentInvoices()->exists()) {
                    $this->dispatch('notify', [
                        'type' => 'error',
                        'message' => 'Cannot delete template that has already been issued to students. Please delete all student invoices first.',
                    ]);
                } else {
                    DB::transaction(function () use ($invoice): void {
                        $invoice->delete();
                    });

                    $this->dispatch('notify', [
                        'type' => 'success',
                        'message' => 'Invoice template deleted successfully.',
                    ]);
                }
            }
            $this->deletingId = null;
            $this->js('$flux.modal("delete-invoice").close()');
        }
    }
    public function mount(): void
    {
        Gate::authorize('invoices.view');

        $this->sessionFilter = AcademicSession::where('status', 'active')->value('id');

        $user = auth()->user();

        // 1. Check polymorphic scoped roles
        $scopedDeptIds = array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', \App\Models\Department::class),
            $user->getScopedModelIds('Academic Secretary', \App\Models\Department::class),
            $user->getScopedModelIds('Accountant', \App\Models\Department::class)
        ));

        if (!empty($scopedDeptIds)) {
            $this->scopedDepartmentIds = $scopedDeptIds;
            if (count($scopedDeptIds) === 1) {
                $this->departmentFilter = $scopedDeptIds[0];
            }
            return;
        }

        // 2. Fallback: Legacy HOD check
        $staff = \App\Models\Staff::where('email', $user->email)->first();
        if ($staff) {
            $deptIds = \App\Models\Department::where('hod_id', $staff->id)->pluck('id')->toArray();
            if (!empty($deptIds)) {
                $this->scopedDepartmentIds = $deptIds;
                if (count($deptIds) === 1) {
                    $this->departmentFilter = $deptIds[0];
                }
            }
        }
    }

    public function updatedInstitutionFilter()
    {
        $this->departmentFilter = null;
        $this->resetPage();
    }

    public function updatedDepartmentFilter()
    {
        $this->resetPage();
    }

    public function updatedStatusFilter()
    {
        $this->resetPage();
    }

    public function updatedSessionFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }
};
?>

<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <flux:heading size="xl">Invoices</flux:heading>
            <flux:subheading>Manage school fee templates and assignments.</flux:subheading>
        </div>

        @can('invoices.create')
        <flux:button variant="primary" icon="plus" :href="route('cms.invoices.create')" wire:navigate>
            New Invoice
        </flux:button>
        @endcan
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        @php $stats = $this->getStats(); @endphp
        <flux:card class="space-y-1">
            <flux:text size="sm" class="text-zinc-500 uppercase tracking-wider">Total Invoiced</flux:text>
            <flux:heading size="xl">₦{{ number_format($stats['total_invoiced'], 2) }}</flux:heading>
        </flux:card>
        <flux:card class="space-y-1">
            <flux:text size="sm" class="text-zinc-500 uppercase tracking-wider">Total Paid</flux:text>
            <flux:heading size="xl" class="text-green-600">₦{{ number_format($stats['total_paid'], 2) }}</flux:heading>
        </flux:card>
        <flux:card class="space-y-1">
            <flux:text size="sm" class="text-zinc-500 uppercase tracking-wider">Outstanding</flux:text>
            <flux:heading size="xl" class="text-red-600">₦{{ number_format($stats['outstanding'], 2) }}</flux:heading>
        </flux:card>
    </div>

    <div class="flex flex-wrap items-center gap-4">
        <div class="w-full md:w-64">
            <flux:input wire:model.live="search" icon="magnifying-glass" :label="__('Search Invoices')"
                placeholder="Search invoices..." clearable />
        </div>

        @if(auth()->user()->hasRole('Super Admin'))
        <div class="w-full md:w-64">
            <flux:select wire:model.live="institutionFilter" :label="__('Institution')">
                <flux:select.option value="">All Institutions</flux:select.option>
                @foreach(App\Models\Institution::all() as $institution)
                <flux:select.option value="{{ $institution->id }}">{{ $institution->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        @endif

        <div class="w-full md:w-64">
            <flux:select wire:model.live="departmentFilter" :label="__('Department')">
                <flux:select.option value="">All Departments</flux:select.option>
                @php
                $depts = App\Models\Department::query()
                ->when(!empty($this->scopedDepartmentIds), fn($q) => $q->whereIn('id', $this->scopedDepartmentIds))
                ->when(!auth()->user()->hasRole('Super Admin'), fn($q) => $q->where('institution_id',
                auth()->user()->institution_id))
                ->when(auth()->user()->hasRole('Super Admin') && $this->institutionFilter, fn($q) =>
                $q->where('institution_id', $this->institutionFilter))
                ->get();
                @endphp
                @foreach($depts as $dept)
                <flux:select.option value="{{ $dept->id }}">{{ $dept->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="w-full md:w-48">
            <flux:select wire:model.live="sessionFilter" :label="__('Academic Session')">
                <flux:select.option value="">All Sessions</flux:select.option>
                @foreach(AcademicSession::orderByDesc('name')->get() as $academicSession)
                    <flux:select.option value="{{ $academicSession->id }}">{{ $academicSession->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="w-full md:w-48">
            <flux:select wire:model.live="statusFilter" :label="__('Status')">
                <flux:select.option value="all">All Statuses</flux:select.option>
                <flux:select.option value="published">Published</flux:select.option>
                <flux:select.option value="draft">Draft</flux:select.option>
                <flux:select.option value="archived">Archived</flux:select.option>
            </flux:select>
        </div>
    </div>

    @php $paginatedInvoices = $this->invoices(); @endphp
    <flux:card>
        <div class="relative overflow-x-auto">
            <flux:table :paginate="$paginatedInvoices">
                <flux:table.columns>
                    <flux:table.column>Title / Session</flux:table.column>
                    @if(auth()->user()->hasRole('Super Admin'))
                        <flux:table.column>Institution</flux:table.column>
                    @endif
                    <flux:table.column class="text-center">Items</flux:table.column>
                    <flux:table.column>Amount / Summary</flux:table.column>
                    <flux:table.column>Target / Issued</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    <flux:table.column class="text-right"></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($paginatedInvoices as $invoice)
                        <flux:table.row :key="$invoice->id">
                            <flux:table.cell>
                                <div class="inline-flex flex-wrap items-center gap-1.5">
                                    <span class="font-medium text-sm text-zinc-900 dark:text-white">{{ $invoice->title }}</span>
                                    <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60 whitespace-nowrap">{{ $invoice->categoryLabel() }}</span>
                                </div>
                                <flux:text size="sm" class="text-zinc-500">{{ $invoice->academicSession?->name }}</flux:text>
                                @if($invoice->account_number)
                                    <div class="mt-1 flex items-center gap-2">
                                        <flux:badge size="xs" variant="neutral" icon="credit-card" class="text-[9px]">
                                            {{ $invoice->bank_name }}: {{ $invoice->account_number }}
                                        </flux:badge>
                                    </div>
                                @endif
                            </flux:table.cell>
                            @if(auth()->user()->hasRole('Super Admin'))
                                <flux:table.cell>
                                    <flux:text size="sm">{{ $invoice->institution?->acronym ?? $invoice->institution?->name }}
                                    </flux:text>
                                </flux:table.cell>
                            @endif
                            <flux:table.cell class="text-center">
                                <flux:badge size="sm" inset="top bottom">{{ $invoice->items_count }} items</flux:badge>
                            </flux:table.cell>
                            @php
                                $templateAmount = (float) $invoice->items->sum('amount');
                                $issuedCount = (int) $invoice->student_invoices_count;
                                $paidTotal = (float) ($invoice->student_invoices_sum_amount_paid ?? 0);
                                $dueTotal = (float) ($invoice->student_invoices_sum_balance ?? 0);
                            @endphp
                            <flux:table.cell>
                                <flux:text weight="semibold" class="text-zinc-900 dark:text-white">
                                    ₦{{ number_format($templateAmount, 2) }}
                                </flux:text>
                                <div class="mt-0.5 text-xs text-green-600 dark:text-green-400">
                                    {{ __('Paid:') }} ₦{{ number_format($paidTotal, 2) }}
                                </div>
                                <div class="text-xs {{ $dueTotal > 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-500' }}">
                                    {{ __('Due:') }} ₦{{ number_format($dueTotal, 2) }}
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:text size="sm">
                                    @if($invoice->target_type === 'dept')
                                        Dept: {{ $invoice->department?->name ?? 'N/A' }}
                                    @elseif($invoice->target_type === 'program')
                                        Prog: {{ $invoice->program?->name ?? 'N/A' }}
                                    @elseif($invoice->target_type === 'level')
                                        Level: {{ $invoice->level }}
                                    @else
                                        Global
                                    @endif
                                </flux:text>
                                <div class="mt-1">
                                    @can('invoices.manage_students')
                                        <a href="{{ route('cms.invoices.students', $invoice->id) }}" wire:navigate class="inline-flex items-center gap-1 text-xs font-medium text-blue-600 dark:text-blue-400 hover:underline">
                                            {{ number_format($issuedCount) }} {{ Str::plural('student invoice', $issuedCount) }}
                                        </a>
                                    @else
                                        <span class="text-xs text-zinc-500">
                                            {{ number_format($issuedCount) }} {{ Str::plural('student invoice', $issuedCount) }}
                                        </span>
                                    @endcan
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge
                                    :variant="$invoice->status === 'published' ? 'success' : ($invoice->status === 'draft' ? 'neutral' : 'warning')"
                                    size="sm">
                                    {{ ucfirst($invoice->status) }}
                                </flux:badge>
                            </flux:table.cell>
                            <flux:table.cell class="text-right">
                                <flux:dropdown>
                                    <flux:button variant="ghost" icon="ellipsis-horizontal" size="sm" />

                                    <flux:menu>
                                        @can('invoices.edit')
                                            <flux:menu.item icon="pencil-square" :href="route('cms.invoices.edit', $invoice->id)"
                                                wire:navigate>Edit Template</flux:menu.item>
                                        @endcan
                                        @can('invoices.manage_students')
                                            <flux:menu.item icon="users" :href="route('cms.invoices.students', $invoice->id)"
                                                wire:navigate>Manage Student Invoices</flux:menu.item>
                                        @endcan
                                        <flux:menu.separator />
                                        @can('invoices.delete')
                                            <flux:menu.item variant="danger" icon="trash"
                                                wire:click="confirmDelete({{ $invoice->id }})">
                                                Delete
                                            </flux:menu.item>
                                        @endcan
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell :colspan="auth()->user()->hasRole('Super Admin') ? 7 : 6" class="py-12 text-center">
                                <flux:text class="text-zinc-500">No invoices found matching your criteria.</flux:text>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    <flux:modal name="delete-invoice" class="min-w-[400px]">
        @php
            $deletingInvoice = $deletingId ? App\Models\Invoice::withCount('studentInvoices')->find($deletingId) : null;
            $hasIssuedStudents = $deletingInvoice && $deletingInvoice->student_invoices_count > 0;
        @endphp

        <form wire:submit="delete" class="space-y-6">
            <div>
                <flux:heading size="lg">Delete Invoice Template?</flux:heading>
                @if($hasIssuedStudents)
                    <div class="mt-3 p-4 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-lg space-y-2">
                        <p class="text-sm font-semibold text-amber-800 dark:text-amber-200 flex items-center gap-2">
                            Cannot delete template issued to students
                        </p>
                        <p class="text-xs text-amber-700 dark:text-amber-300">
                            This template has already been issued to <strong>{{ $deletingInvoice->student_invoices_count }}</strong> student(s). You must delete all student invoices before deleting this template.
                        </p>
                        <div class="pt-1">
                            <flux:button size="sm" variant="subtle" icon="users" :href="route('cms.invoices.students', $deletingInvoice->id)" wire:navigate>
                                Manage & Delete Student Invoices
                            </flux:button>
                        </div>
                    </div>
                @else
                    <flux:subheading>This action cannot be undone. You can only delete templates that haven't been issued to
                        students yet.</flux:subheading>
                @endif
            </div>

            <div class="flex items-center justify-end gap-3">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                @if(!$hasIssuedStudents)
                    <flux:button type="submit" variant="danger">Delete Template</flux:button>
                @endif
            </div>
        </form>
    </flux:modal>
</div>