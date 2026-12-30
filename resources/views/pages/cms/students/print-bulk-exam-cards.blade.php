<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use App\Services\ActivityLogger;
use App\Services\BulkExamCardService;
use App\Support\PrintFilename;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.guest')] #[Title('Print Bulk Examination Cards')] class extends Component
{
    public int|string $session_id = '';

    public int|string $semester_id = '';

    public int|string $institution_id = '';

    public int|string $department_id = '';

    public int|string $program_id = '';

    public int|string $level = '';

    public string $batch = '';

    public string $search = '';

    public bool $only_cleared = true;

    public bool $only_registered = true;

    /** @var array<int, int> */
    public array $student_ids = [];

    public function mount(): void
    {
        Gate::authorize('registrations.bulk_print_exam_cards');

        $this->session_id = request('session_id', '');
        $this->semester_id = request('semester_id', '');
        $this->institution_id = request('institution_id', '');
        $this->department_id = request('department_id', '');
        $this->program_id = request('program_id', '');
        $this->level = request('level', '');
        $this->batch = (string) request('batch', '');
        $this->search = (string) request('search', '');
        $this->only_cleared = request('only_cleared', '1') !== '0';
        $this->only_registered = request('only_registered', '1') !== '0';

        $rawStudentIds = (string) request('student_ids', '');
        if (trim($rawStudentIds) !== '') {
            $this->student_ids = array_values(array_filter(array_map('intval', explode(',', $rawStudentIds))));
        }

        ActivityLogger::log(
            action: 'generated',
            module: 'Students',
            description: 'Opened bulk examination cards print view'
        );
    }

    public function with(BulkExamCardService $service): array
    {
        $user = auth()->user();
        $session = $this->session_id ? AcademicSession::find($this->session_id) : null;
        $semester = $this->semester_id ? Semester::find($this->semester_id) : null;

        $result = ($session && $semester)
            ? $service->buildForClass($user, $session, $semester, [
                'institution_id' => $this->institution_id,
                'department_id' => $this->department_id,
                'program_id' => $this->program_id,
                'level' => $this->level,
                'batch' => $this->batch,
                'search' => $this->search,
                'only_cleared' => $this->only_cleared,
                'only_registered' => $this->only_registered,
                'student_ids' => $this->student_ids,
            ], true)
            : [
                'roster' => collect(),
                'cards' => collect(),
                'counts' => ['total' => 0, 'eligible' => 0, 'uncleared' => 0, 'unregistered' => 0],
            ];

        $institution = Institution::find($this->institution_id ?: $user->institution_id);
        $department = $this->department_id ? Department::find($this->department_id) : null;
        $program = $this->program_id ? Program::find($this->program_id) : null;

        $printFilename = PrintFilename::make([
            'Exam-Cards',
            $institution?->acronym ?: $institution?->name,
            $department?->name,
            $program ? ($program->acronym ?: $program->name) : null,
            $this->level ? $this->level.'L' : null,
            $this->batch ? 'Batch-'.strtoupper($this->batch) : null,
            $session?->name,
            $semester ? ucfirst($semester->name).'-Semester' : null,
        ], 'Exam-Cards');

        $headerParts = array_filter([
            $program?->name ?? $department?->name,
            $this->level ? 'Level '.$this->level : null,
            $this->batch ? 'Batch '.strtoupper($this->batch) : 'All Batches',
            $session?->name,
            $semester ? ucfirst($semester->name).' Semester' : null,
        ]);

        return [
            'session' => $session,
            'semester' => $semester,
            'cards' => $result['cards'],
            'counts' => $result['counts'],
            'printFilename' => $printFilename,
            'headerSummary' => implode(' • ', $headerParts),
        ];
    }
}; ?>

<div class="min-h-screen bg-zinc-100 text-zinc-900 p-4 sm:p-8 print:p-0 print:bg-white print:min-h-0 print:h-auto" data-print-title="{{ $printFilename }}" data-print-title-immediate>
    {{-- Print Toolbar (Hidden in Print) --}}
    <div class="max-w-4xl mx-auto mb-6 bg-white border border-zinc-300 rounded-xl p-4 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4 print:hidden">
        <div>
            <h1 class="text-base font-bold text-zinc-900">
                {{ __('Bulk Examination Cards') }} ({{ $cards->count() }} {{ \Illuminate\Support\Str::plural('card', $cards->count()) }})
            </h1>
            <p class="text-xs text-zinc-600 mt-0.5">{{ $headerSummary }}</p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('cms.students.bulk-exam-cards') }}"
                class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-zinc-700 bg-zinc-100 hover:bg-zinc-200 rounded-lg transition-colors">
                {{ __('Back') }}
            </a>
            @if ($cards->isNotEmpty())
                <button
                    type="button"
                    onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})"
                    class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-white bg-zinc-900 hover:bg-zinc-800 rounded-lg transition-colors cursor-pointer">
                    {{ __('Print All Cards') }} ({{ $cards->count() }})
                </button>
            @endif
        </div>
    </div>

    @if ($cards->isEmpty())
        <div class="max-w-4xl mx-auto bg-white border border-zinc-300 rounded-xl p-12 text-center text-zinc-600">
            <p class="font-semibold text-zinc-900">{{ __('No Eligible Examination Cards Found') }}</p>
            <p class="text-sm mt-1">{{ __('Adjust your class filters or clearance settings and try again.') }}</p>
        </div>
    @else
        <div class="max-w-4xl mx-auto space-y-8 print:max-w-none print:space-y-0 print:m-0">
            @foreach ($cards as $card)
                <div class="{{ $loop->last ? 'bulk-exam-card-page' : 'bulk-exam-card-page break-after-page' }}">
                    <x-cms.exam-card-sheet
                        :student="$card['student']"
                        :session="$session"
                        :semester="$semester"
                        :registrations="$card['registrations']"
                        :carryovers="$card['carryovers']"
                        :cbt-pin="$card['cbtPin']"
                        :is-pin-unlocked="$card['isPinUnlocked']"
                        :exam-officer-signature="$card['examOfficerSignature']"
                        :interactive-pin="false"
                    />
                </div>
            @endforeach
        </div>
    @endif

    <style>
        @media print {
            *, *::before, *::after {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }

            html, body {
                font-family: Arial, Helvetica, sans-serif;
                background-color: white !important;
                background-image: none !important;
                color: black !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            @page {
                margin: 5mm;
                size: A4 portrait;
            }

            .bulk-exam-card-page.break-after-page {
                break-after: page;
                page-break-after: always;
            }

            .bulk-exam-card-page:last-child {
                break-after: auto;
                page-break-after: auto;
            }

            .truncate {
                white-space: normal !important;
                overflow: visible !important;
                text-overflow: clip !important;
            }

            .max-w-\[200px\] {
                max-width: 100% !important;
            }
        }
    </style>
</div>
