<?php

use App\Models\AcademicSession;
use App\Models\Applicant;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Program;
use App\Models\Staff;
use App\Models\Student;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Program Summary')] class extends Component
{
    use WithPagination;

    public Program $program;

    public string $courseSearch = '';

    public int|string $courseLevel = '';

    public int|string $courseSemester = '';

    public string $studentSearch = '';

    public string $studentStatus = '';

    public function mount(Program $program): void
    {
        Gate::authorize('programs.view');

        $user = auth()->user();

        if ($user->institution_id && (int) $program->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized. This program belongs to another institution.');
        }

        $scopedDeptIds = array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        ));

        if (empty($scopedDeptIds)) {
            $staff = Staff::where('email', $user->email)->first();
            if ($staff) {
                $scopedDeptIds = Department::where('hod_id', $staff->id)->pluck('id')->all();
            }
        }

        if (! empty($scopedDeptIds) && ! in_array((int) $program->department_id, array_map('intval', $scopedDeptIds), true)) {
            abort(403, 'Unauthorized. You do not have access to this program.');
        }

        $this->program = $program->load(['institution', 'department.hod', 'department.gradingSystem']);
    }

    public function updatedCourseSearch(): void
    {
        $this->resetPage('coursesPage');
    }

    public function updatedCourseLevel(): void
    {
        $this->resetPage('coursesPage');
    }

    public function updatedCourseSemester(): void
    {
        $this->resetPage('coursesPage');
    }

    public function updatedStudentSearch(): void
    {
        $this->resetPage('studentsPage');
    }

    public function updatedStudentStatus(): void
    {
        $this->resetPage('studentsPage');
    }

    public function toggleResultLock(): void
    {
        Gate::authorize('programs.edit');

        $this->program->update(['results_locked' => ! $this->program->results_locked]);
        $statusText = $this->program->results_locked ? 'locked' : 'unlocked';

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => "Program results {$statusText} successfully.",
        ]);
    }

    public function toggleExamScoreLock(): void
    {
        Gate::authorize('programs.edit');

        $this->program->update(['exam_scores_locked' => ! $this->program->exam_scores_locked]);
        $statusText = $this->program->exam_scores_locked ? 'locked' : 'unlocked';

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => "Program exam scores {$statusText} successfully.",
        ]);
    }

    public function with(): array
    {
        $programCourseBaseQuery = Course::query()
            ->where(function ($q) {
                $q->where('program_id', $this->program->id)
                    ->orWhereHas('programs', fn ($pq) => $pq->where('programs.id', $this->program->id));
            });

        $courseStats = (clone $programCourseBaseQuery)
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count, SUM(credit_unit) as total_units")
            ->first();

        $availableLevels = (clone $programCourseBaseQuery)
            ->distinct()
            ->orderBy('level')
            ->pluck('level');

        $coursesQuery = (clone $programCourseBaseQuery)
            ->when(trim($this->courseSearch) !== '', function ($q) {
                $term = trim($this->courseSearch);
                $q->where(function ($sq) use ($term) {
                    $sq->where('course_code', 'like', "%{$term}%")
                        ->orWhere('title', 'like', "%{$term}%");
                });
            })
            ->when($this->courseLevel !== '', fn ($q) => $q->where('level', (int) $this->courseLevel))
            ->when($this->courseSemester !== '', fn ($q) => $q->where('semester', (int) $this->courseSemester))
            ->orderBy('level')
            ->orderBy('semester')
            ->orderBy('course_code');

        $studentBaseQuery = Student::query()
            ->where('program_id', $this->program->id);

        $statusCounts = (clone $studentBaseQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();

        $totalStudents = array_sum($statusCounts);
        $activeStudentsCount = (int) ($statusCounts['active'] ?? 0);

        $activeSession = AcademicSession::where('status', 'active')->first();
        $activeStudentsForBreakdown = (clone $studentBaseQuery)
            ->where('status', 'active')
            ->get(['id', 'admission_year', 'entry_level']);

        $levelBreakdown = [];
        foreach ($activeStudentsForBreakdown as $student) {
            $level = $activeSession
                ? ($student->levelInSession($activeSession) ?? (int) ($student->entry_level ?? 100))
                : (int) ($student->entry_level ?? 100);
            $levelBreakdown[$level] = ($levelBreakdown[$level] ?? 0) + 1;
        }
        ksort($levelBreakdown);

        $cohortCounts = (clone $studentBaseQuery)
            ->whereNotNull('admission_year')
            ->selectRaw('admission_year, COUNT(*) as aggregate')
            ->groupBy('admission_year')
            ->orderByDesc('admission_year')
            ->limit(6)
            ->pluck('aggregate', 'admission_year')
            ->all();

        $studentsQuery = (clone $studentBaseQuery)
            ->when(trim($this->studentSearch) !== '', function ($q) {
                $term = trim($this->studentSearch);
                $q->where(function ($sq) use ($term) {
                    $sq->where('first_name', 'like', "%{$term}%")
                        ->orWhere('last_name', 'like', "%{$term}%")
                        ->orWhere('matric_number', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%");
                });
            })
            ->when($this->studentStatus !== '', fn ($q) => $q->where('status', $this->studentStatus))
            ->orderBy('matric_number');

        $registrationCount = CourseRegistration::query()
            ->whereHas('student', fn ($q) => $q->where('program_id', $this->program->id))
            ->when($activeSession, fn ($q) => $q->where('academic_session_id', $activeSession->id))
            ->count();

        $applicantStats = Applicant::query()
            ->where('program_id', $this->program->id)
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN admission_status = 'admitted' THEN 1 ELSE 0 END) as admitted_count")
            ->first();

        return [
            'totalCourses' => (int) ($courseStats->total ?? 0),
            'activeCoursesCount' => (int) ($courseStats->active_count ?? 0),
            'totalCourseUnits' => (int) ($courseStats->total_units ?? 0),
            'availableLevels' => $availableLevels,
            'courses' => $coursesQuery->paginate(10, ['*'], 'coursesPage'),
            'statusCounts' => $statusCounts,
            'totalStudents' => $totalStudents,
            'activeStudentsCount' => $activeStudentsCount,
            'activeSession' => $activeSession,
            'levelBreakdown' => $levelBreakdown,
            'cohortCounts' => $cohortCounts,
            'students' => $studentsQuery->paginate(12, ['*'], 'studentsPage'),
            'registrationCount' => $registrationCount,
            'totalApplicants' => (int) ($applicantStats->total ?? 0),
            'admittedApplicants' => (int) ($applicantStats->admitted_count ?? 0),
        ];
    }
}; ?>

