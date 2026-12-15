<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use App\Services\BookletGenerationService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Course Exam Attendance Sheets')] class extends Component
{
    #[Url]
    public string $institution_id = '';

    #[Url]
    public string $session_id = '';

    #[Url]
    public string $semester_id = '';

    #[Url]
    public string $program_id = '';

    #[Url]
    public string $level = '';

    #[Url]
    public string $course_id = '';

    public string $exam_date = '';

    public string $exam_time = '';

    public string $venue = '';

    public bool $include_carryover = true;

    public bool $show_submit_column = true;

    public function mount(): void
    {
        Gate::authorize('booklets.view');
        $user = auth()->user();

        if (! $this->canSwitchInstitution() && $user->institution_id) {
            $this->institution_id = (string) $user->institution_id;
        } elseif ($this->institution_id === '') {
            $this->institution_id = (string) (Institution::orderBy('name')->value('id') ?? '');
        }

        if ($this->session_id === '') {
            $activeSession = AcademicSession::where('status', 'active')->first();
            if ($activeSession) {
                $this->session_id = (string) $activeSession->id;
                $activeSem = Semester::where('academic_session_id', $activeSession->id)->first();
                if ($activeSem) {
                    $this->semester_id = (string) $activeSem->id;
                }
            }
        }
    }

    private function canSwitchInstitution(): bool
    {
        $user = auth()->user();

        return $user->hasRole('Super Admin') || ! $user->institution_id;
    }

    public function updatedInstitutionId(): void
    {
        $this->program_id = '';
        $this->course_id = '';
    }

    public function updatedSessionId(): void
    {
        $this->semester_id = '';
    }

    public function updatedProgramId(): void
    {
        $this->course_id = '';
    }

    public function updatedLevel(): void
    {
        $this->course_id = '';
    }

    public function with(BookletGenerationService $service): array
    {
        $user = auth()->user();
        $canSwitchInstitution = $this->canSwitchInstitution();
        $effectiveInstId = $canSwitchInstitution
            ? ($this->institution_id !== '' ? (int) $this->institution_id : null)
            : (int) $user->institution_id;

        $semesters = $this->session_id !== ''
            ? Semester::where('academic_session_id', (int) $this->session_id)->get()
            : collect();

        $selectedSemester = $this->semester_id !== '' ? $semesters->firstWhere('id', (int) $this->semester_id) : null;

        $courses = $effectiveInstId
            ? Course::query()
                ->where('institution_id', $effectiveInstId)
                ->when($this->program_id !== '', fn ($q) => $q->where('program_id', (int) $this->program_id))
                ->when($this->level !== '', fn ($q) => $q->where('level', (int) $this->level))
                ->when($selectedSemester, function ($q) use ($selectedSemester): void {
                    $val = strtolower((string) $selectedSemester->name) === 'first' ? 1 : 2;
                    $q->where('semester', $val);
                })
                ->orderBy('course_code')
                ->get()
            : collect();

        $roster = collect();
        if ($effectiveInstId && $this->session_id !== '' && $this->semester_id !== '' && $this->course_id !== '') {
            $roster = $service->courseAttendanceRoster(
                institutionId: $effectiveInstId,
                sessionId: (int) $this->session_id,
                semesterId: (int) $this->semester_id,
                courseId: (int) $this->course_id,
                programId: $this->program_id !== '' ? (int) $this->program_id : null,
                level: $this->level !== '' ? (int) $this->level : null,
                includeCarryover: $this->include_carryover
            );
        }

        $printUrl = ($effectiveInstId && $this->session_id !== '' && $this->semester_id !== '' && $this->course_id !== '')
            ? route('cms.booklets.print-attendance', array_filter([
                'institution_id' => $effectiveInstId,
                'session_id' => $this->session_id,
                'semester_id' => $this->semester_id,
                'program_id' => $this->program_id ?: null,
                'level' => $this->level ?: null,
                'course_id' => $this->course_id,
                'exam_date' => $this->exam_date ?: null,
                'exam_time' => $this->exam_time ?: null,
                'venue' => $this->venue ?: null,
                'include_carryover' => $this->include_carryover ? 1 : 0,
                'show_submit_column' => $this->show_submit_column ? 1 : 0,
            ], fn ($v) => $v !== null))
            : null;

        return [
            'canSwitchInstitution' => $canSwitchInstitution,
            'institutions' => $canSwitchInstitution ? Institution::orderBy('name')->get() : collect(),
            'sessions' => AcademicSession::orderByDesc('id')->get(),
            'semesters' => $semesters,
            'programs' => $effectiveInstId ? Program::where('institution_id', $effectiveInstId)->orderBy('name')->get() : collect(),
            'courses' => $courses,
            'roster' => $roster,
            'printUrl' => $printUrl,
        ];
    }
}; ?>

