<?php

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StudentInvoice;
use App\Models\WebsiteSetting;
use App\Services\StudentInvoiceService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('My Invoices')] class extends Component {
    public function mount(): void
    {
        Gate::authorize('invoices.view_personal');
    }

    public $selectedInvoice;

    public $viewingReceipt;

    public float $paymentAmount = 0;

    public string $paymentMethod = 'bank_transfer';

    public string $paymentReference = '';

    public ?int $generatingInvoiceId = null;

    public ?int $editingPaymentId = null;

    public ?int $deletingPaymentId = null;

    public ?int $deletingOrphanInvoiceId = null;

    public ?int $selectedInvoiceId = null;

    public float $payingAmount = 0;

    public string $search = '';

    public string $filterStatus = '';

    public string $filterSession = '';

    public function student()
    {
        return Auth::user()->student;
    }

    public function allowsManualPayment(): bool
    {
        return WebsiteSetting::allowsManualInvoicePayment();
    }

    public function materializedInvoices()
    {
        return StudentInvoice::where('student_id', $this->student()?->id)
            ->with(['invoice.items', 'invoice.academicSession', 'payments.receipt'])
            ->when($this->search, function ($query) {
                $term = trim($this->search);
                $query->where(function ($outer) use ($term): void {
                    $outer->whereHas('invoice', function ($q) use ($term): void {
                        $q->where('title', 'like', '%'.$term.'%');
                    });

                    if (stripos('orphaned invoice (parent template deleted)', $term) !== false) {
                        $outer->orWhereDoesntHave('invoice');
                    }
                });
            })
            ->when($this->filterStatus, function ($query) {
                $query->where('status', $this->filterStatus);
            })
            ->when($this->filterSession, function ($query) {
                $query->whereHas('invoice', function ($q) {
                    $q->where('academic_session_id', $this->filterSession);
                });
            })
            ->latest()
            ->get();
    }

    private function canActOnInvoice(?StudentInvoice $invoice): bool
    {
        $student = $this->student();
        if (! $invoice || ! $student || (int) $invoice->student_id !== (int) $student->id) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Unauthorized invoice access.',
            ]);

            return false;
        }

        if ($invoice->isOrphan()) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'This invoice has no parent template (orphaned). No actions can be taken except deleting it.',
            ]);

            return false;
        }

        return true;
    }

    public function confirmDeleteOrphanInvoice(int $studentInvoiceId): void
    {
        Gate::authorize('invoices.view_personal');

        $student = $this->student();
        $studentInvoice = StudentInvoice::query()
            ->where('student_id', $student?->id)
            ->find($studentInvoiceId);

        if (! $studentInvoice) {
            return;
        }

        if (! $studentInvoice->isOrphan()) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Only orphaned invoices without a parent template can be deleted.',
            ]);

            return;
        }

        $this->deletingOrphanInvoiceId = $studentInvoice->id;
        $this->js('$flux.modal("confirm-orphan-invoice-deletion").show()');
    }

    public function deleteOrphanInvoice(): void
    {
        Gate::authorize('invoices.view_personal');

        $student = $this->student();
        $studentInvoice = $this->deletingOrphanInvoiceId
            ? StudentInvoice::query()->where('student_id', $student?->id)->find($this->deletingOrphanInvoiceId)
            : null;

        if ($studentInvoice) {
            if (! $studentInvoice->isOrphan()) {
                $this->dispatch('notify', [
                    'type' => 'error',
                    'message' => 'Only orphaned invoices without a parent template can be deleted.',
                ]);
            } else {
                DB::transaction(function () use ($studentInvoice): void {
                    $studentInvoice->delete();
                });

                $this->dispatch('notify', [
                    'type' => 'success',
                    'message' => 'Orphaned invoice deleted successfully.',
                ]);
            }
        }

        $this->deletingOrphanInvoiceId = null;
        $this->js('$flux.modal("confirm-orphan-invoice-deletion").close()');
    }

    public function sessions()
    {
        return \App\Models\AcademicSession::active()->latest()->get();
    }

    public function availableInvoices()
    {
        $student = $this->student();
        if (!$student) {
            return collect();
        }

        $service = app(StudentInvoiceService::class);

        return $service->getAvailableInvoices($student);
    }

    /**
     * Summary totals across all active (non-orphaned, non-cancelled) invoices of the student.
     *
     * @return array{total_invoiced: float, total_paid: float, total_due: float, count: int, available_count: int, available_total: float}
     */
    public function invoiceSummary(): array
    {
        $student = $this->student();
        if (! $student) {
            return [
                'total_invoiced' => 0.0,
                'total_paid' => 0.0,
                'total_due' => 0.0,
                'count' => 0,
                'available_count' => 0,
                'available_total' => 0.0,
            ];
        }

        $stats = StudentInvoice::query()
            ->where('student_id', $student->id)
            ->has('invoice')
            ->where('status', '!=', 'cancelled')
            ->selectRaw('COUNT(*) as invoice_count, COALESCE(SUM(total_amount), 0) as total_invoiced, COALESCE(SUM(amount_paid), 0) as total_paid, COALESCE(SUM(balance), 0) as total_due')
            ->first();

        $available = $this->availableInvoices();

        return [
            'total_invoiced' => (float) ($stats->total_invoiced ?? 0),
            'total_paid' => (float) ($stats->total_paid ?? 0),
            'total_due' => (float) ($stats->total_due ?? 0),
            'count' => (int) ($stats->invoice_count ?? 0),
            'available_count' => $available->count(),
            'available_total' => (float) $available->sum('total_amount'),
        ];
    }

    public function selectInvoice(StudentInvoice $invoice)
    {
        if (! $this->canActOnInvoice($invoice)) {
            return;
        }

        if (! $this->allowsManualPayment()) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Manual invoice payments are currently disabled. Please pay online.',
            ]);

            return;
        }

        $pendingPayment = $invoice->payments()->where('status', 'pending')->first();
        if ($pendingPayment) {
            $this->dispatch('notify', [
                'type' => 'warning',
                'message' => 'A pending payment of ₦' . number_format($pendingPayment->amount_paid, 2) . ' already exists for this invoice. You should either wait for verification, edit it, or delete the pending payment.',
            ]);

            return;
        }

        $this->editingPaymentId = null;
        $this->selectedInvoice = $invoice;
        $this->paymentAmount = $invoice->balance;
        $this->paymentMethod = 'bank_transfer';
        $this->paymentReference = '';

        $this->js('$flux.modal("record-payment").show()');
    }

    public function editPayment(Payment $payment)
    {
        if (! $this->canActOnInvoice($payment->studentInvoice)) {
            return;
        }

        if (! $this->allowsManualPayment() && $payment->payment_type === 'manual') {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Manual invoice payments are currently disabled. Please delete the pending manual payment and pay online.',
            ]);

            return;
        }

        if ($payment->status !== 'pending') {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Only pending payments can be edited.',
            ]);

            return;
        }

        $this->editingPaymentId = $payment->id;
        $this->selectedInvoice = $payment->studentInvoice;
        $this->paymentAmount = $payment->amount_paid;
        $this->paymentMethod = $payment->payment_method;
        $this->paymentReference = $payment->reference;

        $this->js('$flux.modal("record-payment").show()');
    }

    public function confirmGenerate($id)
    {
        $this->generatingInvoiceId = $id;
        $this->js('$flux.modal("confirm-generation").show()');
    }

    public function generate()
    {
        if (!$this->generatingInvoiceId) {
            return;
        }

        $invoice = Invoice::find($this->generatingInvoiceId);
        $student = $this->student();

        if ($student && $invoice) {
            $service = app(StudentInvoiceService::class);
            $service->materializeInvoice($student, $invoice);

            $this->dispatch('notify', [
                'type' => 'success',
                'message' => 'Invoice generated successfully.',
            ]);
        }

        $this->generatingInvoiceId = null;
        $this->js('$flux.modal("confirm-generation").close()');
    }

    public function submitPayment()
    {
        if (! $this->allowsManualPayment()) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Manual invoice payments are currently disabled. Please pay online.',
            ]);
            $this->js('$flux.modal("record-payment").close()');

            return;
        }

        $maxAmount = $this->selectedInvoice ? $this->selectedInvoice->balance : 0;

        $reference = trim($this->paymentReference);

        $this->validate([
            'paymentAmount' => ['required', 'numeric', 'min:1', 'max:' . $maxAmount],
            'paymentReference' => 'nullable|string|max:255',
            'paymentMethod' => 'required|string',
        ]);

        if (! $this->editingPaymentId && $this->selectedInvoice->payments()->where('status', 'pending')->exists()) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'A pending payment already exists for this invoice. Please either pay, edit, or delete the pending payment.',
            ]);
            $this->js('$flux.modal("record-payment").close()');

            return;
        }

        if ($reference === '') {
            $reference = 'MAN-' . strtoupper(Str::random(10));
        }

        $data = [
            'institution_id' => $this->selectedInvoice->institution_id,
            'amount_paid' => $this->paymentAmount,
            'payment_method' => $this->paymentMethod,
            'payment_type' => 'manual',
            'reference' => $reference,
            'status' => 'pending',
        ];

        if ($this->editingPaymentId) {
            $payment = Payment::find($this->editingPaymentId);
            $payment->update($data);
            $message = 'Payment updated successfully.';
        } else {
            $this->selectedInvoice->payments()->create($data);
            $message = 'Payment recorded and pending verification.';
        }

        $this->js('$flux.modal("record-payment").close()');
        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $message,
        ]);

        $this->selectedInvoice = null;
        $this->editingPaymentId = null;
    }

    public function confirmDeletePayment($id)
    {
        $payment = Payment::with('studentInvoice.invoice')->find($id);
        if (! $this->canActOnInvoice($payment?->studentInvoice)) {
            return;
        }

        $this->deletingPaymentId = $id;
        $this->js('$flux.modal("confirm-payment-deletion").show()');
    }

    public function deletePayment()
    {
        $payment = Payment::with('studentInvoice.invoice')->find($this->deletingPaymentId);
        if ($payment && $this->canActOnInvoice($payment->studentInvoice) && $payment->status === 'pending') {
            $payment->delete();
            $this->dispatch('notify', [
                'type' => 'success',
                'message' => 'Payment deleted successfully.',
            ]);
        }
        $this->deletingPaymentId = null;
        $this->js('$flux.modal("confirm-payment-deletion").close()');
    }

    public function selectInvoicePaymentAmount(StudentInvoice $invoice)
    {
        if (! $this->canActOnInvoice($invoice)) {
            return;
        }

        $pendingPayment = $invoice->payments()->where('status', 'pending')->where('payment_type', 'manual')->first();
        if ($pendingPayment) {
            $this->dispatch('notify', [
                'type' => 'warning',
                'message' => 'A pending manual payment of ₦' . number_format($pendingPayment->amount_paid, 2) . ' already exists for this invoice. Please wait for verification or delete the pending payment before paying online.',
            ]);

            return;
        }

        $this->selectedInvoiceId = $invoice->id;
        $this->payingAmount = $invoice->balance;
        $this->js('$flux.modal("online-payment-amount").show()');
    }

    public function payOnline()
    {
        $invoice = StudentInvoice::find($this->selectedInvoiceId);

        if (! $invoice) {
            return;
        }

        if (! $this->canActOnInvoice($invoice)) {
            $this->js('$flux.modal("online-payment-amount").close()');

            return;
        }

        if ($invoice->payments()->where('status', 'pending')->where('payment_type', 'manual')->exists()) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'A pending manual payment exists for this invoice. Please delete it before paying online.',
            ]);
            $this->js('$flux.modal("online-payment-amount").close()');

            return;
        }

        // 1. Basic validation
        if ($invoice->balance <= 0) {
            $this->dispatch('notify', [
                'type' => 'warning',
                'message' => 'This invoice is already fully paid.',
            ]);
            $this->js('$flux.modal("online-payment-amount").close()');
            return;
        }

        if ($this->payingAmount < 1000) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Minimum online payment amount is ₦1,000.',
            ]);
            return;
        }

        if ($this->payingAmount > $invoice->balance) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Payment amount cannot exceed the balance of ₦' . number_format($invoice->balance, 2),
            ]);
            return;
        }

        // 2. Check for missing config to prevent silent failures
        if (!config('services.paystack.secret_key')) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Paystack gateway is not configured. Please contact the administrator.',
            ]);
            return;
        }

        // 3. Prevent duplicate pending automated payments by cleaning them up
        $invoice->payments()
            ->where('status', 'pending')
            ->where('payment_type', 'automated')
            ->where('payment_method', 'paystack')
            ->delete();

        // 4. Create the payment record
        $payment = $invoice->payments()->create([
            'institution_id' => $invoice->institution_id,
            'amount_paid' => $this->payingAmount,
            'payment_method' => 'paystack',
            'payment_type' => 'automated',
            'reference' => 'PYS-' . strtoupper(\Illuminate\Support\Str::random(12)),
            'status' => 'pending',
        ]);

        try {
            $paystackService = app(\App\Services\PaystackService::class);
            $result = $paystackService->initializeTransaction($payment);

            if ($result && isset($result['checkout_url'])) {
                $payment->update(['gateway_order_no' => $result['gateway_order_no'] ?? $result['gateway_reference'] ?? null]);

                return redirect()->away($result['checkout_url']);
            }

            // If we get here, initialization failed returned null or missing data
            throw new \Exception('Failed to get checkout URL from Paystack.');

        } catch (\Exception $e) {
            // 5. Cleanup the "ghost" record on failure
            $payment->delete();

            \Illuminate\Support\Facades\Log::error('Paystack Checkout Error: ' . $e->getMessage());

            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Could not initialize Paystack transaction: ' . $e->getMessage(),
            ]);
        }
    }

    public function viewReceipt(StudentInvoice $invoice)
    {
        if (! $this->canActOnInvoice($invoice)) {
            return;
        }

        // For simplicity, we show the latest success receipt for this invoice
        $payment = $invoice->payments()->where('status', 'success')->latest()->first();
        if ($payment && $payment->receipt) {
            $this->viewingReceipt = $payment->receipt;
            $this->js('$flux.modal("view-receipt").show()');
        } else {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'No receipt found for this invoice.',
            ]);
        }
    }
};
?>

