<?php

use App\Models\Applicant;
use App\Models\Institution;
use App\Models\Program;
use App\Services\AdmissionService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Manage Applications')] #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $statusFilter = '';
    public string $institutionFilter = '';
    public string $programFilter = '';
    public ?int $deletingApplicantId = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingInstitutionFilter(): void
    {
        $this->resetPage();
        $this->programFilter = '';
    }

    public function mount(): void
    {
        Gate::authorize('applications.view');

        $user = auth()->user();

        // Lock institution filter for any non-Super Admin user tied to an institution
        if (! $user->hasRole('Super Admin') && $user->institution_id) {
            $this->institutionFilter = (string) $user->institution_id;
        }
    }

    public function confirmDeleteApplicant(int $applicantId): void
    {
        Gate::authorize('applications.delete');

        $applicant = Applicant::find($applicantId);
        if (! $applicant) {
            return;
        }

        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $applicant->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized. This application belongs to another institution.');
        }

        $this->deletingApplicantId = $applicant->id;
        $this->js('$flux.modal("delete-applicant-modal").show()');
    }

    public function deleteApplicant(AdmissionService $admissionService): void
    {
        Gate::authorize('applications.delete');

        $applicant = $this->deletingApplicantId ? Applicant::find($this->deletingApplicantId) : null;
        if (! $applicant) {
            $this->deletingApplicantId = null;
            $this->js('$flux.modal("delete-applicant-modal").close()');

            return;
        }

        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $applicant->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized. This application belongs to another institution.');
        }

        try {
            $appNo = $applicant->application_number;
            $admissionService->deleteApplicant($applicant);
            $this->dispatch('notify', [
                'type' => 'success',
                'message' => __('Application :ref deleted successfully.', ['ref' => $appNo]),
            ]);
        } catch (\DomainException $e) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);
        }

        $this->deletingApplicantId = null;
        $this->js('$flux.modal("delete-applicant-modal").close()');
    }

    public function with(): array
    {
        $user = auth()->user();

        $query = Applicant::with(['institution', 'program', 'applicationForm', 'studentInvoices']);

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('application_number', 'like', '%' . $this->search . '%')
                  ->orWhere('full_name', 'like', '%' . $this->search . '%')
                  ->orWhere('email', 'like', '%' . $this->search . '%');
            });
        }

        if ($this->statusFilter) {
            $query->where('admission_status', $this->statusFilter);
        }

        if (! $user->hasRole('Super Admin') && $user->institution_id) {
            $query->where('institution_id', $user->institution_id);
        } elseif ($this->institutionFilter) {
            $query->where('institution_id', $this->institutionFilter);
        }

        if ($this->programFilter) {
            $query->where('program_id', $this->programFilter);
        }

        $programs = [];
        $effectiveInstitutionId = (! $user->hasRole('Super Admin') && $user->institution_id)
            ? $user->institution_id
            : $this->institutionFilter;

        if ($effectiveInstitutionId) {
            $programs = Program::where('institution_id', $effectiveInstitutionId)->get();
        }

        return [
            'applicants' => $query->latest()->paginate(15),
            'institutions' => Institution::all(),
            'programs' => $programs,
            'isSuperAdmin' => $user->hasRole('Super Admin'),
            'canDelete' => $user->can('applications.delete'),
        ];
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <flux:heading size="xl">{{ __('Manage Applications') }}</flux:heading>
            <flux:subheading>{{ __('Review and process admission applications.') }}</flux:subheading>
        </div>
        @can('applications.notify')
            <div class="flex items-center gap-2">
                <flux:button variant="outline" icon="document-text" :href="route('cms.admissions.issue-notification')" wire:navigate>
                    {{ __('Issue admission notification') }}
                </flux:button>
            </div>
        @endcan
    </div>

    <!-- Filters -->
    <flux:card>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="{{ __('Search names, emails, app #...') }}" />
            
            @if($isSuperAdmin)
            <flux:select wire:model.live="institutionFilter" placeholder="{{ __('All Institutions') }}">
                <flux:select.option value="">{{ __('All Institutions') }}</flux:select.option>
                @foreach($institutions as $inst)
                    <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                @endforeach
            </flux:select>
            @endif

            <flux:select wire:model.live="programFilter" placeholder="{{ __('All Programs') }}" :disabled="empty($programs) && $isSuperAdmin">
                <flux:select.option value="">{{ __('All Programs') }}</flux:select.option>
                @foreach($programs as $prog)
                    <flux:select.option :value="$prog->id">{{ $prog->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="statusFilter" placeholder="{{ __('All Statuses') }}">
                <flux:select.option value="">{{ __('All Statuses') }}</flux:select.option>
                <flux:select.option value="pending">{{ __('Pending (No Credentials)') }}</flux:select.option>
                <flux:select.option value="under_review">{{ __('Under Review (Credentials Submitted)') }}</flux:select.option>
                <flux:select.option value="admitted">{{ __('Admitted') }}</flux:select.option>
                <flux:select.option value="rejected">{{ __('Rejected') }}</flux:select.option>
            </flux:select>
        </div>
    </flux:card>

    <!-- Data Table -->
    <flux:card>
        <div class="relative overflow-x-auto">
            <flux:table :paginate="$applicants">
                <flux:table.columns>
                    <flux:table.column>{{ __('Applicant') }}</flux:table.column>
                    <flux:table.column>{{ __('App. No.') }}</flux:table.column>
                    <flux:table.column>{{ __('Program') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column>{{ __('Fees') }}</flux:table.column>
                    <flux:table.column>{{ __('Date') }}</flux:table.column>
                    <flux:table.column class="text-right">{{ __('Actions') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($applicants as $applicant)
                        <flux:table.row :key="$applicant->id">
                            <flux:table.cell>
                                <div class="flex items-center gap-3">
                                    <div class="size-9 rounded-lg bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 overflow-hidden flex items-center justify-center shrink-0">
                                        @if($applicant->photo)
                                            <img src="{{ $applicant->photo }}" alt="{{ $applicant->full_name }}" class="size-full object-cover" />
                                        @else
                                            <flux:icon.user class="size-4 text-zinc-400" />
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $applicant->full_name }}</div>
                                        <div class="text-xs text-zinc-500">{{ $applicant->email }}</div>
                                    </div>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <span class="font-mono text-sm">{{ $applicant->application_number }}</span>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="text-sm">
                                    <div>{{ $applicant->program->name }}</div>
                                    @if($isSuperAdmin)
                                        <div class="text-xs text-zinc-500">{{ $applicant->institution->acronym }}</div>
                                    @endif
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge color="{{ match($applicant->admission_status) {
                                    'admitted' => 'success',
                                    'under_review' => 'blue',
                                    'rejected' => 'danger',
                                    default => 'zinc',
                                } }}" size="sm">
                                    {{ ucfirst(str_replace('_', ' ', $applicant->admission_status)) }}
                                </flux:badge>
                            </flux:table.cell>
                            <flux:table.cell>
                                @if($applicant->admission_status === 'admitted')
                                    @php
                                        $inv = $applicant->studentInvoices->first();
                                        $pct = ($inv && $inv->total_amount > 0) ? round(($inv->amount_paid / $inv->total_amount) * 100) : 0;
                                    @endphp
                                    @if($applicant->enrolled_at)
                                        <flux:badge color="green" size="sm" icon="check-circle">{{ __('Enrolled') }}</flux:badge>
                                    @elseif($pct >= 50)
                                        <div class="flex items-center gap-1.5">
                                            <flux:badge color="lime" size="sm" icon="check">{{ __('Ready') }}</flux:badge>
                                            <span class="text-xs text-zinc-500">{{ $pct }}%</span>
                                        </div>
                                    @elseif($inv)
                                        <div class="w-24">
                                            <div class="w-full bg-zinc-200 dark:bg-zinc-700 rounded-full h-1.5 mb-0.5">
                                                <div class="bg-amber-400 h-1.5 rounded-full" style="width: {{ $pct }}%"></div>
                                            </div>
                                            <span class="text-xs text-zinc-500">{{ $pct }}% paid</span>
                                        </div>
                                    @else
                                        <span class="text-xs text-zinc-400">{{ __('No invoice') }}</span>
                                    @endif
                                @else
                                    <span class="text-zinc-300 dark:text-zinc-600">—</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="text-zinc-500">
                                {{ $applicant->created_at->format('M j, Y') }}
                            </flux:table.cell>
                            <flux:table.cell class="text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <flux:button size="sm" variant="subtle" href="{{ route('cms.admissions.show', $applicant) }}" icon="eye" wire:navigate>{{ __('Review') }}</flux:button>
                                    @if($canDelete)
                                        <flux:button size="sm" variant="ghost" color="red" icon="trash" wire:click="confirmDeleteApplicant({{ $applicant->id }})" title="{{ __('Delete Application') }}" />
                                    @endif
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="7" class="py-12 text-center text-zinc-500 dark:text-zinc-400">
                                {{ __('No applications found matching your criteria.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    @if($canDelete)
        <flux:modal name="delete-applicant-modal" class="w-full max-w-md">
            <form wire:submit="deleteApplicant" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Delete Application?') }}</flux:heading>
                    <flux:subheading>{{ __('Only abandoned unpaid, rejected, or already-enrolled applications can be deleted. Enrolled students retain their invoices, payments, and receipts.') }}</flux:subheading>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="danger" wire:loading.attr="disabled">
                        {{ __('Delete Application') }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
