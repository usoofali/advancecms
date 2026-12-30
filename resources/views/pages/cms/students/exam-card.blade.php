<?php

use App\Models\AcademicSession;
use App\Models\CbtPinAccessControl;
use App\Models\CourseRegistration;
use App\Models\RegistrationStatus;
use App\Models\Semester;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentCbtProfile;
use App\Models\StudentInvoice;
use App\Services\PaymentAccessService;
use App\Services\StudentInvoiceService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Examination Card')] class extends Component
{
    public ?Student $student = null;

    public int|string $session_id = '';

    public int|string $semester_id = '';

    public function mount(): void
    {
        Gate::authorize('registrations.print_exam_card');

        $user = auth()->user();

        // Students can only see their own
        if ($user->hasRole('Student')) {
            $this->student = Student::where('email', $user->email)->with('program.department.institution')->first();
        } else {
            // Staff can view a specific student via query param
            if (request()->has('student')) {
                $this->student = Student::with('program.department.institution')->find(request('student'));
            }
        }

        if (request()->has('session')) {
            $this->session_id = request('session');
        } else {
            $activeSession = AcademicSession::where('status', 'active')->first();
            if ($activeSession) {
                $this->session_id = $activeSession->id;
            }
        }

        if (request()->has('semester')) {
            $this->semester_id = request('semester');
        }
    }

    public function with(PaymentAccessService $accessService, StudentInvoiceService $invoiceService): array
    {
        $registrations = collect();
        $carryovers = collect();
        $regStatus = null;
        $session = null;
        $semester = null;
        $isActiveStudent = $this->student?->status === 'active';
        $canAccess = true;
        $missingInvoices = collect();
        $cbtPin = null;

        if ($this->student && $isActiveStudent && $this->session_id && $this->semester_id) {
            $session = AcademicSession::find($this->session_id);
            $semester = Semester::find($this->semester_id);

            // Check Payment Access
            $missingTemplates = $accessService->getMissingInvoicesForExamCard($this->student, $session, $semester);
            $canAccess = $missingTemplates->isEmpty();

            if ($canAccess) {
                $allRegistrations = CourseRegistration::with('course')
                    ->where('student_id', $this->student->id)
                    ->where('academic_session_id', $this->session_id)
                    ->where('semester_id', $this->semester_id)
                    ->get();

                $registrations = $allRegistrations->where('is_carryover', false)->values();
                $carryovers = $allRegistrations->where('is_carryover', true)->values();

                $regStatus = RegistrationStatus::where('student_id', $this->student->id)
                    ->where('academic_session_id', $this->session_id)
                    ->where('semester_id', $this->semester_id)
                    ->first();

                // Ensure CBT PIN exists for the semester
                $profile = StudentCbtProfile::firstOrCreate([
                    'student_id' => $this->student->id,
                    'academic_session_id' => $this->session_id,
                    'semester_id' => $this->semester_id,
                ], [
                    'cbt_pin' => (string) random_int(111111, 999999),
                    'last_generated_at' => now(),
                ]);
                $cbtPin = $profile->cbt_pin;
            } else {
                $missingInvoices = collect();
                // Find what invoice is blocking so the UI can show its details
                foreach ($missingTemplates as $template) {
                    $inv = $invoiceService->materializeInvoice($this->student, $template)
                        ?? StudentInvoice::query()
                            ->where('student_id', $this->student->id)
                            ->where('invoice_id', $template->id)
                            ->where('status', '!=', 'cancelled')
                            ->first();
                    if ($inv) {
                        $missingInvoices->push($inv->loadMissing(['invoice.academicSession', 'invoice.semester']));
                    }
                }
            }
        }

        $examOfficerSignature = null;
        if ($this->student && $this->student->institution_id) {
            $officerStaff = Staff::where('institution_id', $this->student->institution_id)
                ->whereNotNull('signature_path')
                ->where(function ($q) {
                    $q->whereHas('role', function ($rq) {
                        $rq->whereIn('role_name', ['Exam Officer', 'Examination Officer']);
                    })->orWhereHas('user.roles', function ($rq) {
                        $rq->whereIn('role_name', ['Exam Officer', 'Examination Officer']);
                    })->orWhere('designation', 'like', '%Exam%')
                      ->orWhere('designation', 'like', '%Examination%');
                })
                ->first();

            if ($officerStaff && $officerStaff->signature_path) {
                $examOfficerSignature = asset('storage/'.$officerStaff->signature_path);
            }
        }

        $isPinUnlocked = false;
        if ($this->student && $this->session_id && $this->semester_id) {
            $isPinUnlocked = CbtPinAccessControl::isUnlocked(
                $this->student->institution_id,
                (int) $this->session_id,
                (int) $this->semester_id,
                $this->student->program_id
            );
        }

        return [
            'sessions' => AcademicSession::orderBy('name', 'desc')->get(),
            'semesters' => $this->session_id ? Semester::where('academic_session_id', $this->session_id)->get() : [],
            'registrations' => $registrations,
            'carryovers' => $carryovers,
            'regStatus' => $regStatus,
            'session' => $session,
            'semester' => $semester,
            'canAccess' => $canAccess,
            'isActiveStudent' => $isActiveStudent,
            'missingInvoices' => $missingInvoices,
            'cbtPin' => $cbtPin,
            'examOfficerSignature' => $examOfficerSignature,
            'isPinUnlocked' => $isPinUnlocked,
            'printFilename' => \App\Support\PrintFilename::make([
                'Exam-Card',
                $this->student?->matric_number,
                $this->student?->full_name,
                $session?->name,
                $semester ? ucfirst($semester->name).'-Semester' : null,
            ], 'Exam-Card'),
        ];
    }
}; ?>