<div class="flex h-full w-full min-w-0 max-w-full flex-1 flex-col gap-6 overflow-x-hidden">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 p-4 sm:p-6 bg-white dark:bg-zinc-800 rounded-2xl border border-zinc-200 dark:border-zinc-700 shadow-xs min-w-0">
        <div class="space-y-2 min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                @if ($program->acronym)
                    <span class="font-mono text-xs font-bold uppercase tracking-wider text-zinc-700 dark:text-zinc-200 bg-zinc-100 dark:bg-zinc-900 px-2.5 py-1 rounded-md border border-zinc-200 dark:border-zinc-700">
                        {{ $program->acronym }}
                    </span>
                @endif
                <flux:badge :color="$program->status === 'active' ? 'green' : 'zinc'" size="sm">
                    {{ ucfirst($program->status) }}
                </flux:badge>
                <flux:badge color="indigo" size="sm">
                    {{ ucfirst($program->award_type) }} &bull; {{ $program->duration_years }} {{ Str::plural('Year', $program->duration_years) }}
                </flux:badge>
                <flux:badge :color="$program->results_locked ? 'red' : 'green'" size="sm" :icon="$program->results_locked ? 'lock-closed' : 'lock-open'">
                    {{ $program->results_locked ? __('Results Locked') : __('Results Available') }}
                </flux:badge>
                <flux:badge :color="$program->exam_scores_locked ? 'red' : 'green'" size="sm" :icon="$program->exam_scores_locked ? 'lock-closed' : 'lock-open'">
                    {{ $program->exam_scores_locked ? __('Exam Scores Locked') : __('Exam Scores Editable') }}
                </flux:badge>
            </div>

            <flux:heading size="xl" class="font-bold break-words">{{ $program->name }}</flux:heading>

            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-500 dark:text-zinc-400 break-words">
                @if ($program->department)
                    @can('departments.view')
                        <a href="{{ route('cms.departments.show', $program->department) }}" class="font-medium text-zinc-700 dark:text-zinc-300 hover:text-blue-600 dark:hover:text-blue-400 break-words" wire:navigate>
                            {{ $program->department->name }}
                        </a>
                    @else
                        <span class="font-medium text-zinc-700 dark:text-zinc-300 break-words">{{ $program->department->name }}</span>
                    @endcan
                @endif
                @if ($program->institution)
                    <span class="break-words">&bull; {{ $program->institution->name }}</span>
                @endif
                @if ($program->department?->hod)
                    <span class="break-words">&bull; {{ __('HOD:') }} {{ $program->department->hod->first_name }} {{ $program->department->hod->last_name }}</span>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full md:w-auto md:shrink-0">
            <flux:button icon="arrow-left" variant="ghost" :href="route('cms.programs.index')" wire:navigate>
                {{ __('Back to Programs') }}
            </flux:button>
            @can('programs.edit')
                <flux:button :icon="$program->results_locked ? 'lock-open' : 'lock-closed'" variant="ghost" wire:click="toggleResultLock">
                    {{ $program->results_locked ? __('Unlock Results') : __('Lock Results') }}
                </flux:button>
                <flux:button :icon="$program->exam_scores_locked ? 'lock-open' : 'lock-closed'" variant="ghost" wire:click="toggleExamScoreLock">
                    {{ $program->exam_scores_locked ? __('Unlock Exam Scores') : __('Lock Exam Scores') }}
                </flux:button>
                <flux:button icon="pencil" variant="primary" :href="route('cms.programs.edit', $program)" wire:navigate>
                    {{ __('Edit Program') }}
                </flux:button>
            @endcan
        </div>
    </div>

    {{-- Summary Metrics --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <flux:card class="space-y-1 min-w-0">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>{{ __('Students') }}</span>
                <flux:icon.user-group class="size-4 text-emerald-500" />
            </div>
            <div class="text-3xl font-bold text-zinc-900 dark:text-white">{{ number_format($totalStudents) }}</div>
            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ number_format($activeStudentsCount) }} {{ __('currently active') }}
            </div>
        </flux:card>

        <flux:card class="space-y-1 min-w-0">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>{{ __('Curriculum Courses') }}</span>
                <flux:icon.book-open class="size-4 text-sky-500" />
            </div>
            <div class="text-3xl font-bold text-zinc-900 dark:text-white">{{ number_format($totalCourses) }}</div>
            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ $activeCoursesCount }} {{ __('active') }} &bull; {{ $totalCourseUnits }} {{ __('total units') }}
            </div>
        </flux:card>

        <flux:card class="space-y-1 min-w-0">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>{{ __('Course Registrations') }}</span>
                <flux:icon.clipboard-document-check class="size-4 text-indigo-500" />
            </div>
            <div class="text-3xl font-bold text-zinc-900 dark:text-white">{{ number_format($registrationCount) }}</div>
            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ $activeSession ? $activeSession->name : __('All Sessions') }}
            </div>
        </flux:card>

        <flux:card class="space-y-1 min-w-0">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>{{ __('Applicants') }}</span>
                <flux:icon.document-text class="size-4 text-amber-500" />
            </div>
            <div class="text-3xl font-bold text-zinc-900 dark:text-white">{{ number_format($totalApplicants) }}</div>
            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ number_format($admittedApplicants) }} {{ __('admitted') }}
            </div>
        </flux:card>
    </div>

    {{-- Program Details & Student Distribution --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <flux:card class="space-y-5 min-w-0 overflow-hidden">
            <div class="border-b border-zinc-100 dark:border-zinc-700/60 pb-3">
                <flux:heading size="lg">{{ __('Program Details & Status Breakdown') }}</flux:heading>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div class="min-w-0">
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Award Type') }}</dt>
                    <dd class="font-medium text-zinc-900 dark:text-white mt-0.5 break-words">{{ ucfirst($program->award_type) }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Duration') }}</dt>
                    <dd class="font-medium text-zinc-900 dark:text-white mt-0.5">{{ $program->duration_years }} {{ Str::plural('Year', $program->duration_years) }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Grading System') }}</dt>
                    <dd class="font-medium text-zinc-900 dark:text-white mt-0.5 break-words">{{ $program->department?->gradingSystem?->name ?? __('Default System') }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Max Session Units') }}</dt>
                    <dd class="font-medium text-zinc-900 dark:text-white mt-0.5">{{ $program->department?->max_session_units ?? 24 }}</dd>
                </div>
            </dl>

            <div class="space-y-2 pt-2 border-t border-zinc-100 dark:border-zinc-700/60">
                <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                    {{ __('Students by Status') }}
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                    @foreach (['active' => 'green', 'graduated' => 'indigo', 'suspended' => 'amber', 'withdrawn' => 'red', 'deceased' => 'zinc'] as $statusKey => $color)
                        @php $count = (int) ($statusCounts[$statusKey] ?? 0); @endphp
                        @if ($count > 0 || $statusKey === 'active')
                            <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-3 py-2 flex items-center justify-between gap-2 min-w-0">
                                <flux:badge :color="$color" size="sm">{{ ucfirst($statusKey) }}</flux:badge>
                                <span class="font-bold text-sm text-zinc-900 dark:text-white">{{ number_format($count) }}</span>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </flux:card>

        <flux:card class="space-y-5 min-w-0 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 dark:border-zinc-700/60 pb-3">
                <flux:heading size="lg">{{ __('Level & Cohort Summary') }}</flux:heading>
                @if ($activeSession)
                    <flux:badge color="sky" size="sm">{{ $activeSession->name }}</flux:badge>
                @endif
            </div>

            <div class="space-y-2.5">
                <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                    {{ __('Active Students by Level') }}
                </div>
                @if (! empty($levelBreakdown))
                    <div class="space-y-2">
                        @foreach ($levelBreakdown as $lvl => $lvlCount)
                            @php $pct = $activeStudentsCount > 0 ? round(($lvlCount / $activeStudentsCount) * 100) : 0; @endphp
                            <div class="space-y-1">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $lvl }} {{ __('Level') }}</span>
                                    <span class="text-zinc-500 dark:text-zinc-400">{{ number_format($lvlCount) }} ({{ $pct }}%)</span>
                                </div>
                                <div class="h-2 w-full rounded-full bg-zinc-100 dark:bg-zinc-800 overflow-hidden">
                                    <div class="h-full rounded-full bg-indigo-500" style="width: {{ $pct }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('No active students enrolled in this program yet.') }}</p>
                @endif
            </div>

            @if (! empty($cohortCounts))
                <div class="space-y-2 pt-2 border-t border-zinc-100 dark:border-zinc-700/60">
                    <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                        {{ __('Recent Admission Cohorts') }}
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($cohortCounts as $year => $yearCount)
                            <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 px-3 py-1.5 text-xs flex items-center gap-2">
                                <span class="font-mono font-semibold text-zinc-700 dark:text-zinc-300">{{ $year }}</span>
                                <span class="font-bold text-zinc-900 dark:text-white">{{ number_format($yearCount) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </flux:card>
    </div>

    {{-- Program Curriculum Courses --}}
    <flux:card class="space-y-4 min-w-0 overflow-hidden">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-zinc-100 dark:border-zinc-700/60 pb-3">
            <div class="flex flex-wrap items-center gap-2.5 min-w-0">
                <flux:icon.book-open class="size-5 text-zinc-400 shrink-0" />
                <flux:heading size="lg">{{ __('Program Courses') }}</flux:heading>
                <flux:badge color="zinc" size="sm">{{ $totalCourses }}</flux:badge>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
                <flux:input wire:model.live.debounce.300ms="courseSearch" icon="magnifying-glass" :placeholder="__('Search courses...')" class="w-full sm:w-52" clearable />
                <flux:select wire:model.live="courseLevel" class="w-full sm:w-32">
                    <option value="">{{ __('All Levels') }}</option>
                    @foreach ($availableLevels as $lvl)
                        <option value="{{ $lvl }}">{{ $lvl }}L</option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="courseSemester" class="w-full sm:w-36">
                    <option value="">{{ __('All Semesters') }}</option>
                    <option value="1">{{ __('1st Semester') }}</option>
                    <option value="2">{{ __('2nd Semester') }}</option>
                </flux:select>
            </div>
        </div>

        <div class="relative w-full overflow-x-auto">
            <flux:table :paginate="$courses">
                <flux:table.columns>
                    <flux:table.column>{{ __('Code') }}</flux:table.column>
                    <flux:table.column>{{ __('Title') }}</flux:table.column>
                    <flux:table.column>{{ __('Level / Sem') }}</flux:table.column>
                    <flux:table.column>{{ __('Units') }}</flux:table.column>
                    <flux:table.column>{{ __('Type') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($courses as $course)
                        <flux:table.row :key="$course->id">
                            <flux:table.cell class="font-mono font-semibold">
                                @if (auth()->user()->can('courses.view') || auth()->user()->can('courses.view_dept'))
                                    <a href="{{ route('cms.courses.show', $course) }}" class="text-zinc-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400" wire:navigate>
                                        {{ $course->course_code }}
                                    </a>
                                @else
                                    {{ $course->course_code }}
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="text-zinc-800 dark:text-zinc-200">{{ $course->title }}</flux:table.cell>
                            <flux:table.cell class="text-zinc-600 dark:text-zinc-400">
                                {{ $course->level }}L &bull; {{ $course->semester == 1 ? __('1st') : __('2nd') }}
                            </flux:table.cell>
                            <flux:table.cell class="font-medium text-zinc-900 dark:text-white">{{ $course->credit_unit }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge :color="$course->course_type === 'core' ? 'orange' : 'blue'" size="sm">
                                    {{ ucfirst($course->course_type) }}
                                </flux:badge>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge :color="$course->status === 'active' ? 'green' : 'zinc'" size="sm">
                                    {{ ucfirst($course->status) }}
                                </flux:badge>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="py-8 text-center text-zinc-500 dark:text-zinc-400">
                                {{ __('No courses found for this program.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    {{-- Enrolled Students --}}
    <flux:card class="space-y-4 min-w-0 overflow-hidden">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-zinc-100 dark:border-zinc-700/60 pb-3">
            <div class="flex flex-wrap items-center gap-2.5 min-w-0">
                <flux:icon.user-group class="size-5 text-zinc-400 shrink-0" />
                <flux:heading size="lg">{{ __('Enrolled Students') }}</flux:heading>
                <flux:badge color="zinc" size="sm">{{ number_format($totalStudents) }}</flux:badge>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
                <flux:input wire:model.live.debounce.300ms="studentSearch" icon="magnifying-glass" :placeholder="__('Search name or matric no...')" class="w-full sm:w-60" clearable />
                <flux:select wire:model.live="studentStatus" class="w-full sm:w-36">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="active">{{ __('Active') }}</option>
                    <option value="graduated">{{ __('Graduated') }}</option>
                    <option value="suspended">{{ __('Suspended') }}</option>
                    <option value="withdrawn">{{ __('Withdrawn') }}</option>
                    <option value="deceased">{{ __('Deceased') }}</option>
                </flux:select>
            </div>
        </div>

        <div class="relative w-full overflow-x-auto">
            <flux:table :paginate="$students">
                <flux:table.columns>
                    <flux:table.column>{{ __('Matric No.') }}</flux:table.column>
                    <flux:table.column>{{ __('Student Name') }}</flux:table.column>
                    <flux:table.column>{{ __('Gender') }}</flux:table.column>
                    <flux:table.column>{{ __('Admission Year') }}</flux:table.column>
                    <flux:table.column>{{ __('Entry Level') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($students as $student)
                        <flux:table.row :key="$student->id">
                            <flux:table.cell>
                                <span class="font-mono text-xs font-semibold text-zinc-700 dark:text-zinc-300 bg-zinc-100 dark:bg-zinc-900 px-2 py-0.5 rounded">
                                    {{ $student->matric_number }}
                                </span>
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('students.view_dept')
                                    <a href="{{ route('cms.students.show', $student) }}" class="font-medium text-zinc-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400" wire:navigate>
                                        {{ $student->full_name }}
                                    </a>
                                @else
                                    <span class="font-medium text-zinc-900 dark:text-white">{{ $student->full_name }}</span>
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell class="text-zinc-600 dark:text-zinc-400 capitalize">{{ $student->gender }}</flux:table.cell>
                            <flux:table.cell class="text-zinc-600 dark:text-zinc-400">
                                {{ $student->admission_year }}
                                @if ($student->batch)
                                    <span class="text-xs text-zinc-400">({{ __('Batch') }} {{ $student->batch }})</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="text-zinc-600 dark:text-zinc-400">{{ $student->entry_level }}L</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge :color="$student->status === 'active' ? 'green' : ($student->status === 'graduated' ? 'indigo' : ($student->status === 'suspended' ? 'amber' : 'red'))" size="sm">
                                    {{ ucfirst($student->status) }}
                                </flux:badge>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="py-8 text-center text-zinc-500 dark:text-zinc-400">
                                {{ __('No students match the current criteria.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>
</div>