<div class="p-4 sm:p-6 space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex-1 min-w-0 space-y-1">
            <flux:heading size="xl">{{ __('Course Exam Attendance Sheets') }}</flux:heading>
            <flux:subheading>{{ __('Generate printable sign-in & script sign-off attendance sheets for all students registered in a course.') }}</flux:subheading>
        </div>
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full lg:w-auto shrink-0">
            <flux:button variant="ghost" icon="arrow-left" :href="route('cms.booklets.index')" wire:navigate class="w-full sm:w-auto justify-center">
                {{ __('Back to Booklets') }}
            </flux:button>
            @if ($printUrl)
                <flux:button variant="primary" icon="printer" :href="$printUrl" target="_blank" class="w-full sm:w-auto justify-center">
                    {{ __('Print Attendance Sheet') }}
                </flux:button>
            @endif
        </div>
    </div>

    <flux:card class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            @if ($canSwitchInstitution)
                <flux:select wire:model.live="institution_id" :label="__('Institution')">
                    <option value="">{{ __('-- Choose Institution --') }}</option>
                    @foreach ($institutions as $inst)
                        <option value="{{ $inst->id }}">{{ $inst->acronym ?: $inst->name }}</option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="session_id" :label="__('Session')">
                <option value="">{{ __('-- Session --') }}</option>
                @foreach ($sessions as $s)
                    <option value="{{ $s->id }}">{{ $s->name }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="semester_id" :label="__('Semester')" :disabled="$session_id === ''">
                <option value="">{{ __('-- Semester --') }}</option>
                @foreach ($semesters as $sem)
                    <option value="{{ $sem->id }}">{{ ucfirst($sem->name) }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="program_id" :label="__('Program (Optional)')">
                <option value="">{{ __('All Programs') }}</option>
                @foreach ($programs as $prog)
                    <option value="{{ $prog->id }}">{{ $prog->acronym ? $prog->acronym . ' - ' : '' }}{{ $prog->name }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="level" :label="__('Level (Optional)')">
                <option value="">{{ __('All Levels') }}</option>
                @foreach ([100, 200, 300, 400] as $lvl)
                    <option value="{{ $lvl }}">{{ $lvl }}L</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="course_id" :label="__('Course')" class="{{ $canSwitchInstitution ? '' : 'lg:col-span-2' }}">
                <option value="">{{ __('-- Choose Course --') }}</option>
                @foreach ($courses as $course)
                    <option value="{{ $course->id }}">{{ $course->course_code }} - {{ $course->title }}</option>
                @endforeach
            </flux:select>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-2 border-t border-zinc-100 dark:border-zinc-800 items-center">
            <flux:input wire:model.live="exam_date" :label="__('Exam Date (Optional)')" placeholder="e.g. 15 Dec, 2026" />
            <flux:input wire:model.live="exam_time" :label="__('Exam Time (Optional)')" placeholder="e.g. 09:00 AM - 11:00 AM" />
            <flux:input wire:model.live="venue" :label="__('Venue / Hall (Optional)')" placeholder="e.g. Main Hall A" />
            <flux:checkbox wire:model.live="include_carryover" :label="__('Include Carryover Students')" />
            <flux:checkbox wire:model.live="show_submit_column" :label="__('Include Script Submit Sign')" />
        </div>
    </flux:card>

    @if ($course_id !== '' && $session_id !== '' && $semester_id !== '')
        <flux:card>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                <div>
                    <flux:heading size="md">{{ __('Registered Candidate Roster (:count)', ['count' => $roster->count()]) }}</flux:heading>
                    <flux:subheading size="xs">{{ __('Issued Booklet Serial Nos. are automatically matched when booklets have been generated for this course.') }}</flux:subheading>
                </div>
                @if ($printUrl && $roster->isNotEmpty())
                    <flux:button variant="primary" size="sm" icon="printer" :href="$printUrl" target="_blank" class="w-full sm:w-auto justify-center">
                        {{ __('Print Attendance Sheet') }}
                    </flux:button>
                @endif
            </div>

            <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('S/N') }}</flux:table.column>
                    <flux:table.column>{{ __('Matric / Adm. No.') }}</flux:table.column>
                    <flux:table.column>{{ __('Candidate Name') }}</flux:table.column>
                    <flux:table.column class="hidden sm:table-cell">{{ __('Program / Level') }}</flux:table.column>
                    <flux:table.column>{{ __('Booklet Serial No.') }}</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($roster as $idx => $student)
                        <flux:table.row>
                            <flux:table.cell>{{ $idx + 1 }}</flux:table.cell>
                            <flux:table.cell class="font-mono font-semibold whitespace-nowrap">{{ $student['admission_number'] }}</flux:table.cell>
                            <flux:table.cell>
                                <div>
                                    <span>{{ $student['full_name'] }}</span>
                                    @if ($student['is_carryover'])
                                        <flux:badge size="sm" color="amber" class="ml-1">{{ __('CO') }}</flux:badge>
                                    @endif
                                </div>
                                <div class="text-[11px] text-zinc-500 sm:hidden">{{ $student['program_acronym'] }} &bull; {{ $student['level'] }}L</div>
                            </flux:table.cell>
                            <flux:table.cell class="hidden sm:table-cell">{{ $student['program_acronym'] }} &bull; {{ $student['level'] }}L</flux:table.cell>
                            <flux:table.cell>
                                @if ($student['serial_number'])
                                    <flux:badge size="sm" color="emerald" class="font-mono">{{ $student['serial_number'] }}</flux:badge>
                                @else
                                    <span class="text-xs text-zinc-400 italic">{{ __('Not yet assigned') }}</span>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="text-center py-10 text-zinc-500">
                                {{ __('No students are registered for this course in the selected session & semester.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
            </div>
        </flux:card>
    @endif
</div>