<div class="mx-auto max-w-4xl space-y-6 print:space-y-0 print:max-w-none print:m-0" data-print-title="{{ $printFilename }}">
    {{-- Filter UI (Hidden in Print) --}}
    <flux:card class="print:hidden space-y-6">
        <flux:heading size="lg">{{ __('Examination Card Generation') }}</flux:heading>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <flux:select wire:model.live="session_id" :label="__('Academic Session')">
                <option value="null">{{ __('Select Session') }}</option>
                @foreach ($sessions as $sessionOption)
                    <option value="{{ $sessionOption->id }}">{{ $sessionOption->name }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="semester_id" :label="__('Semester')" :disabled="!$session_id">
                <option value="null">{{ __('Select Semester') }}</option>
                @foreach ($semesters as $semesterOption)
                    <option value="{{ $semesterOption->id }}">{{ ucfirst($semesterOption->name) }}</option>
                @endforeach
            </flux:select>
        </div>

        @if ($student && $isActiveStudent && $session_id && $semester_id && $canAccess)
            <div class="flex justify-end pt-4 border-t border-zinc-100 dark:border-zinc-800">
                @can('registrations.print_exam_card')
                    <flux:button icon="printer" variant="primary" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})">
                        {{ __('Print Examination Card') }}
                    </flux:button>
                @endcan
            </div>
        @endif
    </flux:card>

    @if ($student && ! $isActiveStudent)
        <flux:card class="border-amber-200 bg-amber-50/40 dark:bg-amber-950/10 dark:border-amber-900/50">
            <div class="text-center py-10 px-6">
                <div class="w-16 h-16 bg-amber-100 dark:bg-amber-900/30 rounded-full flex items-center justify-center mx-auto mb-4">
                    <flux:icon.exclamation-triangle class="size-8 text-amber-600 dark:text-amber-400" />
                </div>
                <flux:heading size="xl" class="mb-2">{{ __('Examination Card Unavailable') }}</flux:heading>
                <flux:subheading class="max-w-md mx-auto">
                    {{ __('Examination cards can only be generated for students with an Active status. Current status: :status.', ['status' => ucfirst((string) $student->status)]) }}
                </flux:subheading>
            </div>
        </flux:card>
    @elseif ($student && $session_id && $semester_id)
        @if ($canAccess)
            {{-- Printable Card --}}
            <x-cms.exam-card-sheet
                :student="$student"
                :session="$session"
                :semester="$semester"
                :registrations="$registrations"
                :carryovers="$carryovers"
                :cbt-pin="$cbtPin"
                :is-pin-unlocked="$isPinUnlocked"
                :exam-officer-signature="$examOfficerSignature"
                :interactive-pin="true"
            />
        @else
            {{-- Payment Required UI --}}
            <flux:card class="border-red-200 bg-red-50/30 dark:bg-red-950/10 dark:border-red-900/50">
                <div class="text-center py-10 px-6">
                    <div
                        class="w-16 h-16 bg-red-100 dark:bg-red-900/30 rounded-full flex items-center justify-center mx-auto mb-6">
                        <flux:icon.credit-card class="size-8 text-red-600 dark:text-red-400" />
                    </div>

                    <flux:heading size="xl" class="mb-2">{{ __('Examination Fee Payment Required') }}</flux:heading>
                    <flux:subheading class="max-w-md mx-auto mb-8">
                        {{ __('To access and print your examination card for the selected semester, you must first complete the
                            required payment.') }}
                    </flux:subheading>

                    <div class="flex flex-col items-center gap-4">
                        @if (isset($missingInvoices) && $missingInvoices->isNotEmpty())
                            <div class="space-y-4 w-full max-w-sm mx-auto text-left">
                                @foreach ($missingInvoices as $inv)
                                    <div
                                        class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-xl p-4 shadow-sm flex items-center justify-between">
                                        <div class="min-w-0 pr-3">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="text-sm font-semibold text-zinc-900 dark:text-zinc-100 break-words">
                                                    {{ $inv->invoice->title }}
                                                </span>
                                                <x-invoice.badges :invoice="$inv->invoice" />
                                            </div>
                                            <div class="text-xs text-zinc-500 mt-0.5">
                                                {{ $inv->invoice->academicSession?->name }}
                                            </div>
                                            <div class="text-xs text-zinc-500 font-mono tracking-wider mt-1">
                                                ₦{{ number_format($inv->balance, 2) }}</div>
                                        </div>
                                        <flux:button href="{{ route('cms.students.portal-invoices') }}" variant="primary"
                                            size="sm" icon="credit-card" class="shrink-0">
                                            {{ __('Pay') }}
                                        </flux:button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <p class="mt-8 text-xs text-red-600 dark:text-red-400 font-medium">
                        {{ __('Note: Payments are processed instantly. Your card will be unlocked immediately after successful
                            transaction.') }}
                    </p>
                </div>
            </flux:card>
        @endif
    @else
        <div class="p-12 text-center border-2 border-dashed rounded-2xl text-zinc-400">
            <flux:icon.document-magnifying-glass class="size-12 mx-auto mb-4 text-zinc-300" />
            <h3 class="font-medium text-zinc-900 dark:text-white mb-1">{{ __('No Data Available') }}</h3>
            <p class="text-sm">{{ __('Please select a session and semester to generate your examination card.') }}</p>
        </div>
    @endif

    <style>
        @media print {
            *, *::before, *::after {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }

            body {
                font-family: Arial, Helvetica, sans-serif;
                background-color: white !important;
                background-image: none !important;
                color: black !important;
            }

            .mx-auto.max-w-4xl {
                max-width: 100%;
                width: 100%;
                padding: 0;
                margin: 0;
            }

            @page {
                margin: 5mm;
                size: A4 portrait;
            }

            .truncate {
                white-space: normal !important;
                overflow: visible !important;
                text-overflow: clip !important;
            }

            .max-w-\\[200px\\] {
                max-width: 100% !important;
            }
        }
    </style>
</div>