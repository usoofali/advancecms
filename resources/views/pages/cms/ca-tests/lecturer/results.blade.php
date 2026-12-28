<?php

use App\Models\AcademicSession;
use App\Models\CaResult;
use App\Models\CaTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Result;
use App\Models\Semester;
use App\Services\GradingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('CA Test Results')] class extends Component {
    use WithPagination;

    #[Url]
    public string $institution_id = '';

    #[Url]
    public $course_id = null;

    #[Url]
    public $test_id = null;

    #[Url]
    public string $search = '';

    #[Url]
    public $session_id = '';

    #[Url]
    public $semester_id = '';

    #[Url]
    public $program_id = '';

    #[Url]
    public $level = '';

    public bool $showSyncModal = false;
    public string $syncOption = 'sum';

    public function updatedInstitutionId(): void
    {
        $this->program_id = '';
        $this->level = '';
        $this->course_id = null;
        $this->test_id = null;
        $this->resetPage();
    }

    public function updatedSessionId(): void
    {
        $this->semester_id = '';
        $this->course_id = null;
        $this->test_id = null;
        $this->resetPage();
    }

    public function updatedSemesterId(): void
    {
        $this->course_id = null;
        $this->test_id = null;
        $this->resetPage();
    }

    public function updatedProgramId(): void
    {
        $this->level = '';
        $this->course_id = null;
        $this->test_id = null;
        $this->resetPage();
    }

    public function updatedLevel(): void
    {
        $this->course_id = null;
        $this->test_id = null;
        $this->resetPage();
    }

    public function updatedCourseId(): void
    {
        $this->test_id = null;
        $this->resetPage();
    }

    public function updatedTestId(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset([
            'institution_id',
            'session_id',
            'semester_id',
            'program_id',
            'level',
            'course_id',
            'test_id',
            'search',
        ]);
        $this->resetPage();
    }

    /**
     * Resolve role-based access context for the current user.
     *
     * @return array{isSuperAdmin: bool, isInstAdmin: bool, canSwitchInstitution: bool, scopedDeptIds: array<int, int>}
     */
    private function accessContext(): array
    {
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isInstAdmin = $user->hasRole('Institutional Admin');
        $scopedDeptIds = $isSuperAdmin ? [] : array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        ));

        return [
            'isSuperAdmin' => $isSuperAdmin,
            'isInstAdmin' => $isInstAdmin,
            'canSwitchInstitution' => $isSuperAdmin || ! $user->institution_id,
            'scopedDeptIds' => $scopedDeptIds,
        ];
    }

    /**
     * Verify whether the current user can access the given course.
     */
    private function authorizeCourseAccess(Course $course): void
    {
        $user = auth()->user();
        $ctx = $this->accessContext();

        if ($ctx['isSuperAdmin']) {
            return;
        }

        if ($user->institution_id && (int) $course->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized action.');
        }

        if (! $ctx['isInstAdmin']) {
            $isAllocated = DB::table('course_allocations')
                ->where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->exists();
            $inDept = ! empty($ctx['scopedDeptIds']) && in_array($course->department_id, $ctx['scopedDeptIds']);

            if (! $isAllocated && ! $inDept) {
                abort(403, 'Unauthorized action.');
            }
        }
    }

    public function mount(): void
    {
        Gate::authorize('ca_tests.view');
    }

    public function syncResults(): void
    {
        Gate::authorize('ca_tests.edit'); // Requires edit permission to push results

        $targetCourseId = $this->course_id ?: ($this->test_id ? CaTest::find($this->test_id)?->course_id : null);
        if (! $targetCourseId) {
            return;
        }
        $course = Course::find($targetCourseId);
        if (! $course) {
            return;
        }

        $this->authorizeCourseAccess($course);

        // Get all unique students who have a graded CaResult for ANY test in this course
        $studentsToSync = CaResult::whereHas('student', fn ($sq) => $sq->active())
            ->whereHas('caTest', function ($query) use ($course) {
            $query->where('course_id', $course->id)
                ->where('test_type', 'graded')
                ->when($this->session_id, fn ($sq) => $sq->where('academic_session_id', (int) $this->session_id));
        })
            ->select('student_id')
            ->distinct()
            ->get()
            ->pluck('student_id');

        if ($studentsToSync->isEmpty()) {
            $this->dispatch('notify', ['type' => 'info', 'message' => 'No graded results found to sync for this course.']);
            $this->showSyncModal = false;
            return;
        }

        DB::transaction(function () use ($studentsToSync, $course) {
            foreach ($studentsToSync as $studentId) {
                // Get all graded tests for this course that the student has taken
                $allStudentResults = CaResult::where('student_id', $studentId)
                    ->whereHas('caTest', function ($query) use ($course) {
                        $query->where('course_id', $course->id)
                            ->where('test_type', 'graded')
                            ->when($this->session_id, fn ($sq) => $sq->where('academic_session_id', (int) $this->session_id));
                    })->get();

                if ($allStudentResults->isEmpty())
                    continue;

                $firstTest = $allStudentResults->first()->caTest;
                $finalCaScore = 0.0;

                if ($this->syncOption === 'sum') {
                    // Sum up normalized scores
                    $finalCaScore = $allStudentResults->sum('normalized_score');
                } elseif ($this->syncOption === 'average') {
                    // Average the normalized scores
                    $finalCaScore = $allStudentResults->avg('normalized_score');
                } elseif ($this->syncOption === 'highest') {
                    // Highest normalized score
                    $finalCaScore = $allStudentResults->max('normalized_score');
                }

                // Cap at 30
                $finalCaScore = min(30.0, $finalCaScore);

                // Find or create master Result
                $masterResult = Result::firstOrNew([
                    'student_id' => $studentId,
                    'course_id' => $course->id,
                    'academic_session_id' => $firstTest->academic_session_id,
                    'semester_id' => $firstTest->semester_id,
                ]);

                $masterResult->institution_id = $firstTest->institution_id;
                $masterResult->ca_score = round($finalCaScore, 2);
                $masterResult->total_score = $masterResult->ca_score + ($masterResult->exam_score ?? 0);

                $gradingService = new GradingService();
                $gradingService->grade($masterResult);
                $masterResult->save();

                // Mark all these CA results as synced
                CaResult::whereIn('id', $allStudentResults->pluck('id'))
                    ->update(['synced_at' => now()]);
            }
        });

        $this->showSyncModal = false;
        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Successfully synced CA scores for ' . $studentsToSync->count() . ' students.',
        ]);
    }

    public function with(): array
    {
        $user = auth()->user();
        $ctx = $this->accessContext();
        $isSuperAdmin = $ctx['isSuperAdmin'];
        $isInstAdmin = $ctx['isInstAdmin'];
        $canSwitchInstitution = $ctx['canSwitchInstitution'];
        $scopedDeptIds = $ctx['scopedDeptIds'];

        $effectiveInstId = $canSwitchInstitution
            ? ($this->institution_id !== '' ? (int) $this->institution_id : null)
            : $user->institution_id;

        $institutions = $canSwitchInstitution ? Institution::orderBy('name')->get() : collect();
        $sessions = AcademicSession::orderByDesc('id')->get();
        $semesters = $this->session_id ? Semester::where('academic_session_id', $this->session_id)->get() : collect();
        $programs = Program::query()
            ->when($effectiveInstId, fn ($q) => $q->where('institution_id', $effectiveInstId))
            ->when(! empty($scopedDeptIds), fn ($q) => $q->whereIn('department_id', $scopedDeptIds))
            ->orderBy('name')
            ->get();
        $levels = [100, 200, 300];

        $courses = Course::query()
            ->with('institution')
            ->when($effectiveInstId, fn ($q) => $q->where('institution_id', $effectiveInstId))
            ->when(! $isSuperAdmin && ! $isInstAdmin, function ($q) use ($user, $scopedDeptIds) {
                $q->where(function ($subQ) use ($user, $scopedDeptIds) {
                    $subQ->whereIn('id', function ($allocQ) use ($user) {
                        $allocQ->select('course_id')
                            ->from('course_allocations')
                            ->where('user_id', $user->id);
                    });

                    if (! empty($scopedDeptIds)) {
                        $subQ->orWhereIn('department_id', $scopedDeptIds);
                    }
                });
            })
            ->when($this->program_id, fn ($q) => $q->where('program_id', $this->program_id))
            ->when($this->level, fn ($q) => $q->where('level', $this->level))
            ->when($this->semester_id, function ($q) use ($semesters) {
                $sem = $semesters->firstWhere('id', $this->semester_id);
                if ($sem) {
                    $val = strtolower($sem->name) === 'first' ? 1 : 2;
                    $q->where('semester', $val);
                }
            })
            ->orderBy('course_code')
            ->get();

        $tests = CaTest::query()
            ->with(['institution', 'course', 'academicSession'])
            ->when($effectiveInstId, fn ($q) => $q->where('institution_id', $effectiveInstId))
            ->when($this->session_id, fn ($q) => $q->where('academic_session_id', (int) $this->session_id))
            ->when($this->semester_id, fn ($q) => $q->where('semester_id', (int) $this->semester_id))
            ->when($this->course_id, fn ($q) => $q->where('course_id', (int) $this->course_id))
            ->when(! $this->course_id && ($this->program_id || $this->level), function ($q) {
                $q->whereHas('course', function ($cq) {
                    $cq->when($this->program_id, fn ($pq) => $pq->where('program_id', (int) $this->program_id))
                        ->when($this->level, fn ($lq) => $lq->where('level', (int) $this->level));
                });
            })
            ->when(! $isSuperAdmin && ! $isInstAdmin, function ($q) use ($user, $scopedDeptIds) {
                $q->where(function ($subQ) use ($user, $scopedDeptIds) {
                    $subQ->whereIn('course_id', function ($allocQ) use ($user) {
                        $allocQ->select('course_id')
                            ->from('course_allocations')
                            ->where('user_id', $user->id);
                    });

                    if (! empty($scopedDeptIds)) {
                        $subQ->orWhereHas('course', function ($cq) use ($scopedDeptIds) {
                            $cq->whereIn('department_id', $scopedDeptIds);
                        });
                    }
                });
            })
            ->orderByDesc('created_at')
            ->get();

        $selectedTest = null;
        $results = null;

        if ($this->test_id) {
            $selectedTest = CaTest::with(['institution', 'course', 'academicSession', 'semester'])
                ->where('id', $this->test_id)
                ->when(! $canSwitchInstitution, fn ($q) => $q->where('institution_id', $user->institution_id))
                ->when(! $isSuperAdmin && ! $isInstAdmin, function ($q) use ($user, $scopedDeptIds) {
                    $q->where(function ($subQ) use ($user, $scopedDeptIds) {
                        $subQ->whereIn('course_id', function ($allocQ) use ($user) {
                            $allocQ->select('course_id')
                                ->from('course_allocations')
                                ->where('user_id', $user->id);
                        });

                        if (! empty($scopedDeptIds)) {
                            $subQ->orWhereHas('course', function ($cq) use ($scopedDeptIds) {
                                $cq->whereIn('department_id', $scopedDeptIds);
                            });
                        }
                    });
                })
                ->first();

            if ($selectedTest) {
                $search = trim($this->search);
                $results = CaResult::where('ca_test_id', $selectedTest->id)
                    ->whereHas('student', fn ($sq) => $sq->active())
                    ->with('student.user')
                    ->when($search !== '', function ($query) use ($search) {
                        $query->whereHas('student', function ($sq) use ($search) {
                            $sq->where('matric_number', 'like', "%{$search}%")
                                ->orWhere('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhereHas('user', function ($uq) use ($search) {
                                    $uq->where('name', 'like', "%{$search}%");
                                });
                        });
                    })
                    ->orderByDesc('normalized_score')
                    ->paginate(20);
            }
        }

        $selectedCourse = $this->course_id
            ? Course::find($this->course_id)
            : $selectedTest?->course;

        return [
            'canSwitchInstitution' => $canSwitchInstitution,
            'institutions' => $institutions,
            'sessions' => $sessions,
            'semesters' => $semesters,
            'programs' => $programs,
            'levels' => $levels,
            'courses' => $courses,
            'tests' => $tests,
            'selectedTest' => $selectedTest,
            'results' => $results,
            'selectedCourse' => $selectedCourse,
        ];
    }
}; ?>

