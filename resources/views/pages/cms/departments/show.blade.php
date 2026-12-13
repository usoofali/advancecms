<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Program;
use App\Models\Staff;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Department Summary')] class extends Component
{
    use WithPagination;

    public Department $department;

    public string $courseSearch = '';

    public int|string $courseLevel = '';

    public function mount(Department $department): void
    {
        Gate::authorize('departments.view');

        $user = auth()->user();

        if ($user->institution_id && (int) $department->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized. This department belongs to another institution.');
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

        if (! empty($scopedDeptIds) && ! in_array((int) $department->id, array_map('intval', $scopedDeptIds), true)) {
            abort(403, 'Unauthorized. You do not have access to this department.');
        }

        $this->department = $department->load(['institution', 'hod', 'gradingSystem']);
    }

    public function updatedCourseSearch(): void
    {
        $this->resetPage('coursesPage');
    }

    public function updatedCourseLevel(): void
    {
        $this->resetPage('coursesPage');
    }

    public function with(): array
    {
        $programs = Program::query()
            ->where('department_id', $this->department->id)
            ->withCount('students')
            ->orderBy('name')
            ->get();

        $programIds = $programs->pluck('id')->all();

        $programCourseMap = [];
        if (! empty($programIds)) {
            $directPairs = Course::query()
                ->whereIn('program_id', $programIds)
                ->get(['id', 'program_id']);

            foreach ($directPairs as $pair) {
                $programCourseMap[$pair->program_id][$pair->id] = true;
            }

            $pivotPairs = DB::table('program_courses')
                ->whereIn('program_id', $programIds)
                ->get(['program_id', 'course_id']);

            foreach ($pivotPairs as $pair) {
                $programCourseMap[$pair->program_id][$pair->course_id] = true;
            }
        }

        $programCourseCounts = [];
        foreach ($programIds as $pid) {
            $programCourseCounts[$pid] = count($programCourseMap[$pid] ?? []);
        }

        $activeProgramsCount = $programs->where('status', 'active')->count();

        $courseStats = Course::query()
            ->where('department_id', $this->department->id)
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count, SUM(credit_unit) as total_units")
            ->first();

        $coursesQuery = Course::query()
            ->with('program')
            ->where('department_id', $this->department->id)
            ->when(trim($this->courseSearch) !== '', function ($q) {
                $term = trim($this->courseSearch);
                $q->where(function ($sq) use ($term) {
                    $sq->where('course_code', 'like', "%{$term}%")
                        ->orWhere('title', 'like', "%{$term}%");
                });
            })
            ->when($this->courseLevel !== '', fn ($q) => $q->where('level', (int) $this->courseLevel))
            ->orderBy('level')
            ->orderBy('semester')
            ->orderBy('course_code');

        $availableLevels = Course::query()
            ->where('department_id', $this->department->id)
            ->distinct()
            ->orderBy('level')
            ->pluck('level');

        $studentBaseQuery = Student::query()
            ->whereHas('program', fn ($q) => $q->where('department_id', $this->department->id));

        $statusCounts = (clone $studentBaseQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();

        $totalStudents = array_sum($statusCounts);
        $activeStudentsCount = (int) ($statusCounts['active'] ?? 0);

        $activeSession = AcademicSession::where('status', 'active')->first();
        $activeStudentsForLevels = (clone $studentBaseQuery)
            ->where('status', 'active')
            ->get(['id', 'admission_year', 'entry_level']);

        $levelBreakdown = [];
        foreach ($activeStudentsForLevels as $student) {
            $level = $activeSession
                ? ($student->levelInSession($activeSession) ?? (int) ($student->entry_level ?? 100))
                : (int) ($student->entry_level ?? 100);
            $levelBreakdown[$level] = ($levelBreakdown[$level] ?? 0) + 1;
        }
        ksort($levelBreakdown);

        $scopedRoles = DB::table('model_user_roles')
            ->join('users', 'model_user_roles.user_id', '=', 'users.id')
            ->join('roles', 'model_user_roles.role_id', '=', 'roles.role_id')
            ->where('model_type', $this->department->getMorphClass())
            ->where('model_id', $this->department->id)
            ->select('users.id as user_id', 'users.name as user_name', 'users.email as user_email', 'roles.role_name')
            ->orderBy('roles.role_name')
            ->orderBy('users.name')
            ->get();

        return [
            'programs' => $programs,
            'programCourseCounts' => $programCourseCounts,
            'activeProgramsCount' => $activeProgramsCount,
            'totalCourses' => (int) ($courseStats->total ?? 0),
            'activeCoursesCount' => (int) ($courseStats->active_count ?? 0),
            'totalCourseUnits' => (int) ($courseStats->total_units ?? 0),
            'courses' => $coursesQuery->paginate(12, ['*'], 'coursesPage'),
            'availableLevels' => $availableLevels,
            'statusCounts' => $statusCounts,
            'totalStudents' => $totalStudents,
            'activeStudentsCount' => $activeStudentsCount,
            'levelBreakdown' => $levelBreakdown,
            'activeSession' => $activeSession,
            'scopedRoles' => $scopedRoles,
        ];
    }
}; ?>

<div class="flex h-full w-full min-w-0 max-w-full flex-1 flex-col gap-6 overflow-x-hidden">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 p-4 sm:p-6 bg-white dark:bg-zinc-800 rounded-2xl border border-zinc-200 dark:border-zinc-700 shadow-xs min-w-0">
        <div class="space-y-2 min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <flux:badge :color="$department->status === 'active' ? 'green' : 'zinc'" size="sm">
                    {{ ucfirst($department->status) }}
                </flux:badge>
                @if ($department->faculty)
                    <flux:badge color="indigo" size="sm" class="max-w-full !whitespace-normal text-left break-words">{{ $department->faculty }}</flux:badge>
                @endif
                @if ($department->institution)
                    <flux:badge color="sky" size="sm" class="max-w-full !whitespace-normal text-left break-words">{{ $department->institution->name }}</flux:badge>
                @endif
            </div>

            <flux:heading size="xl" class="font-bold break-words">{{ $department->name }}</flux:heading>

            @if ($department->description)
                <p class="text-sm text-zinc-600 dark:text-zinc-400 max-w-3xl break-words">{{ $department->description }}</p>
            @endif

            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400 pt-1">
                <span>
                    {{ __('Grading System:') }}
                    <strong class="text-zinc-700 dark:text-zinc-300">{{ $department->gradingSystem?->name ?? __('Default System') }}</strong>
                </span>
                <span class="hidden sm:inline">&bull;</span>
                <span>
                    {{ __('Max Session Units:') }}
                    <strong class="text-zinc-700 dark:text-zinc-300">{{ $department->max_session_units ?? 24 }}</strong>
                </span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full md:w-auto md:shrink-0">
            <flux:button icon="arrow-left" variant="ghost" :href="route('cms.departments.index')" wire:navigate>
                {{ __('Back to Departments') }}
            </flux:button>
            @can('departments.edit')
                <flux:button icon="pencil" variant="primary" :href="route('cms.departments.edit', $department)" wire:navigate>
                    {{ __('Edit Department') }}
                </flux:button>
            @endcan
        </div>
    </div>

    {{-- Summary Metrics --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <flux:card class="space-y-1 min-w-0">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>{{ __('Programs') }}</span>
                <flux:icon.academic-cap class="size-4 text-indigo-500" />
            </div>
            <div class="text-3xl font-bold text-zinc-900 dark:text-white">{{ $programs->count() }}</div>
            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ $activeProgramsCount }} {{ __('active') }}
            </div>
        </flux:card>

        <flux:card class="space-y-1 min-w-0">
            <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                <span>{{ __('Courses') }}</span>
                <flux:icon.book-open class="size-4 text-sky-500" />
            </div>
            <div class="text-3xl font-bold text-zinc-900 dark:text-white">{{ $totalCourses }}</div>
            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ $activeCoursesCount }} {{ __('active') }} &bull; {{ $totalCourseUnits }} {{ __('total units') }}
            </div>
        </flux:card>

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
                <span>{{ __('Dept. Staff Roles') }}</span>
                <flux:icon.shield-check class="size-4 text-amber-500" />
            </div>
            <div class="text-3xl font-bold text-zinc-900 dark:text-white">{{ $scopedRoles->count() }}</div>
            <div class="text-xs text-zinc-500 dark:text-zinc-400 truncate">
                @if ($department->hod)
                    {{ __('HOD:') }} {{ $department->hod->first_name }} {{ $department->hod->last_name }}
                @else
                    {{ __('No HOD assigned') }}
                @endif
            </div>
        </flux:card>
    </div>

    {{-- Leadership & Student Breakdown --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Department Leadership & Configuration --}}
        <flux:card class="space-y-5 min-w-0 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 dark:border-zinc-700/60 pb-3">
                <flux:heading size="lg">{{ __('Leadership & Scoped Roles') }}</flux:heading>
                @can('departments.edit')
                    <flux:button size="xs" variant="ghost" :href="route('cms.departments.edit', $department)" wire:navigate>
                        {{ __('Manage') }}
                    </flux:button>
                @endcan
            </div>

            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-900/50 p-4">
                <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400 mb-2">
                    {{ __('Head of Department (HOD)') }}
                </div>
                @if ($department->hod)
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 sm:gap-3">
                        <div class="min-w-0 flex-1">
                            @can('staff.view')
                                <a href="{{ route('cms.staff.show', $department->hod) }}" class="font-semibold text-zinc-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 break-words" wire:navigate>
                                    {{ $department->hod->first_name }} {{ $department->hod->last_name }}
                                </a>
                            @else
                                <div class="font-semibold text-zinc-900 dark:text-white break-words">
                                    {{ $department->hod->first_name }} {{ $department->hod->last_name }}
                                </div>
                            @endcan
                            <div class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5 break-all">
                                {{ $department->hod->staff_number }}
                                @if ($department->hod->email)
                                    &bull; {{ $department->hod->email }}
                                @endif
                            </div>
                        </div>
                        <flux:badge color="indigo" size="sm" class="self-start sm:self-center shrink-0">{{ __('HOD') }}</flux:badge>
                    </div>
                @else
                    <p class="text-sm text-zinc-500 italic">{{ __('No Head of Department has been assigned.') }}</p>
                @endif
            </div>

            <div class="space-y-2">
                <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                    {{ __('Assigned Departmental Officers') }}
                </div>
                @if ($scopedRoles->isNotEmpty())
                    <div class="divide-y divide-zinc-100 dark:divide-zinc-800 rounded-xl border border-zinc-200 dark:border-zinc-700 overflow-hidden">
                        @foreach ($scopedRoles as $officer)
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-3.5 py-2.5 text-sm">
                                <div class="min-w-0 flex-1">
                                    <div class="font-medium text-zinc-900 dark:text-white truncate">{{ $officer->user_name }}</div>
                                    <div class="text-xs text-zinc-500 truncate">{{ $officer->user_email }}</div>
                                </div>
                                <flux:badge color="zinc" size="sm" class="self-start sm:self-center max-w-full !whitespace-normal text-left">{{ $officer->role_name }}</flux:badge>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('No additional departmental roles assigned.') }}</p>
                @endif
            </div>
        </flux:card>

        {{-- Student Distribution --}}
        <flux:card class="space-y-5 min-w-0 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 dark:border-zinc-700/60 pb-3">
                <flux:heading size="lg">{{ __('Student Enrollment Breakdown') }}</flux:heading>
                @if ($activeSession)
                    <flux:badge color="sky" size="sm">{{ $activeSession->name }}</flux:badge>
                @endif
            </div>

            <div class="space-y-2">
                <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                    {{ __('By Status') }}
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
                                    <div class="h-full rounded-full bg-emerald-500" style="width: {{ $pct }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('No active students enrolled in this department yet.') }}</p>
                @endif
            </div>
        </flux:card>
    </div>

    {{-- Programs Offered --}}
    <flux:card class="space-y-4 min-w-0 overflow-hidden">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-zinc-100 dark:border-zinc-700/60 pb-3">
            <div class="flex flex-wrap items-center gap-2.5 min-w-0">
                <flux:icon.academic-cap class="size-5 text-zinc-400 shrink-0" />
                <flux:heading size="lg">{{ __('Programs in this Department') }}</flux:heading>
                <flux:badge color="zinc" size="sm">{{ $programs->count() }}</flux:badge>
            </div>
            @can('programs.create')
                <flux:button size="xs" variant="ghost" icon="plus" :href="route('cms.programs.create')" wire:navigate class="self-start sm:self-auto">
                    {{ __('Add Program') }}
                </flux:button>
            @endcan
        </div>

        <div class="relative w-full overflow-x-auto">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Program') }}</flux:table.column>
                    <flux:table.column>{{ __('Acronym') }}</flux:table.column>
                    <flux:table.column>{{ __('Award & Duration') }}</flux:table.column>
                    <flux:table.column>{{ __('Students') }}</flux:table.column>
                    <flux:table.column>{{ __('Courses') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column>{{ __('Results') }}</flux:table.column>
                    <flux:table.column class="text-right">{{ __('Actions') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($programs as $program)
                        <flux:table.row :key="$program->id">
                            <flux:table.cell class="font-medium">
                                @can('programs.view')
                                    <a href="{{ route('cms.programs.show', $program) }}" class="text-zinc-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 transition-colors" wire:navigate>
                                        {{ $program->name }}
                                    </a>
                                @else
                                    <span class="text-zinc-900 dark:text-white">{{ $program->name }}</span>
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell class="font-mono text-zinc-600 dark:text-zinc-400">
                                {{ $program->acronym ?? '—' }}
                            </flux:table.cell>
                            <flux:table.cell class="text-zinc-600 dark:text-zinc-400">
                                {{ ucfirst($program->award_type) }} &bull; {{ $program->duration_years }} {{ Str::plural('Year', $program->duration_years) }}
                            </flux:table.cell>
                            <flux:table.cell class="font-medium text-zinc-900 dark:text-white">
                                {{ number_format($program->students_count) }}
                            </flux:table.cell>
                            <flux:table.cell class="text-zinc-600 dark:text-zinc-400">
                                {{ number_format($programCourseCounts[$program->id] ?? 0) }}
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge :color="$program->status === 'active' ? 'green' : 'zinc'" size="sm">
                                    {{ ucfirst($program->status) }}
                                </flux:badge>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge :color="$program->results_locked ? 'red' : 'green'" size="sm">
                                    {{ $program->results_locked ? __('Locked') : __('Available') }}
                                </flux:badge>
                            </flux:table.cell>
                            <flux:table.cell class="text-right">
                                <div class="flex items-center justify-end gap-1">
                                    @can('programs.view')
                                        <flux:button size="xs" variant="ghost" icon="eye" :href="route('cms.programs.show', $program)" wire:navigate>
                                            {{ __('Summary') }}
                                        </flux:button>
                                    @endcan
                                    @can('programs.edit')
                                        <flux:button size="xs" variant="ghost" icon="pencil" :href="route('cms.programs.edit', $program)" wire:navigate />
                                    @endcan
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="8" class="py-8 text-center text-zinc-500 dark:text-zinc-400">
                                {{ __('No programs belong to this department yet.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>

    {{-- Department Courses --}}
    <flux:card class="space-y-4 min-w-0 overflow-hidden">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-zinc-100 dark:border-zinc-700/60 pb-3">
            <div class="flex flex-wrap items-center gap-2.5 min-w-0">
                <flux:icon.book-open class="size-5 text-zinc-400 shrink-0" />
                <flux:heading size="lg">{{ __('Department Courses') }}</flux:heading>
                <flux:badge color="zinc" size="sm">{{ $totalCourses }}</flux:badge>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
                <flux:input wire:model.live.debounce.300ms="courseSearch" icon="magnifying-glass" :placeholder="__('Search code or title...')" class="w-full sm:w-56" clearable />
                <flux:select wire:model.live="courseLevel" class="w-full sm:w-36">
                    <option value="">{{ __('All Levels') }}</option>
                    @foreach ($availableLevels as $lvl)
                        <option value="{{ $lvl }}">{{ $lvl }} {{ __('Level') }}</option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div class="relative w-full overflow-x-auto">
            <flux:table :paginate="$courses">
                <flux:table.columns>
                    <flux:table.column>{{ __('Code') }}</flux:table.column>
                    <flux:table.column>{{ __('Course Title') }}</flux:table.column>
                    <flux:table.column>{{ __('Program') }}</flux:table.column>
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
                            <flux:table.cell class="text-zinc-800 dark:text-zinc-200">
                                {{ $course->title }}
                            </flux:table.cell>
                            <flux:table.cell class="text-zinc-600 dark:text-zinc-400">
                                {{ $course->program?->acronym ?? __('Department') }}
                            </flux:table.cell>
                            <flux:table.cell class="text-zinc-600 dark:text-zinc-400">
                                {{ $course->level }}L &bull; {{ $course->semester == 1 ? __('1st') : __('2nd') }}
                            </flux:table.cell>
                            <flux:table.cell class="font-medium text-zinc-900 dark:text-white">
                                {{ $course->credit_unit }}
                            </flux:table.cell>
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
                            <flux:table.cell colspan="7" class="py-8 text-center text-zinc-500 dark:text-zinc-400">
                                {{ __('No courses match the current criteria.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>
</div>
