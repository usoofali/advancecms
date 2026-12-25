<?php

use App\Models\Applicant;
use App\Models\ApplicantCredential;
use App\Models\Invoice;
use App\Models\Program;
use App\Models\StudentInvoice;
use App\Services\AdmissionService;
use App\Services\StudentPaymentService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Review Application')] #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public Applicant $applicant;

    public ?ApplicantCredential $credentials = null;

    public string $rejectionReason = '';

    // Change Program modal state
    public ?int $newProgramId = null;

    public ?int $selectedProgramInvoiceId = null;

    public string $programChangeReason = '';

    public bool $reconcileProgramInvoice = true;

    public bool $notifyApplicantOnProgramChange = false;

    // Admit modal state
    public ?int $admitInvoiceId = null;

    // Manual Invoice Payment modal state (parity with students.show)
    public ?int $recordingStudentInvoiceId = null;

    public string|float|int $paymentAmount = '';

    public string $paymentMethod = 'cash';

    public string $paymentReference = '';

    public string $paymentOutcome = 'paid';

    public function mount(Applicant $applicant): void
    {
        Gate::authorize('applications.view');

        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $applicant->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized. This application belongs to another institution.');
        }

        $this->applicant = $applicant->load(['institution', 'program', 'applicationForm', 'admissionPin']);
        $this->credentials = ApplicantCredential::where('applicant_id', $this->applicant->id)->first();
    }

    public function updatedNewProgramId($value): void
    {
        $this->selectedProgramInvoiceId = null;

        if (! $value) {
            return;
        }

        $program = Program::query()
            ->where('institution_id', $this->applicant->institution_id)
            ->find($value);

        if (! $program) {
            return;
        }

        $invoices = app(AdmissionService::class)->availableRegistrationInvoicesForProgram(
            (int) $this->applicant->institution_id,
            $this->applicant->applicationForm?->academic_session_id,
            $program,
        );

        $this->selectedProgramInvoiceId = $invoices->first()?->id;
    }

    public function openChangeProgramModal(): void
    {
        Gate::authorize('applications.change_program');

        if ($this->applicant->enrolled_at !== null) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Cannot change program after the applicant has been enrolled as a student.'),
            ]);

            return;
        }

        $this->resetValidation();
        $this->newProgramId = (int) $this->applicant->program_id;
        $this->updatedNewProgramId($this->newProgramId);
        $this->programChangeReason = '';
        $this->reconcileProgramInvoice = true;
        $this->notifyApplicantOnProgramChange = false;

        $this->js('$flux.modal("change-program-modal").show()');
    }

    public function openAdmitModal(AdmissionService $admissionService): void
    {
        Gate::authorize('applications.approve');

        $this->resetValidation();
        $this->admitInvoiceId = $admissionService->resolveAdmissionInvoice($this->applicant)?->id;

        $this->js('$flux.modal("admit-modal").show()');
    }

    public function changeProgram(AdmissionService $admissionService): void
    {
        Gate::authorize('applications.change_program');

        if ($this->applicant->enrolled_at !== null) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Cannot change program after the applicant has been enrolled as a student.'),
            ]);
            $this->js('$flux.modal("change-program-modal").close()');

            return;
        }

        $this->validate([
            'newProgramId' => [
                'required',
                Rule::exists('programs', 'id')->where(function ($query) {
                    $query->where('institution_id', $this->applicant->institution_id)
                        ->where('status', 'active');
                }),
            ],
            'programChangeReason' => ['nullable', 'string', 'max:500'],
            'reconcileProgramInvoice' => ['boolean'],
            'notifyApplicantOnProgramChange' => ['boolean'],
        ], [
            'newProgramId.exists' => __('Selected program must be an active program in this institution.'),
        ]);

        $newProgram = Program::findOrFail($this->newProgramId);
        $selectedInvoice = $this->selectedProgramInvoiceId
            ? Invoice::query()->where('institution_id', $this->applicant->institution_id)->find($this->selectedProgramInvoiceId)
            : null;

        try {
            $result = $admissionService->changeProgram(
                applicant: $this->applicant,
                newProgram: $newProgram,
                reconcileInvoice: $this->reconcileProgramInvoice,
                reason: $this->programChangeReason !== '' ? $this->programChangeReason : null,
                notifyApplicant: $this->notifyApplicantOnProgramChange,
                selectedInvoice: $selectedInvoice,
            );
        } catch (\DomainException $e) {
            $this->addError('newProgramId', $e->getMessage());
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);

            return;
        }

        $this->applicant = $this->applicant->fresh(['institution', 'program', 'applicationForm', 'admissionPin']);
        $this->js('$flux.modal("change-program-modal").close()');

        $message = $result['invoice_action'] === 'no_change'
            ? __('No program change was needed.')
            : __('Applicant program updated to :program successfully.', ['program' => $newProgram->name]);

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $message,
        ]);
    }

    public function openRecordPaymentModal(int $studentInvoiceId): void
    {
        Gate::authorize('payments.verify');

        $studentInvoice = StudentInvoice::query()
            ->with(['invoice', 'payments'])
            ->where('applicant_id', $this->applicant->id)
            ->find($studentInvoiceId);

        if (! $studentInvoice) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Admission invoice not found.'),
            ]);

            return;
        }

        if ($studentInvoice->isOrphan()) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Cannot record a payment for an orphaned invoice.'),
            ]);

            return;
        }

        if ($studentInvoice->status === 'cancelled') {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Cannot record a payment for a cancelled invoice.'),
            ]);

            return;
        }

        if (round((float) $studentInvoice->balance, 2) <= 0) {
            $this->dispatch('notify', [
                'type' => 'warning',
                'message' => __('This invoice is already fully paid.'),
            ]);

            return;
        }

        $this->resetValidation();
        $this->recordingStudentInvoiceId = $studentInvoice->id;
        $this->paymentAmount = (float) $studentInvoice->balance;
        $this->paymentMethod = 'cash';
        $this->paymentReference = '';
        $this->paymentOutcome = 'paid';

        $this->js('$flux.modal("record-applicant-payment").show()');
    }

    public function saveApplicantPayment(StudentPaymentService $paymentService): void
    {
        Gate::authorize('payments.verify');

        $studentInvoice = $this->recordingStudentInvoiceId
            ? StudentInvoice::query()
                ->with('invoice')
                ->where('applicant_id', $this->applicant->id)
                ->find($this->recordingStudentInvoiceId)
            : null;

        if (! $studentInvoice || $studentInvoice->isOrphan() || $studentInvoice->status === 'cancelled' || round((float) $studentInvoice->balance, 2) <= 0) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('This invoice cannot accept payments.'),
            ]);
            $this->recordingStudentInvoiceId = null;
            $this->js('$flux.modal("record-applicant-payment").close()');

            return;
        }

        $maxAmount = round((float) $studentInvoice->balance, 2);
        $this->paymentReference = trim($this->paymentReference);

        $rules = [
            'paymentAmount' => ['required', 'numeric', 'min:1', 'max:'.$maxAmount],
            'paymentMethod' => ['required', Rule::in(['cash', 'bank_transfer', 'pos', 'opay', 'paystack'])],
            'paymentReference' => ['nullable', 'string', 'max:255'],
            'paymentOutcome' => ['required', Rule::in(['pending', 'paid'])],
        ];

        if ($this->paymentReference !== '') {
            $rules['paymentReference'][] = Rule::unique('payments', 'reference');
        }

        $this->validate($rules);

        try {
            $paymentService->recordPayment(
                studentInvoice: $studentInvoice,
                amount: (float) $this->paymentAmount,
                paymentMethod: $this->paymentMethod,
                reference: $this->paymentReference !== '' ? $this->paymentReference : null,
                markAsPaid: $this->paymentOutcome === 'paid',
            );
        } catch (\InvalidArgumentException $e) {
            $this->addError('paymentAmount', $e->getMessage());

            return;
        }

        $outcome = $this->paymentOutcome;
        $this->recordingStudentInvoiceId = null;
        $this->paymentAmount = '';
        $this->paymentReference = '';
        $this->applicant = $this->applicant->fresh(['institution', 'program', 'applicationForm', 'admissionPin']);
        $this->js('$flux.modal("record-applicant-payment").close()');

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $outcome === 'paid'
                ? __('Payment recorded and verified successfully.')
                : __('Pending payment recorded successfully.'),
        ]);
    }

    public function admitApplicant(AdmissionService $admissionService)
    {
        Gate::authorize('applications.approve');

        $selectedInvoice = $this->admitInvoiceId
            ? Invoice::query()->where('institution_id', $this->applicant->institution_id)->find($this->admitInvoiceId)
            : null;

        try {
            $admissionService->admit($this->applicant, $selectedInvoice);

            session()->flash('success', 'Applicant admitted successfully! Admission letter and fees invoice have been generated.');

            return redirect()->route('cms.admissions.index');
        } catch (\Exception $e) {
            $this->js('$flux.modal("admit-modal").close()');
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Failed to admit applicant: '.$e->getMessage()]);

            return;
        }
    }

    public function rejectApplicant(AdmissionService $admissionService)
    {
        Gate::authorize('applications.approve');

        $this->validate([
            'rejectionReason' => 'required|string|max:500',
        ]);

        try {
            $admissionService->reject($this->applicant, $this->rejectionReason);

            session()->flash('success', 'Applicant rejected and notified with reason.');

            return redirect()->route('cms.admissions.index');
        } catch (\Exception $e) {
            $this->js('$flux.modal("reject-modal").close()');
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Failed to reject applicant: '.$e->getMessage()]);

            return;
        }
    }

    public function deleteApplicant(AdmissionService $admissionService)
    {
        Gate::authorize('applications.delete');

        try {
            $appNo = $this->applicant->application_number;
            $admissionService->deleteApplicant($this->applicant);

            session()->flash('success', "Application {$appNo} deleted successfully.");

            return redirect()->route('cms.admissions.index');
        } catch (\DomainException $e) {
            $this->js('$flux.modal("delete-applicant-modal").close()');
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function enrollApplicant(AdmissionService $admissionService)
    {
        Gate::authorize('applicants.enroll');

        try {
            $student = $admissionService->enrollApplicant($this->applicant);
            $this->js('$flux.modal("enroll-modal").close()');
            $this->dispatch('notify', ['type' => 'success', 'message' => "Applicant enrolled successfully! Matric number: {$student->matric_number}"]);
        } catch (\Exception $e) {
            $this->js('$flux.modal("enroll-modal").close()');
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Failed to enroll applicant: '.$e->getMessage()]);
        }

        $this->applicant = $this->applicant->fresh(['institution', 'program', 'applicationForm', 'admissionPin']);
    }

    public function with(AdmissionService $admissionService): array
    {
        $admissionInvoice = $this->applicant->studentInvoices()
            ->where('status', '!=', 'cancelled')
            ->with(['invoice.semester', 'payments.receipt'])
            ->latest()
            ->first();

        $feesPaid = $admissionInvoice ? (float) $admissionInvoice->amount_paid : 0.0;
        $feesTotal = $admissionInvoice ? (float) $admissionInvoice->total_amount : 0.0;
        $feePercent = $feesTotal > 0 ? round(($feesPaid / $feesTotal) * 100, 1) : 0;
        $meetsEnrollmentThreshold = $admissionService->meetsEnrollmentThreshold($this->applicant);

        $user = auth()->user();
        $canChangeProgram = $user->can('applications.change_program');
        $canVerifyPayments = $user->can('payments.verify');

        $availablePrograms = ($canChangeProgram && $this->applicant->enrolled_at === null)
            ? Program::query()
                ->where('institution_id', $this->applicant->institution_id)
                ->where('status', 'active')
                ->orderBy('name')
                ->get()
            : collect();

        $selectedStudentInvoice = ($canVerifyPayments && $this->recordingStudentInvoiceId)
            ? StudentInvoice::query()
                ->with(['invoice.semester', 'payments'])
                ->where('applicant_id', $this->applicant->id)
                ->find($this->recordingStudentInvoiceId)
            : null;

        $selectedTargetProgram = ($canChangeProgram && $this->newProgramId)
            ? Program::query()->where('institution_id', $this->applicant->institution_id)->find($this->newProgramId)
            : null;

        $programInvoices = $selectedTargetProgram
            ? $admissionService->availableRegistrationInvoicesForProgram(
                (int) $this->applicant->institution_id,
                $this->applicant->applicationForm?->academic_session_id,
                $selectedTargetProgram,
            )
            : collect();

        $admitInvoices = ($user->can('applications.approve') && $this->applicant->program)
            ? $admissionService->availableRegistrationInvoicesForProgram(
                (int) $this->applicant->institution_id,
                $this->applicant->applicationForm?->academic_session_id,
                $this->applicant->program,
            )
            : collect();

        return [
            'canApprove' => $user->can('applications.approve'),
            'canEnroll' => $user->can('applicants.enroll'),
            'canPrintLetter' => $user->can('applications.print_letter'),
            'canChangeProgram' => $canChangeProgram,
            'canVerifyPayments' => $canVerifyPayments,
            'canDelete' => $user->can('applications.delete'),
            'availablePrograms' => $availablePrograms,
            'programInvoices' => $programInvoices,
            'admitInvoices' => $admitInvoices,
            'admissionInvoice' => $admissionInvoice,
            'selectedStudentInvoice' => $selectedStudentInvoice,
            'feesPaid' => $feesPaid,
            'feesTotal' => $feesTotal,
            'feePercent' => $feePercent,
            'meetsEnrollmentThreshold' => $meetsEnrollmentThreshold,
        ];
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div class="flex items-center gap-4">
            <flux:button variant="subtle" icon="arrow-left" :href="route('cms.admissions.index')" class="hidden sm:flex" wire:navigate />
            <div>
                <div class="flex items-center gap-3">
                    <flux:heading size="xl">{{ __('Review Application') }}</flux:heading>
                    <flux:badge color="{{ match($applicant->admission_status) {
                        'admitted' => 'success',
                        'under_review' => 'blue',
                        'rejected' => 'danger',
                        default => 'zinc',
                    } }}">
                        {{ ucfirst(str_replace('_', ' ', $applicant->admission_status)) }}
                    </flux:badge>
                </div>
                <flux:subheading>{{ __('Application #') }}{{ $applicant->application_number }} - {{ $applicant->program?->name }}</flux:subheading>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($canChangeProgram && ! $applicant->enrolled_at)
                <flux:button variant="outline" icon="arrows-right-left" wire:click="openChangeProgramModal">
                    {{ __('Change Program') }}
                </flux:button>
            @endif

            @if($canDelete)
                <flux:modal.trigger name="delete-applicant-modal">
                    <flux:button variant="ghost" color="red" icon="trash">
                        {{ __('Delete') }}
                    </flux:button>
                </flux:modal.trigger>
            @endif

            @if($applicant->enrolled_at)
                <flux:badge color="green" size="lg" icon="check-circle">{{ __('Enrolled') }}</flux:badge>
                @if($canPrintLetter)
                    <flux:button variant="primary" icon="printer" href="{{ route('applicant.admission-letter', $applicant) }}" target="_blank">{{ __('Print Admission Letter') }}</flux:button>
                @endif
            @elseif($applicant->admission_status === 'admitted')
                @if($canPrintLetter)
                    <flux:button variant="primary" icon="printer" href="{{ route('applicant.admission-letter', $applicant) }}" target="_blank">{{ __('Print Admission Letter') }}</flux:button>
                @endif
                @if($canEnroll)
                    @if($meetsEnrollmentThreshold)
                        <flux:modal.trigger name="enroll-modal">
                            <flux:button variant="primary" icon="academic-cap">{{ __('Enroll as Student') }}</flux:button>
                        </flux:modal.trigger>
                    @else
                        <flux:button variant="primary" icon="academic-cap" disabled title="{{ __('Applicant must pay at least 50% of the admission fee before enrollment.') }}">{{ __('Enroll as Student') }}</flux:button>
                    @endif
                @endif
            @elseif($canApprove && $applicant->admission_status === 'under_review')
                <flux:modal.trigger name="reject-modal">
                    <flux:button variant="danger" icon="x-mark">{{ __('Reject') }}</flux:button>
                </flux:modal.trigger>

                <flux:button variant="primary" icon="check" wire:click="openAdmitModal">{{ __('Admit Applicant') }}</flux:button>
            @endif
        </div>
    </div>

    {{-- Delete Applicant Modal --}}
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

    {{-- Change Program Modal --}}
    @if($canChangeProgram && ! $applicant->enrolled_at)
    <flux:modal name="change-program-modal" class="w-full max-w-md">
        <form wire:submit="changeProgram" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Change Applicant Program') }}</flux:heading>
                <flux:subheading>{{ __('Reassign this applicant to another active program in the same institution.') }}</flux:subheading>
            </div>

            <div class="rounded-xl bg-zinc-50 dark:bg-zinc-900 p-3.5 border border-zinc-200 dark:border-zinc-700/60 text-xs space-y-1.5">
                <div class="flex justify-between gap-2">
                    <span class="text-zinc-500">{{ __('Current Program') }}</span>
                    <span class="font-semibold text-zinc-900 dark:text-zinc-100 text-right">{{ $applicant->program?->name }}</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-zinc-500">{{ __('Admission Status') }}</span>
                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ ucfirst(str_replace('_', ' ', $applicant->admission_status)) }}</span>
                </div>
                @if($admissionInvoice)
                    <div class="flex justify-between gap-2 pt-1.5 border-t border-zinc-200 dark:border-zinc-800">
                        <span class="text-zinc-500">{{ __('Registration Invoice Paid') }}</span>
                        <span class="font-semibold text-zinc-900 dark:text-zinc-100">
                            ₦{{ number_format($feesPaid, 2) }} / ₦{{ number_format($feesTotal, 2) }}
                        </span>
                    </div>
                @endif
            </div>

            <flux:field>
                <flux:label>{{ __('Target Program') }}</flux:label>
                <flux:select wire:model.live="newProgramId" required>
                    <flux:select.option value="">{{ __('Select program...') }}</flux:select.option>
                    @foreach($availablePrograms as $prog)
                        <flux:select.option :value="$prog->id">{{ $prog->name }} ({{ $prog->acronym }})</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="newProgramId" />
            </flux:field>

            @if($newProgramId)
                <flux:field>
                    <flux:label>{{ __('Registration Fee Invoice for Selected Program') }}</flux:label>
                    @if($programInvoices->isNotEmpty())
                        <flux:select wire:model="selectedProgramInvoiceId">
                            <flux:select.option value="">{{ __('Auto-select compatible invoice') }}</flux:select.option>
                            @foreach($programInvoices as $inv)
                                <flux:select.option :value="$inv->id">
                                    {{ $inv->title }} — ₦{{ number_format((float) $inv->total_amount, 2) }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                    @else
                        <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 p-3 text-xs text-amber-800 dark:text-amber-200">
                            {{ __('No published registration fee invoice found for this program in the current session. Create and publish one before admitting this applicant.') }}
                            <a href="{{ route('cms.invoices.create') }}" target="_blank" class="underline font-semibold ml-1">{{ __('Create invoice') }}</a>
                        </div>
                    @endif
                    <flux:error name="selectedProgramInvoiceId" />
                </flux:field>
            @endif

            <flux:field>
                <flux:label>{{ __('Reason for Change (Optional)') }}</flux:label>
                <flux:textarea wire:model="programChangeReason" rows="2" :placeholder="__('e.g. Adjusted to match O-Level subject requirements')" />
                <flux:error name="programChangeReason" />
            </flux:field>

            @if($applicant->admission_status === 'admitted')
                <div class="space-y-3 pt-1">
                    <flux:checkbox wire:model="reconcileProgramInvoice" :label="__('Reconcile registration invoice for the new program')" />
                    <flux:checkbox wire:model="notifyApplicantOnProgramChange" :label="__('Re-send admission email notification to applicant')" />
                </div>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                    {{ __('Save Program Change') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
    @endif

    {{-- Record Applicant Payment Modal (parity with students.show) --}}
    @if($canVerifyPayments)
    <flux:modal name="record-applicant-payment" variant="filled" class="w-full max-w-md">
        <form wire:submit="saveApplicantPayment" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Record Registration Payment') }}</flux:heading>
                <flux:subheading>{{ __('Enter the manual payment details and choose whether to mark it as paid immediately or pending verification.') }}</flux:subheading>
            </div>

            @if ($selectedStudentInvoice)
                <div class="rounded-xl bg-zinc-50 dark:bg-zinc-900 p-4 border border-zinc-200 dark:border-zinc-700/60 text-xs space-y-2">
                    <div class="font-semibold text-sm text-zinc-900 dark:text-white break-words">
                        {{ $selectedStudentInvoice->invoice?->title }}
                    </div>
                    <div class="flex justify-between items-center gap-2 text-zinc-500">
                        <span>{{ __('Total Amount') }}</span>
                        <span class="font-semibold text-zinc-900 dark:text-zinc-100">₦{{ number_format((float) $selectedStudentInvoice->total_amount, 2) }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-2 text-zinc-500">
                        <span>{{ __('Already Paid') }}</span>
                        <span class="font-semibold text-green-600 dark:text-green-400">₦{{ number_format((float) $selectedStudentInvoice->amount_paid, 2) }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-2 pt-2 border-t border-zinc-200 dark:border-zinc-800">
                        <span class="font-medium text-zinc-600 dark:text-zinc-300">{{ __('Remaining Balance (Max Payable)') }}</span>
                        <span class="font-bold text-red-600 dark:text-red-400">₦{{ number_format((float) $selectedStudentInvoice->balance, 2) }}</span>
                    </div>
                </div>

                @php $pendingPaymentsTotal = (float) $selectedStudentInvoice->payments->where('status', 'pending')->sum('amount_paid'); @endphp
                @if ($pendingPaymentsTotal > 0)
                    <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 p-3 text-xs text-amber-800 dark:text-amber-200">
                        {{ __('Note: There is already ₦:amount in pending payment(s) awaiting verification on this invoice.', ['amount' => number_format($pendingPaymentsTotal, 2)]) }}
                    </div>
                @endif
            @endif

            <flux:field>
                <flux:label>{{ __('Amount to Pay (₦)') }}</flux:label>
                <flux:input type="number" wire:model="paymentAmount" prefix="₦" step="0.01" min="1" :max="$selectedStudentInvoice?->balance" required />
                <flux:error name="paymentAmount" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Payment Method') }}</flux:label>
                <flux:select wire:model="paymentMethod" required>
                    <flux:select.option value="cash">{{ __('Cash (Bursary)') }}</flux:select.option>
                    <flux:select.option value="bank_transfer">{{ __('Bank Transfer / Deposit') }}</flux:select.option>
                    <flux:select.option value="pos">{{ __('POS Terminal') }}</flux:select.option>
                    <flux:select.option value="opay">{{ __('OPay') }}</flux:select.option>
                    <flux:select.option value="paystack">{{ __('Paystack') }}</flux:select.option>
                </flux:select>
                <flux:error name="paymentMethod" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Payment Reference (Optional)') }}</flux:label>
                <flux:input wire:model="paymentReference" :placeholder="__('Auto-generated if left blank')" />
                <flux:error name="paymentReference" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Payment Status') }}</flux:label>
                <flux:select wire:model="paymentOutcome" required>
                    <flux:select.option value="paid">{{ __('Paid (Verify Immediately & Issue Receipt)') }}</flux:select.option>
                    <flux:select.option value="pending">{{ __('Pending Verification') }}</flux:select.option>
                </flux:select>
                <flux:error name="paymentOutcome" />
            </flux:field>

            <div class="flex items-center justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                    {{ __('Save Payment') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
    @endif

    <!-- Enroll Modal -->
    <flux:modal name="enroll-modal" class="md:w-96">
        <form wire:submit="enrollApplicant" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Enroll as Student') }}</flux:heading>
                <flux:subheading>{!! __('You are about to enroll <strong>:name</strong> into <strong>:program</strong>.', ['name' => $applicant->full_name, 'program' => $applicant->program->name]) !!}</flux:subheading>
            </div>

            <div class="p-4 bg-blue-50 dark:bg-blue-900/20 text-blue-800 dark:text-blue-200 text-sm rounded-lg border border-blue-200 dark:border-blue-800 space-y-1">
                <div class="font-semibold">{{ __('Fees Summary') }}</div>
                <div>{{ __('Total:') }} <strong>₦{{ number_format($feesTotal, 2) }}</strong></div>
                <div>{{ __('Paid:') }} <strong>₦{{ number_format($feesPaid, 2) }}</strong> ({{ $feePercent }}%)</div>
            </div>

            <div class="p-4 bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 text-sm rounded-lg border border-amber-200 dark:border-amber-800">
                <flux:icon.exclamation-triangle class="w-5 h-5 inline-block mr-1 text-amber-600 dark:text-amber-400" />
                {{ __('This will create a student record and assign a matric number. This action cannot be undone.') }}
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                    <span wire:loading.remove>{{ __('Confirm Enrollment') }}</span>
                    <span wire:loading>{{ __('Enrolling...') }}</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Reject Modal -->
    <flux:modal name="reject-modal" class="md:w-96">
        <form wire:submit="rejectApplicant" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Reject Applicant') }}</flux:heading>
                <flux:subheading>{{ __('Please provide a reason for rejecting this application.') }}</flux:subheading>
            </div>

            <flux:textarea wire:model="rejectionReason" label="{{ __('Reason for Rejection') }}" required />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Confirm Rejection') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Admit Modal -->
    <flux:modal name="admit-modal" class="md:w-96">
        <form wire:submit="admitApplicant" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Admit Applicant') }}</flux:heading>
                <flux:subheading>{!! __('Are you sure you want to admit <strong>:name</strong> to <strong>:program</strong>?', ['name' => $applicant->full_name, 'program' => $applicant->program->name]) !!}</flux:subheading>
            </div>

            <div class="p-4 bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-200 text-sm rounded-lg border border-amber-200 dark:border-amber-800">
                <flux:icon.exclamation-triangle class="w-5 h-5 inline-block mr-1 text-amber-600 dark:text-amber-400" />
                This action will update the admission status to "admitted", generate the admission fees invoice, and notify the applicant via email. <strong>Note: Student enrollment and matric number generation will only happen after the applicant pays the required fees.</strong>
            </div>

            <flux:field>
                <flux:label>{{ __('Registration Fee Invoice') }}</flux:label>
                @if($admitInvoices->isNotEmpty())
                    <flux:select wire:model="admitInvoiceId" required>
                        <flux:select.option value="">{{ __('Select registration invoice...') }}</flux:select.option>
                        @foreach($admitInvoices as $inv)
                            <flux:select.option :value="$inv->id">
                                {{ $inv->title }} — ₦{{ number_format((float) $inv->total_amount, 2) }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                @else
                    <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 p-3 text-xs text-amber-800 dark:text-amber-200">
                        {{ __('No published registration fee invoice found for :program. Please create and publish a registration invoice before admitting this applicant.', ['program' => $applicant->program?->name]) }}
                        <a href="{{ route('cms.invoices.create') }}" target="_blank" class="underline font-semibold ml-1">{{ __('Create invoice') }}</a>
                    </div>
                @endif
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="$admitInvoices->isEmpty()" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="admitApplicant">{{ __('Confirm Admission') }}</span>
                    <span wire:loading wire:target="admitApplicant">{{ __('Admitting...') }}</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <!-- Applicant Details -->
        <div class="md:col-span-1 space-y-6">
            <flux:card>
                <flux:heading size="lg" class="mb-4">{{ __('Personal Details') }}</flux:heading>

                <div class="mb-5 flex justify-center sm:justify-start">
                    <div class="size-24 rounded-2xl bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 overflow-hidden flex items-center justify-center">
                        @if($applicant->photo)
                            <img src="{{ $applicant->photo }}" alt="{{ $applicant->full_name }}" class="size-full object-cover" />
                        @else
                            <flux:icon.user class="size-10 text-zinc-400" />
                        @endif
                    </div>
                </div>

                <div class="space-y-4">
                    <div>
                        <div class="text-sm font-medium text-zinc-500">{{ __('Full Name') }}</div>
                        <div class="text-zinc-900 dark:text-zinc-100">{{ $applicant->full_name }}</div>
                    </div>
                    <div>
                        <div class="text-sm font-medium text-zinc-500">{{ __('Email') }}</div>
                        <div class="text-zinc-900 dark:text-zinc-100">{{ $applicant->email }}</div>
                    </div>
                    <div>
                        <div class="text-sm font-medium text-zinc-500">{{ __('Phone') }}</div>
                        <div class="text-zinc-900 dark:text-zinc-100">{{ $applicant->phone }}</div>
                    </div>
                    <div>
                        <div class="text-sm font-medium text-zinc-500">{{ __('Institution') }}</div>
                        <div class="text-zinc-900 dark:text-zinc-100">{{ $applicant->institution->name }}</div>
                    </div>
                    <div>
                        <div class="text-sm font-medium text-zinc-500">{{ __('Program') }}</div>
                        <div class="text-zinc-900 dark:text-zinc-100">{{ $applicant->program->name }}</div>
                    </div>
                    <div>
                        <div class="text-sm font-medium text-zinc-500">{{ __('Application Form') }}</div>
                        <div class="text-zinc-900 dark:text-zinc-100">{{ $applicant->applicationForm->name }} ({{ config('app.currency', 'NGN') }} {{ number_format($applicant->applicationForm->amount, 2) }})</div>
                    </div>
                    <div>
                        <div class="text-sm font-medium text-zinc-500">{{ __('Payment Status') }}</div>
                        <div class="font-medium text-{{ $applicant->payment_status === 'paid' ? 'green' : 'amber' }}-600">
                            {{ ucfirst($applicant->payment_status) }}
                            @if($applicant->admissionPin)
                                <span class="text-xs font-mono text-zinc-500 ml-1">({{ __('PIN:') }} {{ $applicant->admissionPin->serial_number }})</span>
                            @endif
                        </div>
                    </div>
                </div>
            </flux:card>

            @if($applicant->admission_status === 'admitted')
            <flux:card>
                <flux:heading size="lg" class="mb-4">{{ __('Enrollment Status') }}</flux:heading>
                <div class="space-y-4">
                    <div>
                        <div class="text-sm font-medium text-zinc-500">{{ __('Status') }}</div>
                        @if($applicant->enrolled_at)
                            <flux:badge color="green">{{ __('Enrolled') }}</flux:badge>
                            <div class="mt-1 text-xs text-zinc-500">{{ __('Enrolled on') }} {{ $applicant->enrolled_at->format('d M Y') }}</div>
                        @else
                            <flux:badge color="amber">{{ __('Pending Enrollment') }}</flux:badge>
                        @endif
                    </div>

                    @if($admissionInvoice)
                    <div class="space-y-3">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <div class="text-sm font-medium text-zinc-500">{{ __('Admission Fees') }}</div>
                                <flux:badge size="sm" :color="match($admissionInvoice->status) {
                                    'paid' => 'green',
                                    'partial' => 'blue',
                                    default => 'amber',
                                }">
                                    {{ ucfirst($admissionInvoice->status) }}
                                </flux:badge>
                            </div>
                            <div class="text-xs font-medium text-zinc-700 dark:text-zinc-300 mb-2">{{ $admissionInvoice->invoice?->title }}</div>
                            <div class="w-full bg-zinc-200 dark:bg-zinc-700 rounded-full h-2 mb-1">
                                <div class="bg-blue-600 h-2 rounded-full" style="width: {{ min($feePercent, 100) }}%"></div>
                            </div>
                            <div class="flex justify-between text-xs text-zinc-500">
                                <span>₦{{ number_format($feesPaid, 2) }} paid</span>
                                <span>{{ $feePercent }}%</span>
                            </div>
                            <div class="flex justify-between text-xs text-zinc-500 mt-1">
                                <span>{{ __('Total:') }} ₦{{ number_format($feesTotal, 2) }}</span>
                                <span class="font-semibold text-red-600 dark:text-red-400">{{ __('Bal:') }} ₦{{ number_format((float) $admissionInvoice->balance, 2) }}</span>
                            </div>
                            @if(!$meetsEnrollmentThreshold && !$applicant->enrolled_at)
                                <p class="mt-2 text-xs text-amber-600 dark:text-amber-400">
                                    <flux:icon.information-circle class="w-3.5 h-3.5 inline-block" />
                                    {{ __('At least 50% must be paid to enable enrollment.') }}
                                </p>
                            @endif
                        </div>

                        <div class="flex flex-wrap gap-2 pt-1">
                            @if($canVerifyPayments && !$admissionInvoice->isOrphan() && $admissionInvoice->status !== 'cancelled' && round((float) $admissionInvoice->balance, 2) > 0)
                                <flux:button size="sm" variant="primary" icon="banknotes" wire:click="openRecordPaymentModal({{ $admissionInvoice->id }})">
                                    {{ __('Record Payment') }}
                                </flux:button>
                            @endif
                            <flux:button size="sm" variant="outline" icon="printer" :href="route('applicant.invoice.print', $admissionInvoice)" target="_blank">
                                {{ __('Print Invoice') }}
                            </flux:button>
                        </div>

                        @if($admissionInvoice->payments->isNotEmpty())
                            <div class="pt-3 border-t border-zinc-200 dark:border-zinc-700 space-y-2">
                                <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500">{{ __('Payment History') }}</div>
                                @foreach($admissionInvoice->payments->sortByDesc('created_at') as $payment)
                                    <div class="p-2.5 rounded-lg bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200/80 dark:border-zinc-700/80 text-xs space-y-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold text-zinc-900 dark:text-zinc-100">₦{{ number_format((float) $payment->amount_paid, 2) }}</span>
                                            <div class="flex items-center gap-1">
                                                <flux:badge size="sm" color="zinc">{{ ucfirst($payment->payment_type ?? 'manual') }}</flux:badge>
                                                <flux:badge size="sm" :color="match($payment->status) {
                                                    'success' => 'green',
                                                    'pending' => 'amber',
                                                    default => 'red',
                                                }">{{ ucfirst($payment->status) }}</flux:badge>
                                            </div>
                                        </div>
                                        <div class="text-zinc-500 flex items-center justify-between gap-2">
                                            <span>{{ strtoupper(str_replace('_', ' ', (string) $payment->payment_method)) }}</span>
                                            <span class="font-mono truncate">{{ $payment->reference }}</span>
                                        </div>
                                        <div class="text-[11px] text-zinc-400 flex items-center justify-between gap-2">
                                            <span>{{ $payment->created_at?->format('M j, Y H:i') }}</span>
                                            @if($payment->receipt)
                                                <a href="{{ route('cms.invoices.receipt.print', $payment->receipt->receipt_number) }}" target="_blank" class="text-blue-600 dark:text-blue-400 font-medium hover:underline">
                                                    {{ __('Receipt') }}
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    @else
                    <div class="text-sm text-zinc-400 italic">{{ __('No admission invoice found.') }}</div>
                    @endif
                </div>
            </flux:card>
            @endif
        </div>

        <!-- Credentials View -->
        <div class="md:col-span-2 space-y-6">
            <flux:card>
                <flux:heading size="lg" class="mb-4">{{ __('Academic Credentials (O-Level)') }}</flux:heading>

                @if($credentials)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-8 mb-8">
                        <div>
                            <flux:heading size="sm" class="mb-3 text-zinc-500 uppercase tracking-widest font-semibold">{{ __('First Sitting') }}</flux:heading>
                            <div class="p-4 bg-zinc-50 dark:bg-zinc-800 rounded-lg border border-zinc-200 dark:border-zinc-700 space-y-2">
                                <div class="flex justify-between">
                                    <span class="text-zinc-500">{{ __('Exam Type:') }}</span>
                                    <span class="font-medium">{{ $credentials->sitting_1_exam_type }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-zinc-500">{{ __('Exam Number:') }}</span>
                                    <span class="font-medium font-mono">{{ $credentials->sitting_1_exam_number }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-zinc-500">{{ __('Exam Year:') }}</span>
                                    <span class="font-medium">{{ $credentials->sitting_1_exam_year }}</span>
                                </div>
                            </div>
                        </div>

                        <div>
                            <flux:heading size="sm" class="mb-3 text-zinc-500 uppercase tracking-widest font-semibold">{{ __('Second Sitting') }}</flux:heading>
                            @if($credentials->sitting_2_exam_type)
                            <div class="p-4 bg-zinc-50 dark:bg-zinc-800 rounded-lg border border-zinc-200 dark:border-zinc-700 space-y-2">
                                <div class="flex justify-between">
                                    <span class="text-zinc-500">{{ __('Exam Type:') }}</span>
                                    <span class="font-medium">{{ $credentials->sitting_2_exam_type }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-zinc-500">{{ __('Exam Number:') }}</span>
                                    <span class="font-medium font-mono">{{ $credentials->sitting_2_exam_number }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-zinc-500">{{ __('Exam Year:') }}</span>
                                    <span class="font-medium">{{ $credentials->sitting_2_exam_year }}</span>
                                </div>
                            </div>
                            @else
                                <div class="p-4 border border-dashed border-zinc-200 dark:border-zinc-700 rounded-lg text-center text-zinc-400 text-sm">
                                    {{ __('No second sitting provided.') }}
                                </div>
                            @endif
                        </div>
                    </div>

                    <flux:heading size="sm" class="mb-3 text-zinc-500 uppercase tracking-widest font-semibold">{{ __('Core Subjects Review') }}</flux:heading>
                    @php
                        $subjects = collect([
                            ['subject' => 'English Language', 'grade' => $credentials->subject_english],
                            ['subject' => 'Mathematics', 'grade' => $credentials->subject_mathematics],
                            ['subject' => 'Biology', 'grade' => $credentials->subject_biology],
                            ['subject' => 'Chemistry', 'grade' => $credentials->subject_chemistry],
                            ['subject' => 'Physics', 'grade' => $credentials->subject_physics],
                        ]);
                        $subjPage = Paginator::resolveCurrentPage('subjectsPage');
                        $paginatedSubjects = new LengthAwarePaginator(
                            $subjects->forPage($subjPage, 10)->values(),
                            $subjects->count(),
                            10,
                            $subjPage,
                            ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'subjectsPage']
                        );
                    @endphp
                    <flux:card>
                        <div class="relative overflow-x-auto">
                            <flux:table :paginate="$paginatedSubjects">
                            <flux:table.columns>
                                <flux:table.column>{{ __('Subject') }}</flux:table.column>
                                <flux:table.column class="text-center">{{ __('Grade') }}</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @foreach($paginatedSubjects as $row)
                                    <flux:table.row :key="$row['subject']">
                                        <flux:table.cell class="font-medium text-zinc-900 dark:text-zinc-100">{{ $row['subject'] }}</flux:table.cell>
                                        <flux:table.cell class="font-bold text-center {{ in_array($row['grade'], ['A1', 'B2', 'B3', 'C4', 'C5', 'C6', 'A']) ? 'text-green-600' : 'text-red-600' }}">
                                            {{ $row['grade'] }}
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                            </flux:table>
                        </div>
                    </flux:card>

                    <div class="mt-8">
                        <flux:heading size="sm" class="mb-3 text-zinc-500 uppercase tracking-widest font-semibold">{{ __('Attached Documents') }}</flux:heading>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            @if($credentials->primary_document_path)
                            <a href="{{ Storage::url($credentials->primary_document_path) }}" target="_blank" class="flex items-center gap-3 p-3 border border-zinc-200 dark:border-zinc-700 rounded-lg hover:bg-zinc-50 dark:hover:bg-zinc-800 transition-colors">
                                <flux:icon.paper-clip class="w-5 h-5 text-zinc-400" />
                                <div class="flex-1">
                                    <div class="text-sm font-medium">{{ __('Primary Document') }}</div>
                                    <div class="text-xs text-zinc-500">{{ __('O-Level Certificate / Statement') }}</div>
                                </div>
                                <flux:icon.eye class="w-4 h-4 text-zinc-400" />
                            </a>
                            @endif

                            @if($credentials->secondary_document_path)
                            <a href="{{ Storage::url($credentials->secondary_document_path) }}" target="_blank" class="flex items-center gap-3 p-3 border border-zinc-200 dark:border-zinc-700 rounded-lg hover:bg-zinc-50 dark:hover:bg-zinc-800 transition-colors">
                                <flux:icon.paper-clip class="w-5 h-5 text-zinc-400" />
                                <div class="flex-1">
                                    <div class="text-sm font-medium">{{ __('Secondary Document') }}</div>
                                    <div class="text-xs text-zinc-500">{{ __('Optional Supporting Doc') }}</div>
                                </div>
                                <flux:icon.eye class="w-4 h-4 text-zinc-400" />
                            </a>
                            @endif

                            @if($credentials->retrainee_document_path)
                            <a href="{{ Storage::url($credentials->retrainee_document_path) }}" target="_blank" class="flex items-center gap-3 p-3 border border-zinc-200 dark:border-zinc-700 rounded-lg hover:bg-zinc-50 dark:hover:bg-zinc-800 transition-colors">
                                <flux:icon.paper-clip class="w-5 h-5 text-zinc-400" />
                                <div class="flex-1">
                                    <div class="text-sm font-medium">{{ __('Retrainee Document') }}</div>
                                    <div class="text-xs text-zinc-500">{{ __('Professional Certification') }}</div>
                                </div>
                                <flux:icon.eye class="w-4 h-4 text-zinc-400" />
                            </a>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="p-12 text-center">
                        <flux:icon.document-text class="w-12 h-12 text-zinc-300 mx-auto mb-4" />
                        <h3 class="text-sm font-medium text-zinc-900 dark:text-white">{{ __('No Credentials Submitted') }}</h3>
                        <p class="mt-1 text-sm text-zinc-500">{{ __('This applicant has not provided their O-Level results yet.') }}</p>
                    </div>
                @endif
            </flux:card>
        </div>
    </div>
</div>
