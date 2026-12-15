<?php

use App\Models\AcademicSession;
use App\Models\BookletBatch;
use App\Models\Course;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use App\Services\BookletGenerationService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.guest')] #[Title('Examination Attendance Sheet')] class extends Component
{
    public ?Institution $institution = null;

    public ?AcademicSession $session = null;

    public ?Semester $semester = null;

    public ?Course $course = null;

    public ?Program $program = null;

    public ?BookletBatch $batch = null;

    public ?int $level = null;

    public string $examDate = '';

    public string $examTime = '';

    public string $venue = '';

    public bool $includeCarryover = true;

    public bool $showSubmitColumn = true;

    public function mount(): void
    {
        Gate::authorize('booklets.view');

        $user = auth()->user();
        $instId = (int) (request('institution_id') ?: $user->institution_id);

        if (! $user->hasRole('Super Admin') && $user->institution_id && $instId !== (int) $user->institution_id) {
            abort(403, 'Unauthorized.');
        }

        $this->institution = Institution::findOrFail($instId);
        $this->session = AcademicSession::findOrFail((int) request('session_id'));
        $this->semester = Semester::findOrFail((int) request('semester_id'));
        $this->course = Course::with(['department', 'program'])->findOrFail((int) request('course_id'));
        $this->program = request('program_id') ? Program::find((int) request('program_id')) : null;
        $this->batch = request('batch_id') ? BookletBatch::with(['template', 'invoice'])->find((int) request('batch_id')) : null;
        $this->level = request('level') ? (int) request('level') : null;
        $this->examDate = (string) request('exam_date', '');
        $this->examTime = (string) request('exam_time', '');
        $this->venue = (string) request('venue', '');
        $this->includeCarryover = request()->boolean('include_carryover', true);
        $this->showSubmitColumn = request()->boolean('show_submit_column', true);
    }

    public function with(BookletGenerationService $service): array
    {
        $roster = $service->courseAttendanceRoster(
            institutionId: $this->institution->id,
            sessionId: $this->session->id,
            semesterId: $this->semester->id,
            courseId: $this->course->id,
            programId: $this->program?->id,
            level: $this->level,
            includeCarryover: $this->includeCarryover,
            batchId: $this->batch?->id
        );

        $logoUrl = $this->institution->logo_path ? Storage::url($this->institution->logo_path) : null;
        $printFilename = Str::slug("{$this->course->course_code}-{$this->session->name}-attendance-sheet");

        return [
            'roster' => $roster,
            'logoUrl' => $logoUrl,
            'printFilename' => $printFilename,
        ];
    }
}; ?>