<div class="space-y-8">
    <div class="flex items-center justify-between">
        <div>
            <flux:heading size="xl">My Invoices</flux:heading>
            <flux:subheading>View and pay your school fees and other obligations.</flux:subheading>
        </div>
    </div>

    @if(!$this->student())
        <div class="p-4 bg-yellow-50 border border-yellow-200 rounded-xl flex items-center gap-3 text-yellow-700">
            <flux:icon.exclamation-triangle class="size-5" />
            <div class="text-sm font-semibold tracking-tight">
                Your account is not correctly linked to a student record. Please contact the administrator.
            </div>
        </div>
    @else
        @php $summary = $this->invoiceSummary(); @endphp
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <flux:card class="space-y-1">
                <flux:text size="xs" class="text-zinc-500 uppercase font-semibold tracking-wider">{{ __('Total Invoiced') }}</flux:text>
                <flux:heading size="xl">₦{{ number_format($summary['total_invoiced'], 2) }}</flux:heading>
                <flux:text size="xs" class="text-zinc-500">
                    {{ number_format($summary['count']) }} {{ Str::plural('invoice', $summary['count']) }}
                    @if($summary['available_count'] > 0)
                        &bull; {{ $summary['available_count'] }} {{ __('ungenerated') }} (₦{{ number_format($summary['available_total'], 2) }})
                    @endif
                </flux:text>
            </flux:card>

            <flux:card class="space-y-1 border-l-4 border-green-500">
                <flux:text size="xs" class="text-zinc-500 uppercase font-semibold tracking-wider">{{ __('Total Amount Paid') }}</flux:text>
                <flux:heading size="xl" class="text-green-600 dark:text-green-400">₦{{ number_format($summary['total_paid'], 2) }}</flux:heading>
                <flux:text size="xs" class="text-zinc-500">{{ __('Verified payments across your invoices') }}</flux:text>
            </flux:card>

            <flux:card class="space-y-1 border-l-4 {{ $summary['total_due'] > 0 ? 'border-red-500' : 'border-emerald-500' }}">
                <flux:text size="xs" class="text-zinc-500 uppercase font-semibold tracking-wider">{{ __('Total Amount Due') }}</flux:text>
                <flux:heading size="xl" class="{{ $summary['total_due'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                    ₦{{ number_format($summary['total_due'], 2) }}
                </flux:heading>
                <flux:text size="xs" class="text-zinc-500">
                    {{ $summary['total_due'] > 0 ? __('Remaining balance to be paid') : __('No outstanding balance') }}
                </flux:text>
            </flux:card>
        </div>

        <div class="space-y-6">
            <!-- Active Invoices Section -->
            <section class="space-y-4">
                <div class="flex flex-col md:flex-row md:items-end gap-4">
                    <div class="flex-1">
                        <flux:heading size="lg">Current Invoices</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">Filter and manage your academic financial records.
                        </flux:text>
                    </div>

                    <div class="flex flex-col sm:flex-row items-center gap-3">
                        <flux:input wire:model.live.debounce.300ms="search" placeholder="Search invoices..."
                            icon="magnifying-glass" class="w-full sm:w-64" />

                        <div class="flex items-center gap-2 w-full sm:w-auto">
                            <flux:select wire:model.live="filterStatus" class="w-full sm:w-36">
                                <flux:select.option value="">All Statuses</flux:select.option>
                                <flux:select.option value="paid">Paid</flux:select.option>
                                <flux:select.option value="partial">Partial</flux:select.option>
                                <flux:select.option value="pending">Pending</flux:select.option>
                                <flux:select.option value="cancelled">Cancelled</flux:select.option>
                            </flux:select>

                            <flux:select wire:model.live="filterSession" class="w-full sm:w-44">
                                <flux:select.option value="">All Sessions</flux:select.option>
                                @foreach($this->sessions() as $session)
                                    <flux:select.option value="{{ $session->id }}">{{ $session->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-6">
                    @forelse ($this->materializedInvoices() as $studentInvoice)
                        @php $isOrphan = $studentInvoice->isOrphan(); @endphp
                        <flux:card
                            class="!p-0 overflow-hidden shadow-sm transition-all hover:shadow-md {{ $isOrphan ? 'border-red-200 dark:border-red-900/70 bg-red-50/20 dark:bg-red-950/10' : 'border-zinc-200 dark:border-zinc-800' }}">
                            <!-- Invoice Header Summary -->
                            <div class="p-5 md:p-6 space-y-6">
                                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                                    <div class="space-y-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-semibold text-lg md:text-xl text-zinc-900 dark:text-white leading-tight">
                                                {{ $studentInvoice->invoice?->title ?? __('Orphaned Invoice (Parent Template Deleted)') }}
                                            </span>
                                            @if($isOrphan)
                                                <flux:badge color="red" size="sm">{{ __('Orphaned') }}</flux:badge>
                                            @elseif($studentInvoice->invoice)
                                                <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60 whitespace-nowrap">{{ $studentInvoice->invoice->categoryLabel() }}</span>
                                            @endif
                                        </div>
                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-zinc-500">
                                            <flux:text size="xs" class="flex items-center gap-1.5 whitespace-nowrap">
                                                <flux:icon.identification class="size-3.5" />
                                                #INV-{{ $studentInvoice->id }}
                                            </flux:text>
                                            @if($isOrphan)
                                                <flux:text size="xs" class="text-red-600 dark:text-red-400">
                                                    {{ __('Parent invoice no longer exists — no action allowed except deleting.') }}
                                                </flux:text>
                                            @else
                                                <flux:text size="xs" class="flex items-center gap-1.5 whitespace-nowrap">
                                                    <flux:icon.calendar class="size-3.5" />
                                                    Due: {{ $studentInvoice->invoice?->due_date?->format('M d, Y') ?? 'N/A' }}
                                                </flux:text>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-3">
                                        <flux:badge
                                            :variant="$studentInvoice->status === 'paid' ? 'success' : ($studentInvoice->status === 'cancelled' ? 'danger' : ($studentInvoice->status === 'unpaid' ? 'warning' : 'neutral'))"
                                            size="sm" class="px-3 py-1">
                                            {{ ucfirst($studentInvoice->status) }}
                                        </flux:badge>
                                    </div>
                                </div>

                                <div
                                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-6 pt-4 border-t border-zinc-100 dark:border-zinc-800/50">
                                    <div class="space-y-1">
                                        <flux:text weight="bold" class="text-2xl md:text-3xl text-zinc-900 dark:text-white">
                                            ₦{{ number_format($studentInvoice->total_amount, 2) }}
                                        </flux:text>
                                        @if($studentInvoice->balance > 0)
                                            <flux:text size="xs" class="text-zinc-500 flex items-center gap-1.5">
                                                <span class="inline-block size-2 rounded-full bg-red-400 animate-pulse"></span>
                                                Balance: <span
                                                    class="font-bold text-zinc-700 dark:text-zinc-300">₦{{ number_format($studentInvoice->balance, 2) }}</span>
                                            </flux:text>
                                        @else
                                            <flux:text size="xs" class="text-success-600 flex items-center gap-1 font-medium">
                                                <flux:icon.check-circle variant="micro" class="size-4" />
                                                Fully Paid
                                            </flux:text>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                                        @if($isOrphan)
                                            <flux:button variant="danger" size="sm" icon="trash"
                                                wire:click="confirmDeleteOrphanInvoice({{ $studentInvoice->id }})">
                                                {{ __('Delete Orphan Invoice') }}
                                            </flux:button>
                                        @elseif($studentInvoice->status !== 'paid' && $studentInvoice->status !== 'cancelled')
                                            <flux:button variant="subtle" size="sm" icon="printer"
                                                href="{{ route('cms.invoices.print', $studentInvoice->id) }}" target="_blank">
                                                {{ __('Print') }}
                                            </flux:button>
                                            @php
                                                $pendingPayment = $studentInvoice->payments->firstWhere('status', 'pending');
                                            @endphp
                                            @if($pendingPayment)
                                                <div class="inline-flex items-center gap-1.5 p-1 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-lg">
                                                    <flux:badge color="amber" size="sm" class="font-medium">
                                                        <flux:icon.clock class="size-3.5 inline mr-1" />
                                                        Pending (₦{{ number_format($pendingPayment->amount_paid, 2) }})
                                                    </flux:badge>
                                                    @if($this->allowsManualPayment() || $pendingPayment->payment_type !== 'manual')
                                                        <flux:button variant="subtle" size="xs" icon="pencil"
                                                            wire:click="editPayment({{ $pendingPayment->id }})" title="Edit Pending Payment">
                                                            Edit
                                                        </flux:button>
                                                    @endif
                                                    <flux:button variant="danger" size="xs" icon="trash"
                                                        wire:click="confirmDeletePayment({{ $pendingPayment->id }})" title="Delete Pending Payment">
                                                        Delete
                                                    </flux:button>
                                                </div>
                                            @else
                                                <flux:button variant="primary" size="sm"
                                                    wire:click="selectInvoicePaymentAmount({{ $studentInvoice->id }})"
                                                    icon="credit-card">
                                                    {{ __('Pay Online') }}
                                                </flux:button>
                                                @if($this->allowsManualPayment())
                                                    <flux:button size="sm" wire:click="selectInvoice({{ $studentInvoice->id }})"
                                                        icon="document-plus">
                                                        {{ __('Manual') }}
                                                    </flux:button>
                                                @endif
                                            @endif
                                        @elseif($studentInvoice->status === 'paid')
                                            <flux:button variant="subtle" size="sm" icon="printer"
                                                href="{{ route('cms.invoices.print', $studentInvoice->id) }}" target="_blank">
                                                {{ __('Print Invoice') }}
                                            </flux:button>
                                            @php
                                                $latestPayment = $studentInvoice->payments->where('status', 'success')->sortByDesc('created_at')->first();
                                            @endphp
                                            @if($latestPayment && $latestPayment->receipt)
                                                <flux:button variant="primary" size="sm" icon="printer"
                                                    href="{{ route('cms.invoices.receipt.print', $latestPayment->receipt->receipt_number) }}"
                                                    target="_blank">
                                                    {{ __('Latest Receipt') }}
                                                </flux:button>
                                            @endif
                                        @else
                                            <flux:button variant="subtle" size="sm" icon="printer"
                                                href="{{ route('cms.invoices.print', $studentInvoice->id) }}" target="_blank">
                                                {{ __('Print Invoice') }}
                                            </flux:button>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- Payment History Segment -->
                            @if($studentInvoice->payments->isNotEmpty())
                                <div
                                    class="border-t border-zinc-100 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/40 p-2 md:p-4">
                                    <div class="px-2 pb-2">
                                        <flux:text size="xs" weight="semibold" class="uppercase tracking-wider text-zinc-400">
                                            Payment History</flux:text>
                                    </div>
                                    <div class="space-y-2">
                                        @foreach($studentInvoice->payments as $payment)
                                            <div
                                                class="group py-4 px-4 bg-white dark:bg-zinc-800 rounded-xl border border-zinc-200/60 dark:border-zinc-700/60 shadow-sm transition-all hover:border-zinc-300 dark:hover:border-zinc-600">
                                                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                                                    <div class="flex flex-col md:flex-row md:items-center gap-3 md:gap-6">
                                                        <div class="flex items-center gap-3">
                                                            <flux:badge size="sm"
                                                                :color="$payment->status === 'success' ? 'green' : ($payment->status === 'failed' ? 'red' : 'neutral')"
                                                                class="w-20 justify-center">
                                                                {{ ucfirst($payment->status) }}
                                                            </flux:badge>
                                                            <flux:text weight="semibold"
                                                                class="text-zinc-900 dark:text-zinc-100 whitespace-nowrap">
                                                                ₦{{ number_format($payment->amount_paid, 2) }}
                                                            </flux:text>
                                                        </div>

                                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-500">
                                                            <span class="flex items-center gap-1.5">
                                                                <flux:icon.credit-card class="size-3.5 opacity-70" />
                                                                {{ str_replace('_', ' ', ucfirst($payment->payment_method)) }}
                                                            </span>
                                                            <span class="flex items-center gap-1.5">
                                                                <flux:icon.hashtag class="size-3.5 opacity-70" />
                                                                {{ $payment->reference }}
                                                            </span>
                                                            <span class="flex items-center gap-1.5">
                                                                <flux:icon.clock class="size-3.5 opacity-70" />
                                                                {{ $payment->created_at->format('M d, H:i') }}
                                                            </span>
                                                        </div>
                                                    </div>

                                                    @if(! $isOrphan)
                                                        <div
                                                            class="flex items-center gap-2 pt-3 lg:pt-0 border-t lg:border-t-0 border-zinc-100 dark:border-zinc-800 lg:opacity-0 group-hover:opacity-100 transition-opacity">
                                                            @if($payment->status === 'pending')
                                                                @if($this->allowsManualPayment() || $payment->payment_type !== 'manual')
                                                                    <flux:button variant="ghost" size="xs" icon="pencil"
                                                                        wire:click="editPayment({{ $payment->id }})">Edit</flux:button>
                                                                @endif
                                                                <flux:button variant="ghost" size="xs" icon="trash" color="red"
                                                                    wire:click="confirmDeletePayment({{ $payment->id }})">Delete</flux:button>
                                                            @elseif($payment->status === 'success' && $payment->receipt)
                                                                <flux:button variant="subtle" size="xs" icon="printer"
                                                                    href="{{ route('cms.invoices.receipt.print', $payment->receipt->receipt_number) }}"
                                                                    target="_blank">Receipt</flux:button>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </flux:card>
                    @empty
                        <flux:card class="py-8 text-center">
                            <flux:text class="text-zinc-500">You have no active invoices at the moment.</flux:text>
                        </flux:card>
                    @endforelse
                </div>
            </section>

            <!-- Available Templates Section -->
            @php $available = $this->availableInvoices(); @endphp
            @if($available->isNotEmpty())
                <section class="space-y-4">
                    <flux:heading size="lg">Available for Generation</flux:heading>
                    <flux:subheading>The following fees are applicable to you but have not been generated yet.</flux:subheading>

                    <div class="grid grid-cols-1 gap-4">
                        @foreach ($available as $invoice)
                            <flux:card class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-dashed">
                                <div class="space-y-0.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-medium text-sm text-zinc-900 dark:text-white">{{ $invoice->title }}</span>
                                        <span class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium leading-tight bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/60 whitespace-nowrap">{{ $invoice->categoryLabel() }}</span>
                                    </div>
                                    <flux:text size="sm" class="text-zinc-500">{{ $invoice->academicSession?->name }}</flux:text>
                                </div>

                                <div class="flex items-center gap-4 sm:gap-6 justify-between sm:justify-end">
                                    <flux:text weight="semibold" class="text-lg">₦{{ number_format($invoice->total_amount, 2) }}
                                    </flux:text>
                                    <flux:button variant="subtle" size="sm" icon="plus"
                                        wire:click="confirmGenerate({{ $invoice->id }})">
                                        Generate Invoice
                                    </flux:button>
                                </div>
                            </flux:card>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        @if($this->allowsManualPayment())
            <!-- Payment Modal -->
            <flux:modal name="record-payment" class="w-full max-w-lg">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg">{{ $editingPaymentId ? 'Edit Payment Record' : 'Record Manual Payment' }}
                        </flux:heading>
                        <flux:subheading>{{ $editingPaymentId ? 'Update the details of your submitted payment.' : 'Record
                                    details of your bank transfer or deposit.' }}</flux:subheading>
                    </div>

                    @if($selectedInvoice)
                        <div class="p-4 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg space-y-1">
                            <flux:text size="sm" class="text-zinc-500">Invoice: {{ $selectedInvoice->invoice->title }}</flux:text>
                            <flux:text size="sm" class="text-zinc-500">Total: ₦{{ number_format($selectedInvoice->total_amount, 2)
                                                }}</flux:text>
                            <flux:text size="sm" weight="medium">Balance Due: ₦{{ number_format($selectedInvoice->balance, 2) }}
                            </flux:text>
                        </div>
                    @endif

                    <form wire:submit="submitPayment" class="space-y-6">
                        <flux:field>
                            <flux:label>Amount to Pay</flux:label>
                            <flux:input type="number" wire:model="paymentAmount" prefix="₦" step="0.01"
                                max="{{ $selectedInvoice ? $selectedInvoice->balance : '' }}" />
                            <flux:error name="paymentAmount" />
                        </flux:field>

                        <flux:field>
                            <flux:label>Payment Method</flux:label>
                            <flux:select wire:model="paymentMethod">
                                <flux:select.option value="bank_transfer">Bank Transfer / Deposit</flux:select.option>
                                <flux:select.option value="pos">POS Terminal</flux:select.option>
                                <flux:select.option value="cash">Cash (at Bursary)</flux:select.option>
                                <flux:select.option value="paystack">Paystack / Fintech</flux:select.option>
                            </flux:select>
                            <flux:error name="paymentMethod" />
                        </flux:field>

                        <flux:field>
                            <flux:label>Payment Reference (Optional)</flux:label>
                            <flux:input wire:model="paymentReference" placeholder="e.g. Bank Teller No, Transfer Ref" />
                            <flux:error name="paymentReference" />
                        </flux:field>

                        <div class="flex items-center justify-end gap-3">
                            <flux:modal.close>
                                <flux:button variant="ghost">Cancel</flux:button>
                            </flux:modal.close>
                            <flux:button type="submit" variant="primary">{{ $editingPaymentId ? 'Update' : 'Submit' }} Payment
                            </flux:button>
                        </div>
                    </form>
                </div>
            </flux:modal>
        @endif

        <!-- Receipt Modal -->
        <flux:modal name="view-receipt" class="w-full max-w-xl">
            <div class="space-y-8 p-4">
                <div class="text-center space-y-2">
                    <flux:heading size="xl">{{ Auth::user()->institution->name ?? 'School Receipt' }}</flux:heading>
                    <flux:subheading>OFFICIAL PAYMENT RECEIPT</flux:subheading>
                </div>

                @if($viewingReceipt)
                    <div class="grid grid-cols-2 gap-8 border-y border-zinc-100 dark:border-zinc-800 py-6">
                        <div class="space-y-4">
                            <div>
                                <flux:text size="xs" class="text-zinc-500 uppercase tracking-wider">Student Name</flux:text>
                                <flux:text weight="medium">{{ $viewingReceipt->student->full_name }}</flux:text>
                            </div>
                            <div>
                                <flux:text size="xs" class="text-zinc-500 uppercase tracking-wider">Matric Number</flux:text>
                                <flux:text weight="medium">{{ $viewingReceipt->student->matric_number }}</flux:text>
                            </div>
                        </div>
                        <div class="text-right space-y-4">
                            <div>
                                <flux:text size="xs" class="text-zinc-500 uppercase tracking-wider">Receipt No</flux:text>
                                <flux:text weight="medium" class="text-blue-600">{{ $viewingReceipt->receipt_number }}
                                </flux:text>
                            </div>
                            <div>
                                <flux:text size="xs" class="text-zinc-500 uppercase tracking-wider">Date Issued</flux:text>
                                <flux:text weight="medium">{{ $viewingReceipt->issued_at?->format('M d, Y') ?? 'N/A' }}
                                </flux:text>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="flex items-center justify-between py-2 border-b border-zinc-100 dark:border-zinc-800">
                            <flux:text>Description</flux:text>
                            <flux:text>Amount</flux:text>
                        </div>
                        <div class="flex items-center justify-between">
                            <flux:text weight="medium">{{ $viewingReceipt->payment->studentInvoice->invoice?->title ?? __('Deleted Parent Invoice') }}
                            </flux:text>
                            <flux:text weight="semibold">₦{{ number_format($viewingReceipt->amount, 2) }}</flux:text>
                        </div>
                    </div>

                    <div class="pt-8 text-center space-y-4">
                        <flux:text size="sm" class="text-zinc-500 italic">This is a computer-generated receipt, no signature is
                            required.</flux:text>
                        <div class="flex justify-center gap-4 no-print">
                            <flux:button icon="printer" variant="subtle"
                                href="{{ route('cms.invoices.receipt.print', $viewingReceipt->receipt_number) }}"
                                target="_blank">Print Official Receipt</flux:button>
                            <flux:modal.close>
                                <flux:button variant="ghost">Close</flux:button>
                            </flux:modal.close>
                        </div>
                    </div>
                @endif
            </div>
        </flux:modal>

        <!-- Generation Confirmation Modal -->
        <flux:modal name="confirm-generation" class="w-full max-w-md">
            <form wire:submit="generate" class="space-y-6">
                <div>
                    <flux:heading size="lg">Generate This Invoice?</flux:heading>
                    <flux:subheading>This will create a personalized record of this fee for you to pay. This action is
                        usually required for registration.</flux:subheading>
                </div>

                <div class="flex items-center justify-end gap-3">
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">Confirm & Generate</flux:button>
                </div>
            </form>
        </flux:modal>

        <!-- Payment Deletion Confirmation Modal -->
        <flux:modal name="confirm-payment-deletion" class="w-full max-w-md">
            <form wire:submit="deletePayment" class="space-y-6">
                <div>
                    <flux:heading size="lg">Delete Payment Record?</flux:heading>
                    <flux:subheading>Are you sure you want to delete this payment record? This action cannot be undone
                        unless you re-submit it.</flux:subheading>
                </div>

                <div class="flex items-center justify-end gap-3">
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="danger">Confirm Delete</flux:button>
                </div>
            </form>
        </flux:modal>
        <!-- Orphan Invoice Deletion Confirmation Modal -->
        <flux:modal name="confirm-orphan-invoice-deletion" class="w-full max-w-md">
            <form wire:submit="deleteOrphanInvoice" class="space-y-6">
                <div>
                    <flux:heading size="lg">Delete Orphaned Invoice?</flux:heading>
                    <flux:subheading>This student invoice no longer has a parent invoice template. Deleting it will permanently remove this record and any associated payment entries.</flux:subheading>
                </div>

                <div class="flex items-center justify-end gap-3">
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="danger">Delete Orphan Invoice</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="online-payment-amount" class="w-full max-w-md">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Pay Online via Paystack</flux:heading>
                    <flux:subheading>Enter the amount you wish to pay. Minimum ₦1,000.</flux:subheading>
                </div>

                <flux:input label="Amount to Pay (₦)" type="number" wire:model="payingAmount" min="1000" step="0.01" />

                <div class="flex gap-2">
                    <flux:spacer />
                    <flux:button variant="ghost" x-on:click="$flux.modal('online-payment-amount').close()">Cancel
                    </flux:button>
                    <flux:button variant="primary" wire:click="payOnline" wire:loading.attr="disabled">Proceed to Paystack
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>