<div class="p-6 max-w-6xl mx-auto">
    <div class="flex items-center justify-between mb-8">
        <div>
            <flux:heading size="xl">{{ __('Test Results') }}</flux:heading>
            <flux:subheading>{{ __('View student performance and normalized scores.') }}</flux:subheading>
        </div>
        <flux:button :href="route('cms.ca-tests.lecturer.index')" wire:navigate icon="arrow-left" />
    </div>

    <div class="mb-8 space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-{{ $canSwitchInstitution ? '4' : '3' }} gap-4 items-end">
            @if ($canSwitchInstitution)
                <flux:select wire:model.live="institution_id" label="{{ __('Institution') }}">
                    <option value="">{{ __('All Institutions') }}</option>
                    @foreach($institutions as $institution)
                        <option value="{{ $institution->id }}">{{ $institution->acronym ?: $institution->name }}</option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="session_id" label="{{ __('Session') }}">
                <option value="">{{ __('All Sessions') }}</option>
                @foreach($sessions as $session)
                    <option value="{{ $session->id }}">{{ $session->name }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="semester_id" label="{{ __('Semester') }}" :disabled="!$session_id">
                <option value="">{{ __('All Semesters') }}</option>
                @foreach($semesters as $semester)
                    <option value="{{ $semester->id }}">{{ ucfirst($semester->name) }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="program_id" label="{{ __('Program') }}">
                <option value="">{{ __('All Programs') }}</option>
                @foreach($programs as $program)
                    <option value="{{ $program->id }}">{{ $program->acronym ?? $program->name }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="level" label="{{ __('Level') }}">
                <option value="">{{ __('All Levels') }}</option>
                @foreach($levels as $lvl)
                    <option value="{{ $lvl }}">{{ $lvl }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="course_id" label="{{ __('Course') }}">
                <option value="">{{ __('All Courses') }}</option>
                @foreach($courses as $course)
                    <option value="{{ $course->id }}">
                        {{ $course->course_code }} - {{ $course->title }}@if($canSwitchInstitution && $institution_id === '' && $course->institution) ({{ $course->institution->acronym ?: $course->institution->name }})@endif
                    </option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="test_id" label="{{ __('CA Test') }}" class="{{ $canSwitchInstitution ? 'lg:col-span-2' : '' }}">
                <option value="">{{ __('-- Select Test --') }}</option>
                @foreach($tests as $test)
                    <option value="{{ $test->id }}">
                        {{ $test->title }}@if(!$course_id && $test->course) ({{ $test->course->course_code }})@endif@if($canSwitchInstitution && $institution_id === '' && $test->institution) [{{ $test->institution->acronym ?: $test->institution->name }}]@endif
                    </option>
                @endforeach
            </flux:select>
        </div>

        @if ($institution_id !== '' || $session_id !== '' || $semester_id !== '' || $program_id !== '' || $level !== '' || $course_id || $test_id || $search !== '')
            <div>
                <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="resetFilters">
                    {{ __('Clear Filters') }}
                </flux:button>
            </div>
        @endif
    </div>

    @if($selectedCourse)
        <div
            class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 bg-zinc-50 dark:bg-zinc-800/50 rounded-xl border border-zinc-100 dark:border-zinc-800">
            <div>
                <flux:heading size="md">{{ __('Course Push Operations') }} &bull; {{ $selectedCourse->course_code }}</flux:heading>
                <flux:subheading size="sm">
                    {{ __('Aggregate and push all graded CA tests for this course into the master result sheet.') }}
                </flux:subheading>
            </div>
            @can('ca_tests.edit')
                <flux:button variant="primary" icon="arrow-up-tray" wire:click="$set('showSyncModal', true)"
                    class="w-full sm:w-auto shrink-0">
                    {{ __('Push CA Test Scores') }}
                </flux:button>
            @endcan
        </div>
    @endif

    @if($selectedTest)
        <div class="mb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <flux:heading size="lg">{{ __('Results for :title', ['title' => $selectedTest->title]) }}</flux:heading>
                <flux:subheading size="sm">
                    {{ $selectedTest->course?->course_code }}
                    @if ($selectedTest->academicSession)
                        &bull; {{ $selectedTest->academicSession->name }}
                    @endif
                    @if ($canSwitchInstitution && $selectedTest->institution)
                        &bull; {{ $selectedTest->institution->acronym ?: $selectedTest->institution->name }}
                    @endif
                </flux:subheading>
            </div>
            <flux:input icon="magnifying-glass" wire:model.live.debounce.300ms="search"
                placeholder="{{ __('Search students...') }}" class="w-full sm:w-64" />
        </div>

        <flux:table :paginate="$results">
            <flux:table.columns>
                <flux:table.column>{{ __('Student') }}</flux:table.column>
                <flux:table.column>{{ __('Matric No') }}</flux:table.column>
                <flux:table.column>{{ __('Attempts') }}</flux:table.column>
                <flux:table.column>{{ __('Raw Score') }}</flux:table.column>
                <flux:table.column>{{ __('Normalized Score') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($results as $result)
                    @php
                        $studentName = $result->student?->user?->name ?? $result->student?->full_name ?? __('Unknown Student');
                    @endphp
                    <flux:table.row>
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                <flux:avatar size="sm" :name="$studentName" />
                                <span class="font-medium">{{ $studentName }}</span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $result->student?->matric_number ?? '—' }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge color="zinc">{{ $result->attempt_count }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="font-mono text-zinc-600">{{ $result->total_score }}</flux:table.cell>
                        <flux:table.cell>
                            <span class="font-bold text-emerald-600">{{ $result->normalized_score }} / 30</span>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if($result->synced_at)
                                <div class="flex flex-col">
                                    <flux:badge color="green" size="sm">{{ __('Synced') }}</flux:badge>
                                    <span
                                        class="text-[10px] text-zinc-400 mt-1">{{ $result->synced_at->format('M d, y H:i') }}</span>
                                </div>
                            @else
                                <flux:badge color="orange" size="sm">{{ __('Pending') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6" class="text-center py-8 text-zinc-500">
                            {{ __('No results found for this test.') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <flux:modal wire:model="showSyncModal" class="md:w-[32rem]">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Push CA Test Scores') }}</flux:heading>
                    <flux:subheading>{{ __('Push these results to the master academic records.') }}</flux:subheading>
                </div>

                <div class="space-y-2">
                    <flux:label>{{ __('Calculation Method') }}</flux:label>
                    <flux:text size="sm" class="mb-2 text-zinc-500">
                        {{ __('If a student has taken multiple CA tests for this course, how should their final CA score (out of 30) be calculated?') }}
                    </flux:text>
                    <flux:radio.group wire:model="syncOption">
                        <flux:radio value="sum" label="{{ __('Sum / Cumulative') }}"
                            description="{{ __('Add normalized scores together (max 30).') }}" />
                        <flux:radio value="average" label="{{ __('Average') }}"
                            description="{{ __('Average the normalized scores.') }}" />
                        <flux:radio value="highest" label="{{ __('Highest Score') }}"
                            description="{{ __('Take the highest normalized score.') }}" />
                    </flux:radio.group>
                </div>

                <flux:callout variant="warning">
                    {{ __('This will overwrite any existing CA score for these students in the master Result records. This action can be repeated later if scores change.') }}
                </flux:callout>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" wire:click="syncResults" icon="arrow-up-tray">{{ __('Push Scores') }}
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>