<div class="min-h-screen bg-zinc-200 dark:bg-zinc-950 pb-10 print:bg-white print:min-h-0 print:pb-0">
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
        }
        @media print {
            html, body {
                background: #ffffff !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            thead {
                display: table-header-group;
            }
            tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>

    {{-- Screen Print Control Bar --}}
    <div class="print:hidden sticky top-0 z-40 border-b border-zinc-300 dark:border-zinc-800 bg-white/95 dark:bg-zinc-900/95 backdrop-blur px-3 sm:px-4 py-3 mb-6">
        <div class="max-w-4xl mx-auto flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <a href="{{ route('cms.booklets.attendance', ['institution_id' => $institution->id, 'session_id' => $session->id, 'semester_id' => $semester->id, 'course_id' => $course->id]) }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-zinc-300 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 hover:bg-zinc-50 dark:hover:bg-zinc-800 shrink-0">
                    &larr; {{ __('Back') }}
                </a>
                <div class="text-xs text-zinc-600 dark:text-zinc-300 truncate">
                    <span class="font-bold text-zinc-900 dark:text-white">{{ $course->course_code }}</span> &bull;
                    {{ $roster->count() }} {{ __('Candidate(s)') }}
                </div>
            </div>

            <button type="button"
                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-1.5 rounded-lg text-xs font-semibold bg-zinc-900 text-white hover:bg-zinc-800 cursor-pointer shadow-xs"
                onclick="(function(t){ var p=document.title; if(t){ document.title=t; } var r=function(){ document.title=p; window.removeEventListener('afterprint', r); }; window.addEventListener('afterprint', r); window.print(); setTimeout(r, 2500); })({{ \Illuminate\Support\Js::from($printFilename) }});">
                {{ __('Print / Save PDF') }}
            </button>
        </div>
    </div>

    {{-- A4 Portrait Sheet --}}
    <div class="px-2 sm:px-4 print:px-0">
    <div class="max-w-[210mm] mx-auto bg-white text-zinc-900 p-4 sm:p-8 shadow-xl print:shadow-none print:p-0 print:max-w-none"
        style="font-family: Arial, Helvetica, sans-serif;">

        {{-- Sheet Header --}}
        <div class="flex flex-col sm:flex-row print:flex-row items-center gap-3 sm:gap-4 border-b-2 border-zinc-900 pb-3 mb-4 text-center">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="Logo" class="h-14 w-14 object-contain shrink-0" />
            @endif
            <div class="flex-1 text-center">
                <h1 class="text-base font-black uppercase tracking-wide text-zinc-900">{{ $institution->name }}</h1>
                @if ($institution->address)
                    <p class="text-[11px] text-zinc-600">{{ $institution->address }}</p>
                @endif
                <div class="mt-1 inline-block px-3 py-0.5 bg-zinc-900 text-white text-[11px] font-extrabold uppercase tracking-wider rounded-xs">
                    {{ __('Examination Attendance & Booklet Sign-Off Sheet') }}
                </div>
            </div>
        </div>

        {{-- Exam Metadata Grid --}}
        @php
            $headerProgramName = $program?->name ?? $course->program?->name ?? $course->department?->name ?? '—';
            $courseLevel = $course->level ? $course->level.'L' : '—';
        @endphp
        <div class="grid grid-cols-1 sm:grid-cols-3 print:grid-cols-3 gap-x-4 gap-y-1.5 text-xs mb-4 p-3 rounded border border-zinc-300 bg-zinc-50">
            <div><span class="font-bold text-zinc-500 uppercase">{{ __('Course:') }}</span> <span class="font-bold">{{ $course->course_code }} — {{ $course->title }}</span></div>
            <div><span class="font-bold text-zinc-500 uppercase">{{ __('Program:') }}</span> <span class="font-bold">{{ $headerProgramName }}</span></div>
            <div><span class="font-bold text-zinc-500 uppercase">{{ __('Level:') }}</span> <span class="font-bold">{{ $courseLevel }}</span></div>
            <div><span class="font-bold text-zinc-500 uppercase">{{ __('Session / Semester:') }}</span> <span class="font-bold">{{ $session->name }} ({{ ucfirst($semester->name) }})</span></div>
            <div><span class="font-bold text-zinc-500 uppercase">{{ __('Registered:') }}</span> <span class="font-bold">{{ $roster->count() }} {{ __('Candidate(s)') }}</span></div>
            <div><span class="font-bold text-zinc-500 uppercase">{{ __('Date / Time:') }}</span> <span class="font-semibold">{{ trim($examDate.' '.$examTime) ?: '________________' }}</span></div>
            <div>
                <span class="font-bold text-zinc-500 uppercase">{{ __('Venue / Serials:') }}</span>
                <span class="font-semibold">
                    {{ $venue ?: '________' }}
                    @if ($batch && $batch->template)
                        ({{ $batch->template->formatSerial($batch->start_serial) }}–{{ $batch->template->formatSerial($batch->end_serial) }})
                    @endif
                </span>
            </div>
            @if ($batch && $batch->invoice)
                <div class="sm:col-span-2 print:col-span-2">
                    <span class="font-bold text-zinc-500 uppercase">{{ __('Invoice:') }}</span>
                    <span class="font-semibold">{{ $batch->invoice->title }} ({{ $batch->invoice->categoryLabel() }}){{ $batch->min_payment_percentage !== null ? ' • Min ' . $batch->min_payment_percentage . '% Paid' : '' }}</span>
                </div>
            @endif
        </div>

        {{-- Candidate Sign-Off Table --}}
        <div class="overflow-x-auto print:overflow-visible">
        <table class="w-full border-collapse text-[11px] border border-zinc-800">
            <thead>
                <tr class="bg-zinc-100 text-zinc-900 uppercase">
                    <th class="border border-zinc-800 px-2 py-2 text-center w-9">{{ __('S/N') }}</th>
                    <th class="border border-zinc-800 px-2 py-2 text-left w-36">{{ __('Adm. / Matric No.') }}</th>
                    <th class="border border-zinc-800 px-2 py-2 text-left">{{ __('Candidate Name') }}</th>
                    <th class="border border-zinc-800 px-2 py-2 text-center w-32">{{ __('Booklet Serial') }}</th>
                    <th class="border border-zinc-800 px-2 py-2 text-center w-32">{{ __('Sign In') }}</th>
                    @if ($showSubmitColumn)
                        <th class="border border-zinc-800 px-2 py-2 text-center w-32">{{ __('Submit Sign') }}</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($roster as $idx => $student)
                    <tr>
                        <td class="border border-zinc-800 px-2 py-2.5 text-center font-semibold">{{ $idx + 1 }}</td>
                        <td class="border border-zinc-800 px-2 py-2.5 font-mono font-bold">{{ $student['admission_number'] }}</td>
                        <td class="border border-zinc-800 px-2 py-2.5">
                            {{ $student['full_name'] }}
                            @if ($student['is_carryover'])
                                <span class="ml-1 text-[9px] font-bold px-1 border border-zinc-500 rounded uppercase">CO</span>
                            @endif
                        </td>
                        <td class="border border-zinc-800 px-2 py-2.5 text-center font-mono font-bold">
                            {{ $student['serial_number'] ?: '' }}
                        </td>
                        <td class="border border-zinc-800 px-2 py-2.5">&nbsp;</td>
                        @if ($showSubmitColumn)
                            <td class="border border-zinc-800 px-2 py-2.5">&nbsp;</td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $showSubmitColumn ? 6 : 5 }}" class="border border-zinc-800 p-6 text-center text-zinc-500">
                            {{ __('No registered students found for this course.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>

        {{-- Invigilator & Exam Officer Sign-Off --}}
        <div class="mt-6 pt-4 border-t border-zinc-300 grid grid-cols-1 sm:grid-cols-3 print:grid-cols-3 gap-6 text-[11px]">
            <div>
                <div class="font-bold text-zinc-600 uppercase mb-4">{{ __('Scripts Summary') }}</div>
                <div class="space-y-1.5">
                    <div>{{ __('Registered:') }} <strong>{{ $roster->count() }}</strong></div>
                    <div>{{ __('Total Present:') }} ______________</div>
                    <div>{{ __('Scripts Submitted:') }} ______________</div>
                </div>
            </div>
            <div>
                <div class="font-bold text-zinc-600 uppercase mb-7">{{ __('Chief Invigilator') }}</div>
                <div class="border-b border-dotted border-zinc-800 mb-1"></div>
                <div class="text-[10px] text-zinc-500">{{ __('Name, Signature & Date') }}</div>
            </div>
            <div>
                <div class="font-bold text-zinc-600 uppercase mb-7">{{ __('Examination Officer') }}</div>
                <div class="border-b border-dotted border-zinc-800 mb-1"></div>
                <div class="text-[10px] text-zinc-500">{{ __('Name, Signature & Date') }}</div>
            </div>
        </div>
    </div>
    </div>
</div>
