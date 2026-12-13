<?php

use App\Models\AcademicSession;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use App\Services\GradingService;
use App\Services\StudentInvoiceService;
use App\Services\StudentPaymentService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Student Profile')] class extends Component
{
    use WithPagination;

    public Student $student;

    public string $newStatus = '';

    public ?int $deletingOrphanInvoiceId = null;

    public ?int $recordingStudentInvoiceId = null;

    public string|float|int $paymentAmount = '';

    public string $paymentMethod = 'cash';

    public string $paymentReference = '';

    public string $paymentOutcome = 'paid';

    public function mount(Student $student): void
    {
        $user = auth()->user();
        
        // Ownership check for students
        if ($user->hasRole('Student')) {
            if ($user->email !== $student->email) {
                abort(403, 'Unauthorized. You can only view your own profile.');
            }
        } else {
            // Permission check for staff
            if (! $user->can('students.view') && ! $user->can('students.view_dept')) {
                abort(403, 'You do not have permission to view student profiles.');
            }

            // Institutional boundary check
            if ($user->institution_id && $student->institution_id !== $user->institution_id) {
                abort(403, 'Unauthorized. This student belongs to another institution.');
            }

            // Departmental boundary check for HODs
            if ($user->hasRole('Head of Department (HOD)')) {
                $hodDeptId = $user->staff?->department_id;
                if ($hodDeptId && $student->program?->department_id !== $hodDeptId) {
                    abort(403, 'Unauthorized. This student belongs to another department.');
                }
            }
        }

        $this->student = $student;
        $this->newStatus = $student->status;
    }

    public function createUserAccount(): void
    {
        Gate::authorize('students.edit');

        if (! $this->student->email) {
            $this->dispatch('notify', [
                'type' => 'danger',
                'message' => 'Student has no email address configured.',
            ]);

            return;
        }

        Student::$suppressEnrollmentNotification = true;
        $this->student->save();

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'User account created successfully for '.$this->student->full_name.'. Default password is 12345678.',
        ]);
    }

    public function resetUserPassword(): void
    {
        Gate::authorize('students.edit');

        $user = User::where('email', $this->student->email)->first();

        if (! $user) {
            $this->dispatch('notify', [
                'type' => 'danger',
                'message' => 'No user account found for this student. Please create the account first.',
            ]);

            return;
        }

        $user->update([
            'password' => \Illuminate\Support\Facades\Hash::make('12345678'),
        ]);

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Password for '.$this->student->full_name.' has been reset to default (12345678).',
        ]);

        $this->js('$flux.modal("reset-password").close()');
    }

    public function updateStatus(): void
    {
        Gate::authorize('students.change_status');

        $this->validate([
            'newStatus' => 'required|in:active,graduated,suspended,withdrawn',
        ]);

        $this->student->update(['status' => $this->newStatus]);

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Student status updated to '.ucfirst($this->newStatus).'.',
        ]);

        $this->js('$flux.modal("change-status").close()');
    }

    public function confirmDeleteOrphanInvoice(int $studentInvoiceId): void
    {
        Gate::authorize('invoices.delete');

        $studentInvoice = StudentInvoice::query()
            ->where('student_id', $this->student->id)
            ->find($studentInvoiceId);

        if (! $studentInvoice || ! $studentInvoice->isOrphan()) {
            return;
        }

        $this->deletingOrphanInvoiceId = $studentInvoice->id;
        $this->js('$flux.modal("delete-orphan-student-invoice").show()');
    }

    public function deleteOrphanInvoice(): void
    {
        Gate::authorize('invoices.delete');

        $studentInvoice = $this->deletingOrphanInvoiceId
            ? StudentInvoice::query()->where('student_id', $this->student->id)->find($this->deletingOrphanInvoiceId)
            : null;

        if ($studentInvoice && $studentInvoice->isOrphan()) {
            DB::transaction(function () use ($studentInvoice): void {
                $studentInvoice->delete();
            });

            $this->dispatch('notify', [
                'type' => 'success',
                'message' => 'Orphaned student invoice deleted successfully.',
            ]);
        }

        $this->deletingOrphanInvoiceId = null;
        $this->js('$flux.modal("delete-orphan-student-invoice").close()');
    }

    public function generateStudentInvoice(int $invoiceId, StudentInvoiceService $invoiceService): void
    {
        Gate::authorize('payments.verify');

        $invoice = Invoice::query()
            ->where('institution_id', $this->student->institution_id)
            ->find($invoiceId);

        if (! $invoice) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Invoice template not found.'),
            ]);

            return;
        }

        $materialized = $invoiceService->materializeInvoice($this->student, $invoice);
        if (! $materialized) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Student is not eligible for this invoice.'),
            ]);

            return;
        }

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => __('Invoice generated for student successfully.'),
        ]);
    }

    public function openRecordPaymentModal(int $studentInvoiceId): void
    {
        Gate::authorize('payments.verify');

        $studentInvoice = StudentInvoice::query()
            ->with(['invoice', 'payments'])
            ->where('student_id', $this->student->id)
            ->find($studentInvoiceId);

        if (! $studentInvoice) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Student invoice not found.'),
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

        $this->js('$flux.modal("record-student-payment").show()');
    }

    public function saveStudentPayment(StudentPaymentService $paymentService): void
    {
        Gate::authorize('payments.verify');

        $studentInvoice = $this->recordingStudentInvoiceId
            ? StudentInvoice::query()->with('invoice')->where('student_id', $this->student->id)->find($this->recordingStudentInvoiceId)
            : null;

        if (! $studentInvoice || $studentInvoice->isOrphan() || $studentInvoice->status === 'cancelled' || round((float) $studentInvoice->balance, 2) <= 0) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('This invoice cannot accept payments.'),
            ]);
            $this->recordingStudentInvoiceId = null;
            $this->js('$flux.modal("record-student-payment").close()');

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
                markAsPaid: $this->paymentOutcome === 'paid'
            );
        } catch (\InvalidArgumentException $e) {
            $this->addError('paymentAmount', $e->getMessage());

            return;
        }

        $outcome = $this->paymentOutcome;
        $this->recordingStudentInvoiceId = null;
        $this->paymentAmount = '';
        $this->paymentReference = '';
        $this->js('$flux.modal("record-student-payment").close()');

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $outcome === 'paid'
                ? __('Payment recorded and verified successfully.')
                : __('Pending payment recorded successfully.'),
        ]);
    }

    public function with(GradingService $gradingService, StudentInvoiceService $invoiceService): array
    {
        $activeSession = AcademicSession::where('status', 'active')->first();
        $invoices = StudentInvoice::where('student_id', $this->student->id)
            ->with(['invoice.academicSession', 'payments.receipt'])
            ->get();
        $hasUserAccount = User::where('email', $this->student->email)->exists();

        $sortedInvoices = $invoices->sortByDesc('created_at')->values();
        $invPage = Paginator::resolveCurrentPage('invoicesPage');
        $paginatedInvoices = new LengthAwarePaginator(
            $sortedInvoices->forPage($invPage, 10)->values(),
            $sortedInvoices->count(),
            10,
            $invPage,
            ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'invoicesPage']
        );

        $activeInvoices = $invoices->filter(fn (StudentInvoice $invoice): bool => ! $invoice->isOrphan() && $invoice->status !== 'cancelled');
        $invoiceTotalAmount = (float) $activeInvoices->sum('total_amount');
        $invoiceTotalPaid = (float) $activeInvoices->sum('amount_paid');
        $invoiceTotalDue = (float) $activeInvoices->sum('balance');

        $canVerifyPayments = auth()->user()->can('payments.verify');
        $availableInvoices = $canVerifyPayments
            ? $invoiceService->getAvailableInvoices($this->student)
            : collect();

        $selectedStudentInvoice = ($canVerifyPayments && $this->recordingStudentInvoiceId)
            ? StudentInvoice::query()->with(['invoice', 'payments'])->where('student_id', $this->student->id)->find($this->recordingStudentInvoiceId)
            : null;

        return [
            'cgpa' => $gradingService->computeCgpa($this->student),
            'attendance' => $this->student->getAttendancePercentage(),
            'pendingBalance' => $invoiceTotalDue,
            'invoiceTotalAmount' => $invoiceTotalAmount,
            'invoiceTotalPaid' => $invoiceTotalPaid,
            'invoiceTotalDue' => $invoiceTotalDue,
            'registrationStatus' => $this->student->courseRegistrations()->whereHas('academicSession', fn ($q) => $q->where('status', 'active'))->exists() ? 'Registered' : 'Not Registered',
            'unitsEarned' => $this->student->results()->with('course')->get()->sum(fn ($r) => $r->course->credit_unit ?? 0),
            'currentLevel' => $activeSession ? $this->student->currentLevel($activeSession) : '—',
            'institutionLogo' => $this->student->institution->logo_path ? Storage::url($this->student->institution->logo_path) : null,
            'studentInvoices' => $paginatedInvoices,
            'availableInvoices' => $availableInvoices,
            'selectedStudentInvoice' => $selectedStudentInvoice,
            'hasUserAccount' => $hasUserAccount,
            'statusColorMap' => [
                'active' => 'green',
                'graduated' => 'indigo',
                'suspended' => 'orange',
                'withdrawn' => 'red',
            ],
            'badgeVariantMap' => [
                'paid' => 'success',
                'partial' => 'warning',
                'pending' => 'warning',
                'unpaid' => 'danger',
                'cancelled' => 'neutral',
            ],
        ];
    }
}; ?>

<div class="space-y-6 min-w-0 max-w-full overflow-x-hidden">
    {{-- Header Section --}}
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 p-4 sm:p-6 bg-white dark:bg-zinc-800 rounded-2xl border border-zinc-200 dark:border-zinc-700 shadow-sm min-w-0">
        <div class="flex flex-col sm:flex-row items-start sm:items-center gap-4 sm:gap-6 min-w-0 flex-1">
            <div class="relative group shrink-0">
                <div class="h-20 w-20 sm:h-24 sm:w-24 rounded-2xl bg-zinc-100 dark:bg-zinc-900 border-2 border-zinc-200 dark:border-zinc-700 overflow-hidden flex items-center justify-center shadow-inner">
                    @if ($student->photo_path)
                        <img src="{{ $student->photo_url }}" class="h-full w-full object-cover">
                    @else
                        <flux:icon icon="user" class="size-10 sm:size-12 text-zinc-300" />
                    @endif
                </div>
            </div>

            <div class="space-y-1.5 min-w-0 flex-1">
                <flux:heading size="xl" class="font-black text-xl sm:text-2xl xl:text-3xl break-words leading-tight">{{ $student->full_name }}</flux:heading>
                <div class="flex flex-wrap items-center gap-2 sm:gap-3 min-w-0">
                    <span class="font-mono text-xs sm:text-sm font-bold text-zinc-500 uppercase tracking-tighter bg-zinc-100 dark:bg-zinc-900 px-2 py-0.5 rounded border border-zinc-200 dark:border-zinc-700 break-all">
                        {{ $student->matric_number }}
                    </span>
                    <flux:badge :color="$statusColorMap[$student->status] ?? 'zinc'" inset="top bottom" size="sm" class="font-bold">
                        {{ ucfirst($student->status) }}
                    </flux:badge>
                    @if ($hasUserAccount)
                        <flux:badge color="green" inset="top bottom" size="sm" class="font-bold" icon="check-circle">
                            {{ __('User Account OK') }}
                        </flux:badge>
                    @else
                        <flux:badge color="red" inset="top bottom" size="sm" class="font-bold" icon="exclamation-triangle">
                            {{ __('User Account Missing') }}
                        </flux:badge>
                    @endif
                </div>
                <p class="text-xs sm:text-sm text-zinc-500 font-medium break-words">{{ $student->program->name }} • {{ $student->program->department->name }}</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full xl:w-auto xl:justify-end">
            @if (! $hasUserAccount && auth()->user()->can('students.edit'))
                <flux:button icon="user-plus" variant="primary" color="red" wire:click="createUserAccount">
                    {{ __('Create User Account') }}
                </flux:button>
            @elseif ($hasUserAccount && auth()->user()->can('students.edit'))
                <flux:button icon="key" variant="ghost" x-on:click="$flux.modal('reset-password').show()">
                    {{ __('Reset Password') }}
                </flux:button>
            @endif
            @can('applications.print_letter')
                <flux:button icon="document-text" variant="ghost" :href="route('cms.students.admission-letter', $student)"
                    target="_blank">{{ __('Admission letter') }}</flux:button>
            @endcan
            @can('students.edit')
                <flux:button icon="pencil-square" variant="ghost" :href="route('cms.students.edit', $student)" wire:navigate>{{ __('Edit Profile') }}</flux:button>
            @endcan
            @can('students.change_status')
                <flux:button icon="arrows-right-left" variant="primary" x-on:click="$flux.modal('change-status').show()">{{ __('Change Status') }}</flux:button>
            @endcan
        </div>
    </div>

    @if (! $hasUserAccount)
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-red-900 dark:text-red-200 shadow-sm">
            <div class="flex items-center gap-3">
                <flux:icon.exclamation-triangle class="size-6 text-red-600 dark:text-red-400 shrink-0" />
                <div>
                    <h4 class="font-bold text-sm">{{ __('Missing Portal Login Account') }}</h4>
                    <p class="text-xs text-red-700 dark:text-red-300">{{ __('This student record does not have a linked user account for portal login. Click the button to generate the account.') }}</p>
                </div>
            </div>
            @can('students.edit')
                <flux:button icon="user-plus" variant="primary" color="red" size="sm" wire:click="createUserAccount" class="shrink-0">
                    {{ __('Create Account Now') }}
                </flux:button>
            @endcan
        </div>
    @endif

    {{-- Metrics Grid --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
        <flux:card class="relative overflow-hidden group border-none bg-blue-600 min-w-0">
            <div class="absolute right-[-10%] top-[-10%] opacity-10 group-hover:scale-110 transition-transform">
                <flux:icon.academic-cap class="size-24 text-white" />
            </div>
            <div class="space-y-1 relative z-10">
                <div class="text-[10px] font-black text-blue-200 uppercase tracking-widest">{{ __('CGPA') }}</div>
                <div class="text-4xl font-black text-white">
                    {{ number_format($cgpa, 2) }}
                </div>
                <div class="text-[10px] text-blue-100 font-bold">{{ $unitsEarned }} {{ __('Units Earned') }}</div>
            </div>
        </flux:card>

        <flux:card class="relative overflow-hidden group border-none bg-emerald-600 min-w-0">
            <div class="absolute right-[-10%] top-[-10%] opacity-10 group-hover:scale-110 transition-transform">
                <flux:icon.presentation-chart-line class="size-24 text-white" />
            </div>
            <div class="space-y-1 relative z-10">
                <div class="text-[10px] font-black text-emerald-100 uppercase tracking-widest">{{ __('Attendance') }}</div>
                <div class="text-4xl font-black text-white">{{ $attendance }}%</div>
                <div class="text-[10px] text-emerald-50 font-bold uppercase">{{ __('Overall Participation') }}</div>
            </div>
        </flux:card>

        <flux:card class="relative overflow-hidden group border-none bg-zinc-900 dark:bg-zinc-800 min-w-0">
             <div class="absolute right-[-10%] top-[-10%] opacity-10 group-hover:scale-110 transition-transform">
                <flux:icon.check-badge class="size-24 text-white" />
            </div>
            <div class="space-y-1 relative z-10">
                <div class="text-[10px] font-black text-zinc-400 uppercase tracking-widest">{{ __('Reg. Status') }}</div>
                <div class="flex items-center gap-2">
                    <div class="text-3xl font-black text-white">{{ $currentLevel }}L</div>
                    <div class="size-2 rounded-full {{ $registrationStatus === 'Registered' ? 'bg-green-400' : 'bg-red-400 animate-pulse' }}"></div>
                </div>
                <div class="text-[10px] font-bold {{ $registrationStatus === 'Registered' ? 'text-green-400' : 'text-red-400' }} uppercase">{{ $registrationStatus }}</div>
            </div>
        </flux:card>

        <flux:card class="relative overflow-hidden group border-none bg-rose-600 min-w-0">
             <div class="absolute right-[-10%] top-[-10%] opacity-10 group-hover:scale-110 transition-transform">
                <flux:icon.banknotes class="size-24 text-white" />
            </div>
            <div class="space-y-1 relative z-10 min-w-0">
                <div class="text-[10px] font-black text-rose-100 uppercase tracking-widest">{{ __('Balance') }}</div>
                <div class="text-2xl sm:text-3xl font-black text-white break-words">₦{{ number_format($pendingBalance, 2) }}</div>
                <div class="text-[10px] text-rose-50 font-bold uppercase">{{ __('Outstanding Fees') }}</div>
            </div>
        </flux:card>
    </div>

    {{-- Details Sections --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Biodata --}}
        <div class="lg:col-span-2 space-y-6 min-w-0">
            <flux:card class="space-y-6 min-w-0 overflow-hidden">
                <div class="flex items-center gap-3 border-b border-zinc-100 dark:border-zinc-800 pb-4">
                    <flux:icon.user-circle class="size-6 text-zinc-400 shrink-0" />
                    <flux:heading size="lg">{{ __('Biodata & Personal Info') }}</flux:heading>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-6 min-w-0">
                    <flux:field class="min-w-0">
                        <flux:label class="text-[10px] font-black uppercase text-zinc-400 tracking-wider">{{ __('Email Address') }}</flux:label>
                        <p class="font-bold text-zinc-900 dark:text-white break-all">{{ $student->email }}</p>
                    </flux:field>

                    <flux:field class="min-w-0">
                        <flux:label class="text-[10px] font-black uppercase text-zinc-400 tracking-wider">{{ __('Phone Number') }}</flux:label>
                        <p class="font-bold text-zinc-900 dark:text-white break-words">{{ $student->phone ?? '—' }}</p>
                    </flux:field>

                    <flux:field class="min-w-0">
                        <flux:label class="text-[10px] font-black uppercase text-zinc-400 tracking-wider">{{ __('Gender') }}</flux:label>
                        <p class="font-bold text-zinc-900 dark:text-white">{{ ucfirst($student->gender) ?? '—' }}</p>
                    </flux:field>

                    <flux:field class="min-w-0">
                        <flux:label class="text-[10px] font-black uppercase text-zinc-400 tracking-wider">{{ __('Date of Birth') }}</flux:label>
                        <p class="font-bold text-zinc-900 dark:text-white">{{ $student->date_of_birth?->format('F d, Y') ?? '—' }}</p>
                    </flux:field>

                    <flux:field class="min-w-0">
                        <flux:label class="text-[10px] font-black uppercase text-zinc-400 tracking-wider">{{ __('Origin') }}</flux:label>
                        <p class="font-bold text-zinc-900 dark:text-white break-words">{{ $student->lga ?? '—' }}, {{ $student->state ?? '—' }}</p>
                    </flux:field>

                    <flux:field class="min-w-0">
                        <flux:label class="text-[10px] font-black uppercase text-zinc-400 tracking-wider">{{ __('Blood Group') }}</flux:label>
                        <p class="font-bold text-zinc-900 dark:text-white">{{ $student->blood_group ?? '—' }}</p>
                    </flux:field>
                </div>
            </flux:card>

            {{-- Invoices & Payments --}}
            <flux:card class="space-y-6 min-w-0 overflow-hidden" id="invoice-history">
                <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800 pb-4">
                    <div class="flex items-center gap-3">
                        <flux:icon.credit-card class="size-6 text-zinc-400" />
                        <flux:heading size="lg">{{ __('Invoices & Payment History') }}</flux:heading>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700/70 bg-zinc-50 dark:bg-zinc-900/50 px-4 py-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500">{{ __('Total Billed') }}</div>
                        <div class="text-lg font-bold text-zinc-900 dark:text-white mt-0.5">₦{{ number_format($invoiceTotalAmount, 2) }}</div>
                    </div>
                    <div class="rounded-xl border border-green-200 dark:border-green-900/50 bg-green-50/50 dark:bg-green-950/20 px-4 py-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-green-700 dark:text-green-400">{{ __('Total Amount Paid') }}</div>
                        <div class="text-lg font-bold text-green-600 dark:text-green-400 mt-0.5">₦{{ number_format($invoiceTotalPaid, 2) }}</div>
                    </div>
                    <div class="rounded-xl border {{ $invoiceTotalDue > 0 ? 'border-red-200 dark:border-red-900/50 bg-red-50/50 dark:bg-red-950/20' : 'border-emerald-200 dark:border-emerald-900/50 bg-emerald-50/50 dark:bg-emerald-950/20' }} px-4 py-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wider {{ $invoiceTotalDue > 0 ? 'text-red-700 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-400' }}">{{ __('Total Amount Due') }}</div>
                        <div class="text-lg font-bold {{ $invoiceTotalDue > 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400' }} mt-0.5">₦{{ number_format($invoiceTotalDue, 2) }}</div>
                    </div>
                </div>

                <div class="space-y-3">
                    @forelse ($studentInvoices as $item)
                        @php
                            $isOrphan = $item->isOrphan();
                            $pendingCount = $item->payments->where('status', 'pending')->count();
                            $sortedPayments = $item->payments->sortByDesc('id');
                        @endphp
                        <div class="rounded-xl border {{ $isOrphan ? 'border-red-200 dark:border-red-900/70 bg-red-50/20 dark:bg-red-950/10' : 'border-zinc-200 dark:border-zinc-700/70 bg-white dark:bg-zinc-900/30' }} p-3.5 sm:p-4 space-y-3 min-w-0" wire:key="student-invoice-{{ $item->id }}">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 min-w-0">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                                        <span class="font-semibold text-sm text-zinc-900 dark:text-white break-words">
                                            {{ $item->invoice?->title ?? __('Orphaned Invoice (Parent Deleted)') }}
                                        </span>
                                        @if ($isOrphan)
                                            <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-red-50 text-red-700 dark:bg-red-950/60 dark:text-red-300 border border-red-200/70 dark:border-red-800/60 whitespace-nowrap">{{ __('Orphaned') }}</span>
                                        @elseif ($item->invoice)
                                            <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60 whitespace-nowrap">{{ $item->invoice->categoryLabel() }}</span>
                                        @endif
                                        @if ($pendingCount > 0 && ! $isOrphan)
                                            <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-200/70 dark:border-amber-800/60 whitespace-nowrap">{{ $pendingCount }} {{ __('Pending') }}</span>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        <span class="uppercase">{{ $item->invoice?->academicSession?->name ?? __('No Parent Invoice') }}</span>
                                        <span>&bull;</span>
                                        <span>{{ __('Total:') }} <strong class="text-zinc-800 dark:text-zinc-200">₦{{ number_format((float) $item->total_amount, 2) }}</strong></span>
                                        <span>&bull;</span>
                                        <span>{{ __('Paid:') }} <strong class="text-green-600 dark:text-green-400">₦{{ number_format((float) $item->amount_paid, 2) }}</strong></span>
                                        @if (! $isOrphan && (float) $item->balance > 0)
                                            <span>&bull;</span>
                                            <span>{{ __('Due:') }} <strong class="text-red-600 dark:text-red-400">₦{{ number_format((float) $item->balance, 2) }}</strong></span>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                                    <flux:badge size="sm" :variant="$badgeVariantMap[$item->status] ?? 'zinc'">{{ ucfirst($item->status) }}</flux:badge>
                                    @if ($isOrphan)
                                        @can('invoices.delete')
                                            <flux:button variant="danger" size="xs" icon="trash" wire:click="confirmDeleteOrphanInvoice({{ $item->id }})">
                                                {{ __('Delete') }}
                                            </flux:button>
                                        @endcan
                                    @else
                                        @if (auth()->user()->can('payments.verify') && $item->status !== 'cancelled' && round((float) $item->balance, 2) > 0)
                                            <flux:button variant="primary" size="xs" icon="banknotes" wire:click="openRecordPaymentModal({{ $item->id }})">
                                                {{ __('Record Payment') }}
                                            </flux:button>
                                        @endif
                                        <flux:button variant="ghost" size="xs" icon="printer" :href="route('cms.invoices.print', $item)" target="_blank" title="{{ __('Print Invoice') }}" />
                                    @endif
                                </div>
                            </div>

                            @if ($sortedPayments->isNotEmpty())
                                <div class="rounded-lg border border-zinc-200/70 dark:border-zinc-700/60 bg-zinc-50/80 dark:bg-zinc-900/50 p-2.5 space-y-1.5">
                                    <div class="text-[10px] font-bold uppercase tracking-wider text-zinc-400 px-1">
                                        {{ __('Payments') }} ({{ $sortedPayments->count() }})
                                    </div>
                                    <div class="space-y-1.5">
                                        @foreach ($sortedPayments as $payment)
                                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-md border border-zinc-200/60 dark:border-zinc-700/50 bg-white dark:bg-zinc-800/80 px-2.5 py-2 text-xs min-w-0" wire:key="student-invoice-payment-{{ $payment->id }}">
                                                <div class="min-w-0 flex-1 space-y-0.5">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-semibold leading-tight {{ $payment->status === 'success' ? 'bg-green-50 text-green-700 dark:bg-green-950/60 dark:text-green-300' : ($payment->status === 'failed' ? 'bg-red-50 text-red-700 dark:bg-red-950/60 dark:text-red-300' : 'bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300') }}">
                                                            {{ ucfirst($payment->status) }}
                                                        </span>
                                                        <span class="font-bold text-zinc-900 dark:text-white">₦{{ number_format((float) $payment->amount_paid, 2) }}</span>
                                                        <span class="text-zinc-500 dark:text-zinc-400">&bull; {{ str_replace('_', ' ', ucfirst($payment->payment_method)) }}</span>
                                                    </div>
                                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                                        <span class="font-mono break-all">{{ $payment->reference }}</span>
                                                        <span>&bull;</span>
                                                        <span>{{ $payment->created_at?->format('M d, Y H:i') }}</span>
                                                    </div>
                                                </div>

                                                @if ($payment->status === 'success' && $payment->receipt)
                                                    <div class="shrink-0 self-start sm:self-center">
                                                        <flux:button variant="subtle" size="xs" icon="receipt-percent" :href="route('cms.invoices.receipt.print', $payment->receipt->receipt_number)" target="_blank">
                                                            {{ __('Receipt') }}
                                                        </flux:button>
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="py-8 text-center text-zinc-500 italic text-sm">
                            {{ __('No invoices recorded.') }}
                        </div>
                    @endforelse
                </div>

                @if ($studentInvoices->hasPages())
                    <div class="pt-2">
                        {{ $studentInvoices->links() }}
                    </div>
                @endif

                @if (auth()->user()->can('payments.verify') && $availableInvoices->isNotEmpty())
                    <div class="pt-4 border-t border-zinc-100 dark:border-zinc-800 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <flux:heading size="sm">{{ __('Available Ungenerated Invoices') }}</flux:heading>
                                <flux:text size="xs" class="text-zinc-500">{{ __('Applicable fee templates that have not yet been generated for this student.') }}</flux:text>
                            </div>
                        </div>

                        <div class="divide-y divide-zinc-200 dark:divide-zinc-700/70 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 bg-zinc-50/60 dark:bg-zinc-900/40">
                            @foreach ($availableInvoices as $availableInvoice)
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5" wire:key="available-invoice-{{ $availableInvoice->id }}">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-medium text-sm text-zinc-900 dark:text-white break-words">{{ $availableInvoice->title }}</span>
                                            <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60 whitespace-nowrap">{{ $availableInvoice->categoryLabel() }}</span>
                                        </div>
                                        <div class="text-xs text-zinc-500">
                                            {{ $availableInvoice->academicSession?->name }} &bull; ₦{{ number_format((float) $availableInvoice->total_amount, 2) }}
                                        </div>
                                    </div>
                                    <flux:button variant="primary" size="xs" icon="plus" wire:click="generateStudentInvoice({{ $availableInvoice->id }})" wire:loading.attr="disabled" class="self-start sm:self-center shrink-0">
                                        {{ __('Generate Invoice') }}
                                    </flux:button>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </flux:card>

            {{-- Credentials / O'Level Results --}}
            <flux:card class="space-y-6 min-w-0 overflow-hidden">
                <div class="flex items-center gap-3 border-b border-zinc-100 dark:border-zinc-800 pb-4">
                    <flux:icon.document-check class="size-6 text-zinc-400 shrink-0" />
                    <flux:heading size="lg">{{ __('Education Credentials') }}</flux:heading>
                </div>

                <div class="space-y-6">
                    @if($student->sitting_1_exam_type)
                        <div class="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-100 dark:border-zinc-800">
                            <flux:heading size="sm" class="mb-4 text-zinc-500 uppercase font-black tracking-widest text-[10px] break-words">
                                {{ $student->sitting_1_exam_type }} ({{ $student->sitting_1_exam_year }}) - #{{ $student->sitting_1_exam_number }}
                            </flux:heading>
                            
                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
                                <div class="text-center">
                                    <div class="text-[10px] font-black text-zinc-400 uppercase mb-1">English</div>
                                    <div class="font-black text-zinc-900 dark:text-white">{{ $student->subject_english }}</div>
                                </div>
                                <div class="text-center">
                                    <div class="text-[10px] font-black text-zinc-400 uppercase mb-1">Maths</div>
                                    <div class="font-black text-zinc-900 dark:text-white">{{ $student->subject_mathematics }}</div>
                                </div>
                                <div class="text-center">
                                    <div class="text-[10px] font-black text-zinc-400 uppercase mb-1">Biology</div>
                                    <div class="font-black text-zinc-900 dark:text-white">{{ $student->subject_biology }}</div>
                                </div>
                                <div class="text-center">
                                    <div class="text-[10px] font-black text-zinc-400 uppercase mb-1">Chemistry</div>
                                    <div class="font-black text-zinc-900 dark:text-white">{{ $student->subject_chemistry }}</div>
                                </div>
                                <div class="text-center">
                                    <div class="text-[10px] font-black text-zinc-400 uppercase mb-1">Physics</div>
                                    <div class="font-black text-zinc-900 dark:text-white">{{ $student->subject_physics }}</div>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if($student->sitting_2_exam_type)
                         <div class="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-100 dark:border-zinc-800">
                            <flux:heading size="sm" class="mb-4 text-zinc-500 uppercase font-black tracking-widest text-[10px]">
                                Second Sitting: {{ $student->sitting_2_exam_type }} ({{ $student->sitting_2_exam_year }})
                            </flux:heading>
                            <p class="text-xs text-zinc-500">{{ __('Verified secondary sitting credentials.') }}</p>
                        </div>
                    @endif
                    
                    @if(!$student->sitting_1_exam_type && !$student->sitting_2_exam_type)
                        <div class="py-8 text-center text-zinc-400 italic text-sm">
                            {{ __('No educational credentials on file.') }}
                        </div>
                    @endif
                </div>
            </flux:card>
        </div>

        {{-- Academic Profile & Logo --}}
        <div class="space-y-6 min-w-0">
            <flux:card class="space-y-6 flex flex-col items-center text-center min-w-0 overflow-hidden">
                @if($institutionLogo)
                    <img src="{{ $institutionLogo }}" class="h-20 w-auto grayscale opacity-50 contrast-125 mb-2">
                @endif

                <div class="space-y-1 min-w-0 w-full">
                    <flux:heading size="md" class="font-black break-words">{{ $student->institution->name }}</flux:heading>
                    <flux:subheading class="uppercase font-bold tracking-widest text-[10px]">{{ $student->institution->acronym }}</flux:subheading>
                </div>

                <div class="w-full space-y-4 pt-6 border-t border-zinc-100 dark:border-zinc-800">
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-zinc-500 font-bold uppercase tracking-widest text-[10px]">{{ __('Admission Year') }}</span>
                        <span class="font-black text-zinc-900 dark:text-white">{{ $student->admission_year }}</span>
                    </div>
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-zinc-500 font-bold uppercase tracking-widest text-[10px]">{{ __('Entry Level') }}</span>
                        <span class="font-black text-zinc-900 dark:text-white">{{ $student->entry_level }}L</span>
                    </div>
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-zinc-500 font-bold uppercase tracking-widest text-[10px]">{{ __('Current Level') }}</span>
                        <span class="font-black text-blue-600">{{ $currentLevel }}L</span>
                    </div>
                     <div class="flex justify-between items-center text-sm">
                        <span class="text-zinc-500 font-bold uppercase tracking-widest text-[10px]">{{ __('Profile Progress') }}</span>
                        <flux:badge color="zinc" size="sm" inset="top bottom">{{ $student->completion_percentage }}%</flux:badge>
                    </div>
                </div>
            </flux:card>

            {{-- Quick Links / Actions --}}
            <flux:card class="space-y-4 min-w-0 overflow-hidden">
                <flux:heading size="sm" class="uppercase font-black text-[10px] tracking-widest text-zinc-400 mb-2">{{ __('Quick Actions') }}</flux:heading>
                
                <flux:navlist>
                    <flux:navlist.item icon="arrow-path" :href="route('cms.students.registration', ['student_id' => $student->id])" wire:navigate>{{ __('Course Registration') }}</flux:navlist.item>
                    <flux:navlist.item icon="credit-card" href="#invoice-history">{{ __('Manage Invoices') }}</flux:navlist.item>
                    <flux:navlist.item icon="chart-bar" href="#">{{ __('View Transcript') }}</flux:navlist.item>
                    <flux:navlist.item icon="printer" href="#">{{ __('ID Card Request') }}</flux:navlist.item>
                </flux:navlist>
            </flux:card>
        </div>
    </div>

    {{-- Status Modal --}}
    <flux:modal name="change-status" variant="filled" class="w-full max-w-md">
        <form wire:submit="updateStatus" class="space-y-6">
            <div>
                <flux:heading size="lg" class="text-base sm:text-lg">{{ __('Change Student Status') }}</flux:heading>
                <flux:subheading class="text-xs sm:text-sm">{{ __('Modify the current administrative status of :name.', ['name' => $student->full_name]) }}</flux:subheading>
            </div>

            <flux:select wire:model.live="newStatus" :label="__('New Status')">
                <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
                <flux:select.option value="graduated">{{ __('Graduated') }}</flux:select.option>
                <flux:select.option value="suspended">{{ __('Suspended') }}</flux:select.option>
                <flux:select.option value="withdrawn">{{ __('Withdrawn') }}</flux:select.option>
            </flux:select>
            <flux:error name="newStatus" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Update Status') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Reset Password Modal --}}
    <flux:modal name="reset-password" variant="filled" class="w-full max-w-md space-y-6">
        <div>
            <flux:heading size="lg" class="text-base sm:text-lg">{{ __('Reset Student Password') }}</flux:heading>
            <flux:subheading class="text-xs sm:text-sm">{{ __('Are you sure you want to reset the login password for :name to default (12345678)?', ['name' => $student->full_name]) }}</flux:subheading>
        </div>

        <div class="rounded-xl bg-zinc-50 dark:bg-zinc-900 p-4 border border-zinc-200 dark:border-zinc-700/60 text-xs space-y-2.5">
            <div class="flex justify-between items-center gap-2">
                <span class="text-zinc-500 font-medium">{{ __('Student Name') }}</span>
                <span class="font-bold text-zinc-900 dark:text-zinc-100 text-right truncate">{{ $student->full_name }}</span>
            </div>
            <div class="flex justify-between items-center gap-2">
                <span class="text-zinc-500 font-medium">{{ __('Matric Number') }}</span>
                <span class="font-mono font-bold text-zinc-900 dark:text-zinc-100">{{ $student->matric_number }}</span>
            </div>
            <div class="flex justify-between items-center gap-2 pt-2 border-t border-zinc-200 dark:border-zinc-800">
                <span class="text-zinc-500 font-medium">{{ __('New Default Password') }}</span>
                <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/50 px-2 py-0.5 rounded border border-emerald-200 dark:border-emerald-800">12345678</span>
            </div>
        </div>

        <div class="flex gap-2">
            <flux:spacer />
            <flux:modal.close>
                <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            <flux:button variant="primary" color="red" wire:click="resetUserPassword">{{ __('Reset Password') }}</flux:button>
        </div>
    </flux:modal>

    {{-- Delete Orphan Student Invoice Modal --}}
    <flux:modal name="delete-orphan-student-invoice" variant="filled" class="w-full max-w-md space-y-6">
        <div>
            <flux:heading size="lg">{{ __('Delete Orphaned Student Invoice?') }}</flux:heading>
            <flux:subheading>{{ __('This invoice no longer has a parent template. Deleting it will permanently remove this record and any associated payment records.') }}</flux:subheading>
        </div>

        <div class="flex gap-2">
            <flux:spacer />
            <flux:modal.close>
                <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            <flux:button variant="danger" wire:click="deleteOrphanInvoice">{{ __('Delete') }}</flux:button>
        </div>
    </flux:modal>

    {{-- Record Student Payment Modal --}}
    <flux:modal name="record-student-payment" variant="filled" class="w-full max-w-md">
        <form wire:submit="saveStudentPayment" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Record Student Payment') }}</flux:heading>
                <flux:subheading>{{ __('Enter the payment details and choose whether to mark it as paid immediately or pending verification.') }}</flux:subheading>
            </div>

            @if ($selectedStudentInvoice)
                <div class="rounded-xl bg-zinc-50 dark:bg-zinc-900 p-4 border border-zinc-200 dark:border-zinc-700/60 text-xs space-y-2">
                    <div class="flex flex-wrap items-center gap-1.5 font-semibold text-sm text-zinc-900 dark:text-white break-words">
                        <span>{{ $selectedStudentInvoice->invoice?->title }}</span>
                        @if ($selectedStudentInvoice->invoice)
                            <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60 whitespace-nowrap">{{ $selectedStudentInvoice->invoice->categoryLabel() }}</span>
                        @endif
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
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                    {{ __('Save Payment') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
