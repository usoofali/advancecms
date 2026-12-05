<?php

use App\Models\CbtExam;
use App\Models\CbtOption;
use App\Models\CbtQuestion;
use App\Models\Course;
use App\Models\AcademicSession;
use App\Models\Institution;
use App\Models\Semester;
use App\Models\Program;
use App\Models\Department;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use App\Services\ActivityLogger;

new #[Layout('layouts.app')] #[Title('CBT Examinations')] class extends Component {
    use WithPagination;

    public bool $showModal = false;
    public bool $showDeleteModal = false;
    public bool $showCapModal = false;
    public $editingId = null;
    public $deletingId = null;
    public $cappingExamId = null;
    public string $cappingExamTitle = '';
    public int $cappingTotalAdded = 0;
    public int $cappingLimit = 0;
    public int $cappingExcessCount = 0;
    public string $cappingFirstKeptText = '';
    public string $cappingLastKeptText = '';
    public string $cappingFirstRemovedText = '';

    public function mount(): void
    {
        Gate::authorize('cbt_exams.view');
    }

    #[Url]
    public string $search = '';

    #[Url]
    public string $filter_status = '';

    #[Url]
    public string $filter_institution_id = '';

    #[Url]
    public string $filter_session_id = '';

    #[Url]
    public string $filter_table_program_id = '';

    #[Url]
    public string $filter_table_level = '';

    public $exam_date = '';
    public $course_id = '';
    public $academic_session_id = '';
    public $semester_id = '';
    public int $duration_minutes = 60;
    public int $total_questions = 50;
    public bool $randomize_questions = true;
    public bool $randomize_options = true;
    public string $status = 'draft';

    // Cascading filters for modal course selection
    public $modal_institution_id = '';
    public $filter_program_id = '';
    public $filter_level = '';

    /**
     * Resolve role-based department scoping context for the current user.
     *
     * @return array{isSuperAdmin: bool, isInstAdmin: bool, isRestrictedLecturer: bool, scopedDeptIds: array<int, int>}
     */
    private function accessScope(): array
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
            'isRestrictedLecturer' => ! $isSuperAdmin && ! $isInstAdmin && empty($scopedDeptIds),
            'scopedDeptIds' => $scopedDeptIds,
        ];
    }

    /**
     * Ensure the current user is permitted to manage the given exam.
     */
    private function authorizeExamAccess(CbtExam $exam): void
    {
        $scope = $this->accessScope();

        if ($scope['isSuperAdmin']) {
            return;
        }

        $userInstId = auth()->user()->institution_id;
        if ($userInstId && (int) $exam->institution_id !== (int) $userInstId) {
            abort(403, 'Unauthorized action.');
        }

        if ($scope['isRestrictedLecturer']) {
            $isAllocated = \Illuminate\Support\Facades\DB::table('course_allocations')
                ->where('user_id', auth()->id())
                ->where('course_id', $exam->course_id)
                ->exists();

            if (! $isAllocated) {
                abort(403, 'Unauthorized action.');
            }
        } elseif (! empty($scope['scopedDeptIds'])) {
            $course = $exam->course ?? Course::find($exam->course_id);
            if ($course && ! in_array($course->department_id, $scope['scopedDeptIds'])) {
                abort(403, 'Unauthorized action.');
            }
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function updatedFilterInstitutionId(): void
    {
        $this->filter_table_program_id = '';
        $this->resetPage();
    }

    public function updatedFilterSessionId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterTableProgramId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterTableLevel(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset([
            'search',
            'filter_status',
            'filter_institution_id',
            'filter_session_id',
            'filter_table_program_id',
            'filter_table_level',
        ]);
        $this->resetPage();
    }

    public function updatedModalInstitutionId(): void
    {
        $this->filter_program_id = '';
        $this->course_id = '';
    }

    public function updatedAcademicSessionId(): void
    {
        $this->semester_id = '';
    }

    public function updatedFilterProgramId(): void
    {
        $this->course_id = '';
    }

    public function updatedFilterLevel(): void
    {
        $this->course_id = '';
    }

    public function create(): void
    {
        Gate::authorize('cbt_exams.create');
        $this->reset([
            'editingId',
            'exam_date',
            'course_id',
            'academic_session_id',
            'semester_id',
            'modal_institution_id',
            'filter_program_id',
            'filter_level',
        ]);
        $this->duration_minutes = 60;
        $this->total_questions = 50;
        $this->randomize_questions = true;
        $this->randomize_options = true;
        $this->status = 'draft';
        $this->resetValidation();
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->reset([
            'editingId',
            'exam_date',
            'course_id',
            'academic_session_id',
            'semester_id',
            'modal_institution_id',
            'filter_program_id',
            'filter_level',
        ]);
        $this->duration_minutes = 60;
        $this->total_questions = 50;
        $this->randomize_questions = true;
        $this->randomize_options = true;
        $this->status = 'draft';
        $this->resetValidation();
    }

    public function save(): void
    {
        if ($this->editingId) {
            Gate::authorize('cbt_exams.edit');
        } else {
            Gate::authorize('cbt_exams.create');
        }

        $user = auth()->user();
        $scope = $this->accessScope();
        $isSuperAdmin = $scope['isSuperAdmin'];
        $isRestrictedLecturer = $scope['isRestrictedLecturer'];
        $scopedDeptIds = $scope['scopedDeptIds'];

        $this->validate([
            'course_id' => [
                'required',
                'exists:courses,id',
                function ($attribute, $value, $fail) use ($isSuperAdmin, $isRestrictedLecturer, $user, $scopedDeptIds) {
                    $course = Course::find($value);

                    if (! $isSuperAdmin && $user->institution_id && $course && (int) $course->institution_id !== (int) $user->institution_id) {
                        $fail('This course does not belong to your institution.');

                        return;
                    }

                    if ($isRestrictedLecturer) {
                        $isAllocated = \Illuminate\Support\Facades\DB::table('course_allocations')
                            ->where('user_id', $user->id)
                            ->where('course_id', $value)
                            ->exists();
                        if (! $isAllocated) {
                            $fail('You are not allocated to this course.');
                        }
                    } elseif (! empty($scopedDeptIds)) {
                        if ($course && ! in_array($course->department_id, $scopedDeptIds)) {
                            $fail('This course does not belong to your scoped department.');
                        }
                    }
                },
            ],
            'academic_session_id' => 'required|exists:academic_sessions,id',
            'exam_date' => 'required|date',
            'duration_minutes' => 'required|integer|min:1',
            'total_questions' => 'required|integer|min:1',
        ]);

        $course = Course::findOrFail($this->course_id);
        $semesterName = $course->semester == 1 ? 'first' : 'second';
        $semester = Semester::where('academic_session_id', $this->academic_session_id)
            ->where('name', $semesterName)
            ->first();

        if (! $semester) {
            $this->addError('course_id', 'The semester for this course is not configured in the selected academic session.');

            return;
        }

        $this->semester_id = $semester->id;
        $examInstitutionId = $course->institution_id ?? $user->institution_id;

        $duplicateExists = CbtExam::query()
            ->where('institution_id', $examInstitutionId)
            ->where('course_id', $this->course_id)
            ->where('academic_session_id', $this->academic_session_id)
            ->where('semester_id', $this->semester_id)
            ->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))
            ->exists();

        if ($duplicateExists) {
            $msg = 'An examination already exists for this course in the selected academic session and semester.';
            $this->addError('course_id', $msg);
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $msg,
            ]);

            return;
        }

        $existingExam = $this->editingId ? CbtExam::findOrFail($this->editingId) : null;
        if ($existingExam) {
            $this->authorizeExamAccess($existingExam);
        }

        if ($existingExam && $existingExam->status === 'active') {
            $addedCount = $existingExam->questions()->count();
            if ($this->total_questions > $addedCount) {
                $msg = "Move exam to draft before increasing target questions above the current {$addedCount} question(s).";
                $this->addError('total_questions', $msg);
                $this->dispatch('notify', [
                    'type' => 'error',
                    'message' => $msg,
                ]);

                return;
            }
        }

        $data = [
            'institution_id' => $examInstitutionId,
            'title' => $course->title,
            'course_id' => $this->course_id,
            'academic_session_id' => $this->academic_session_id,
            'semester_id' => $this->semester_id,
            'exam_date' => $this->exam_date,
            'duration_minutes' => $this->duration_minutes,
            'total_questions' => $this->total_questions,
            'randomize_questions' => $this->randomize_questions,
            'randomize_options' => $this->randomize_options,
            'status' => $existingExam ? $existingExam->status : 'draft',
        ];

        if ($existingExam) {
            $existingExam->update($data);
            $exam = $existingExam;
            $msg = 'Examination rules updated.';
        } else {
            $data['uuid'] = (string) Str::uuid();
            $exam = CbtExam::create($data);
            $msg = 'Examination created in draft status.';
        }

        ActivityLogger::log(
            action: $this->editingId ? 'updated' : 'created',
            module: 'CBT',
            description: ($this->editingId ? 'Updated' : 'Created')." CBT Exam: {$data['title']}",
            subject: $exam
        );

        $this->closeModal();

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $msg,
        ]);
    }

    public function edit($id): void
    {
        Gate::authorize('cbt_exams.edit');

        $exam = CbtExam::with('course')->findOrFail($id);
        $this->authorizeExamAccess($exam);
        $this->resetValidation();
        $this->editingId = $exam->id;
        $this->exam_date = $exam->exam_date ? \Carbon\Carbon::parse($exam->exam_date)->format('Y-m-d') : '';
        $this->course_id = $exam->course_id;
        $this->academic_session_id = $exam->academic_session_id;
        $this->semester_id = $exam->semester_id;
        $this->duration_minutes = $exam->duration_minutes;
        $this->total_questions = $exam->total_questions;
        $this->randomize_questions = $exam->randomize_questions;
        $this->randomize_options = $exam->randomize_options;
        $this->status = $exam->status;
        $this->modal_institution_id = $exam->institution_id ?? '';

        if ($exam->course) {
            $this->filter_program_id = $exam->course->program_id;
            $this->filter_level = $exam->course->level;
        }

        $this->showModal = true;
    }

    public function toggleStatus($id): void
    {
        Gate::authorize('cbt_exams.edit');

        $exam = CbtExam::withCount('questions')->findOrFail($id);
        $this->authorizeExamAccess($exam);

        if ($exam->status !== 'active') {
            $addedQuestions = (int) $exam->questions_count;
            $requiredQuestions = (int) $exam->total_questions;
            if ($addedQuestions !== $requiredQuestions) {
                $message = $addedQuestions < $requiredQuestions
                    ? "Cannot publish exam: {$addedQuestions} of {$requiredQuestions} required questions have been added."
                    : "Cannot publish exam: {$addedQuestions} questions have been added, which exceeds the configured {$requiredQuestions} questions. Cap excess questions or update Target Questions first.";

                $this->dispatch('notify', [
                    'type' => 'error',
                    'message' => $message,
                ]);

                return;
            }
            $newStatus = 'active';
        } else {
            $newStatus = 'draft';
        }

        $exam->update(['status' => $newStatus]);

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Examination status is now '.ucfirst($newStatus),
        ]);
    }

    public function confirmDelete($id): void
    {
        Gate::authorize('cbt_exams.delete');

        $exam = CbtExam::findOrFail($id);
        $this->authorizeExamAccess($exam);

        $this->deletingId = $id;
        $this->showDeleteModal = true;
    }

    public function executeDelete(): void
    {
        Gate::authorize('cbt_exams.delete');

        if ($this->deletingId) {
            $exam = CbtExam::find($this->deletingId);
            if ($exam) {
                $this->authorizeExamAccess($exam);
            }
            $title = $exam?->title ?? "Exam #{$this->deletingId}";
            $exam?->delete();

            ActivityLogger::log(
                action: 'deleted',
                module: 'CBT',
                description: "Deleted CBT Exam: {$title}",
                subjectLabel: $title
            );

            $this->showDeleteModal = false;
            $this->deletingId = null;

            $this->dispatch('notify', [
                'type' => 'success',
                'message' => 'Examination deleted successfully.',
            ]);
        }
    }

    public function confirmCapQuestions($id): void
    {
        Gate::authorize('cbt_exams.edit');

        $exam = CbtExam::with('course')->findOrFail($id);
        $this->authorizeExamAccess($exam);

        $questions = CbtQuestion::where('cbt_exam_id', $exam->id)
            ->orderBy('id')
            ->get(['id', 'question_text']);

        $totalAdded = $questions->count();
        $limit = (int) $exam->total_questions;

        if ($totalAdded <= $limit) {
            $this->dispatch('notify', [
                'type' => 'info',
                'message' => 'This examination has no excess questions to remove.',
            ]);

            return;
        }

        $this->cappingExamId = $exam->id;
        $this->cappingExamTitle = ($exam->course?->course_code ? $exam->course->course_code.' - ' : '').$exam->title;
        $this->cappingTotalAdded = $totalAdded;
        $this->cappingLimit = $limit;
        $this->cappingExcessCount = $totalAdded - $limit;
        $this->cappingFirstKeptText = Str::limit(strip_tags((string) $questions->first()?->question_text), 75);
        $this->cappingLastKeptText = Str::limit(strip_tags((string) $questions->get($limit - 1)?->question_text), 75);
        $this->cappingFirstRemovedText = Str::limit(strip_tags((string) $questions->get($limit)?->question_text), 75);
        $this->showCapModal = true;
    }

    public function executeCapQuestions(): void
    {
        Gate::authorize('cbt_exams.edit');

        if (! $this->cappingExamId) {
            return;
        }

        $removedCount = 0;
        $limit = 0;

        DB::transaction(function () use (&$removedCount, &$limit) {
            $exam = CbtExam::where('id', $this->cappingExamId)->lockForUpdate()->firstOrFail();
            $this->authorizeExamAccess($exam);

            $limit = (int) $exam->total_questions;
            $orderedIds = CbtQuestion::where('cbt_exam_id', $exam->id)
                ->orderBy('id')
                ->pluck('id');

            $excessIds = $orderedIds->slice($limit)->values();
            $removedCount = $excessIds->count();

            if ($removedCount > 0) {
                CbtOption::whereIn('cbt_question_id', $excessIds)->delete();
                CbtQuestion::whereIn('id', $excessIds)->delete();

                ActivityLogger::log(
                    action: 'capped',
                    module: 'CBT',
                    description: "Capped CBT Exam {$exam->title}: kept questions 1-{$limit} and removed {$removedCount} excess question(s).",
                    subject: $exam
                );
            }
        });

        $this->reset([
            'showCapModal',
            'cappingExamId',
            'cappingExamTitle',
            'cappingTotalAdded',
            'cappingLimit',
            'cappingExcessCount',
            'cappingFirstKeptText',
            'cappingLastKeptText',
            'cappingFirstRemovedText',
        ]);

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $removedCount > 0
                ? "Kept Question 1 to Question {$limit} and removed {$removedCount} excess question(s)."
                : 'No excess questions were found to remove.',
        ]);
    }

    /**
     * Filter a Course query by primary/pivot program and level.
     */
    private function applyCourseProgramLevelFilters($query, mixed $programId, mixed $level): void
    {
        $programIdInt = $programId !== '' && $programId !== null ? (int) $programId : null;
        $levelInt = $level !== '' && $level !== null ? (int) $level : null;

        $query
            ->when($programIdInt, function ($q) use ($programIdInt) {
                $q->where(function ($sq) use ($programIdInt) {
                    $sq->where('program_id', $programIdInt)
                        ->orWhereHas('programs', fn ($pq) => $pq->where('programs.id', $programIdInt));
                });
            })
            ->when($levelInt, function ($q) use ($levelInt, $programIdInt) {
                $q->where(function ($sq) use ($levelInt, $programIdInt) {
                    $sq->where('level', $levelInt)
                        ->orWhereHas('programs', function ($pq) use ($levelInt, $programIdInt) {
                            $pq->where('program_courses.level', $levelInt)
                                ->when($programIdInt, fn ($ppq) => $ppq->where('programs.id', $programIdInt));
                        });
                });
            });
    }

    public function with(): array
    {
        $user = auth()->user();
        $scope = $this->accessScope();
        $isSuperAdmin = $scope['isSuperAdmin'];
        $scopedDeptIds = $scope['scopedDeptIds'];
        $isRestrictedLecturer = $scope['isRestrictedLecturer'];
        $canSwitchInstitution = $isSuperAdmin || ! $user->institution_id;

        $tableInstId = $canSwitchInstitution
            ? ($this->filter_institution_id !== '' ? (int) $this->filter_institution_id : null)
            : $user->institution_id;

        $modalInstId = $canSwitchInstitution
            ? ($this->modal_institution_id !== '' ? (int) $this->modal_institution_id : null)
            : $user->institution_id;

        $search = trim($this->search);

        return [
            'canSwitchInstitution' => $canSwitchInstitution,
            'institutions' => $canSwitchInstitution ? Institution::orderBy('name')->get() : collect(),
            'exams' => CbtExam::query()
                ->with(['institution', 'course.institution', 'academicSession', 'semester'])
                ->withCount('questions')
                ->when($tableInstId, fn ($q) => $q->where('institution_id', $tableInstId))
                ->when($this->filter_status !== '', fn ($q) => $q->where('status', $this->filter_status))
                ->when($this->filter_session_id !== '', fn ($q) => $q->where('academic_session_id', (int) $this->filter_session_id))
                ->when($this->filter_table_program_id !== '' || $this->filter_table_level !== '', function ($q) {
                    $q->whereHas('course', fn ($cq) => $this->applyCourseProgramLevelFilters(
                        $cq,
                        $this->filter_table_program_id,
                        $this->filter_table_level
                    ));
                })
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sq) use ($search) {
                        $sq->where('title', 'like', "%{$search}%")
                            ->orWhereHas('course', function ($cq) use ($search) {
                                $cq->where('course_code', 'like', "%{$search}%")
                                    ->orWhere('title', 'like', "%{$search}%");
                            })
                            ->orWhereHas('academicSession', fn ($aq) => $aq->where('name', 'like', "%{$search}%"));
                    });
                })
                ->when($isRestrictedLecturer, function ($q) use ($user) {
                    $q->whereIn('course_id', function ($sub) use ($user) {
                        $sub->select('course_id')
                            ->from('course_allocations')
                            ->where('user_id', $user->id);
                    });
                })
                ->when(! empty($scopedDeptIds), function ($q) use ($scopedDeptIds) {
                    $q->whereHas('course', function ($cq) use ($scopedDeptIds) {
                        $cq->whereIn('department_id', $scopedDeptIds);
                    });
                })
                ->latest()
                ->paginate(15),
            'tablePrograms' => Program::query()
                ->when($tableInstId, fn ($q) => $q->where('institution_id', $tableInstId))
                ->when(! empty($scopedDeptIds), fn ($q) => $q->whereIn('department_id', $scopedDeptIds))
                ->orderBy('name')
                ->get(),
            'programs' => Program::query()
                ->when($modalInstId, fn ($q) => $q->where('institution_id', $modalInstId))
                ->when(! empty($scopedDeptIds), fn ($q) => $q->whereIn('department_id', $scopedDeptIds))
                ->orderBy('name')
                ->get(),
            'sessions' => AcademicSession::orderByDesc('id')->get(),
            'levels' => [100, 200, 300],
            'availableCourses' => Course::query()
                ->with('institution')
                ->when($modalInstId, fn ($q) => $q->where('institution_id', $modalInstId))
                ->tap(fn ($q) => $this->applyCourseProgramLevelFilters($q, $this->filter_program_id, $this->filter_level))
                ->when($isRestrictedLecturer, function ($q) use ($user) {
                    $q->whereIn('id', function ($sub) use ($user) {
                        $sub->select('course_id')
                            ->from('course_allocations')
                            ->where('user_id', $user->id);
                    });
                })
                ->when(! empty($scopedDeptIds), fn ($q) => $q->whereIn('department_id', $scopedDeptIds))
                ->orderBy('semester')
                ->orderBy('course_code')
                ->get(),
        ];
    }

}; ?>

<div class="p-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
        <div>
            <flux:heading size="xl">{{ __('CBT Examinations') }}</flux:heading>
            <flux:subheading>{{ __('Configure rules and manage the lifecycle of institutional exams.') }}
            </flux:subheading>
        </div>
        @can('cbt_exams.create')
            <div class="flex-shrink-0">
                <flux:button variant="primary" icon="plus" wire:click="create">{{ __('New Examination') }}
                </flux:button>
            </div>
        @endcan
    </div>

    <div class="mb-8 space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="sm:col-span-2 {{ $canSwitchInstitution ? '' : 'lg:col-span-2' }}">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :label="__('Search')"
                    placeholder="{{ __('Search by title, course code, or session...') }}" />
            </div>

            @if($canSwitchInstitution)
                <flux:select wire:model.live="filter_institution_id" :label="__('Institution')">
                    <option value="">{{ __('All Institutions') }}</option>
                    @foreach ($institutions as $institution)
                        <option value="{{ $institution->id }}">{{ $institution->acronym ?: $institution->name }}</option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="filter_session_id" :label="__('Session')">
                <option value="">{{ __('All Sessions') }}</option>
                @foreach ($sessions as $session)
                    <option value="{{ $session->id }}">{{ $session->name }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="filter_table_program_id" :label="__('Program')">
                <option value="">{{ __('All Programs') }}</option>
                @foreach ($tablePrograms as $program)
                    <option value="{{ $program->id }}">{{ $program->acronym ? $program->acronym . ' - ' : '' }}{{ $program->name }}</option>
                @endforeach
            </flux:select>

            <div class="grid grid-cols-2 gap-3 {{ $canSwitchInstitution ? '' : 'lg:col-span-2' }}">
                <flux:select wire:model.live="filter_table_level" :label="__('Level')">
                    <option value="">{{ __('All Levels') }}</option>
                    @foreach ($levels as $lvl)
                        <option value="{{ $lvl }}">{{ $lvl }}L</option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="filter_status" :label="__('Status')">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="active">{{ __('Active') }}</option>
                    <option value="draft">{{ __('Draft') }}</option>
                </flux:select>
            </div>
        </div>

        <div class="flex items-center justify-between gap-2">
            <div>
                @if($search !== '' || $filter_status !== '' || $filter_institution_id !== '' || $filter_session_id !== '' || $filter_table_program_id !== '' || $filter_table_level !== '')
                    <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="resetFilters">
                        {{ __('Clear Filters') }}
                    </flux:button>
                @endif
            </div>
            <flux:badge color="zinc" variant="outline">{{ $exams->total() }} {{ __('Total Exams') }}</flux:badge>
        </div>
    </div>

    <flux:table :paginate="$exams">
        <flux:table.columns>
            <flux:table.column>{{ __('Examination / Title') }}</flux:table.column>
            <flux:table.column>{{ __('Session & Semester') }}</flux:table.column>
            <flux:table.column>{{ __('Details') }}</flux:table.column>
            <flux:table.column>{{ __('Question Bank') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($exams as $exam)
                            @php
                $added = (int) ($exam->questions_count ?? \App\Models\CbtQuestion::where('cbt_exam_id', $exam->id)->count());
                $required = (int) $exam->total_questions;
                $percent = $required > 0 ? min(100, ($added / $required) * 100) : 0;
                            @endphp
                            <flux:table.row :key="$exam->id">
                                <flux:table.cell>
                                    <div class="flex flex-col">
                                        <span class="font-bold text-zinc-900 dark:text-white">{{ $exam->title }}</span>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @if($exam->exam_date)
                                                <span class="text-sm text-zinc-500">{{ $exam->exam_date->format('M d, Y') }} ({{ $exam->course?->course_code }})</span>
                                            @else
                                                <span class="text-xs text-zinc-400 italic">{{ __('Not Scheduled') }}@if($exam->course?->course_code) ({{ $exam->course->course_code }})@endif</span>
                                            @endif
                                            @if($canSwitchInstitution && $exam->institution)
                                                <flux:badge size="sm" color="zinc" variant="outline">{{ $exam->institution->acronym ?: $exam->institution->name }}</flux:badge>
                                            @endif
                                        </div>

                                    </div>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <div class="flex flex-col">
                                        <span class="text-sm text-zinc-900 dark:text-white">{{ $exam->academicSession?->name }}</span>
                                        <span class="text-xs text-zinc-500">
                                            @if($exam->course?->level)
                                                <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $exam->course->level }}L</span> &middot;
                                            @endif
                                            <span class="capitalize">{{ $exam->semester?->name }} {{ __('Semester') }}</span>
                                        </span>
                                    </div>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <div class="flex flex-col text-xs text-zinc-600 dark:text-zinc-400 space-y-0.5">
                                        <span><strong>{{ __('Duration:') }}</strong> {{ $exam->duration_minutes }}
                                            {{ __('mins') }}</span>
                                        <span><strong>{{ __('Questions:') }}</strong> {{ $exam->total_questions }}</span>
                                    </div>
                                </flux:table.cell>

                                <flux:table.cell class="min-w-[150px]">
                                    <div class="flex flex-col">
                                        <div class="flex items-center justify-between text-xs mb-1">
                                            <span class="font-mono {{ $added > $required ? 'text-red-600 font-bold' : 'text-zinc-500' }}">{{ $added }} / {{ $required }}</span>
                                            @if ($added > $required)
                                                <span class="text-[10px] text-red-600 font-bold">
                                                    +{{ $added - $required }} {{ __('excess') }}
                                                </span>
                                            @else
                                                <span
                                                    class="text-[10px] {{ $added >= $required ? 'text-green-600' : 'text-orange-600' }} font-bold">
                                                    {{ round($percent) }}%
                                                </span>
                                            @endif
                                        </div>
                                        <div class="h-1.5 w-full bg-zinc-100 dark:bg-zinc-800 rounded-full overflow-hidden">
                                            <div class="h-full {{ $added > $required ? 'bg-red-500' : ($percent >= 100 ? 'bg-green-500' : 'bg-orange-500') }} transition-all duration-500"
                                                style="width: {{ $percent }}%"></div>
                                        </div>
                                    </div>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <flux:badge :color="$exam->status === 'active' ? 'success' : 'zinc'" size="sm" variant="pill">
                                        {{ ucfirst($exam->status) }}
                                    </flux:badge>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <flux:dropdown>
                                        <flux:button variant="ghost" size="sm" icon="ellipsis-vertical" />
                                        <flux:menu>
                                            @can('cbt_exams.edit')
                                                <flux:menu.item icon="pencil-square" wire:click="edit({{ $exam->id }})">
                                                    {{ __('Edit Rules') }}</flux:menu.item>
                                            @endcan
                                            <flux:menu.item icon="document-text"
                                                :href="route('cms.cbt.questions') . '?selectedExamId=' . $exam->id" wire:navigate>
                                                {{ __('Manage Questions') }}</flux:menu.item>
                                            <flux:menu.separator />
                                            @can('cbt_exams.edit')
                                                <flux:menu.item icon="arrow-path" wire:click="toggleStatus({{ $exam->id }})">
                                                    @if ($exam->status === 'active')
                                                        {{ __('Move to Draft') }}
                                                    @elseif ($added !== $required)
                                                        {{ __('Publish Exam') }} ({{ $added }}/{{ $required }} {{ __('Qs') }})
                                                    @else
                                                        {{ __('Publish Exam') }}
                                                    @endif
                                                </flux:menu.item>
                                                @if ($added > $required)
                                                    <flux:menu.item icon="scissors" variant="danger" wire:click="confirmCapQuestions({{ $exam->id }})">
                                                        {{ __('Cap Excess Questions') }} ({{ $added - $required }})
                                                    </flux:menu.item>
                                                @endif
                                            @endcan
                                            @can('cbt_exams.delete')
                                                <flux:menu.item variant="danger" icon="trash" wire:click="confirmDelete({{ $exam->id }})">
                                                    {{ __('Delete') }}</flux:menu.item>
                                            @endcan
                                        </flux:menu>
                                    </flux:dropdown>
                                </flux:table.cell>
                            </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center py-20 text-zinc-500">
                        <flux:icon icon="clipboard-document-list" class="size-12 mx-auto mb-4 opacity-20" />
                        <p class="font-medium text-zinc-800 dark:text-zinc-200">{{ __('No Examinations Found') }}</p>
                        <p class="text-sm text-zinc-500 mt-1">
                            {{ __('Get started by creating your first exam configuration.') }}</p>
                        @can('cbt_exams.create')
                            <flux:button variant="ghost" size="sm" class="mt-4" wire:click="create">
                                {{ __('Create Exam') }}</flux:button>
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showModal" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-6">
            <div class="flex items-center gap-4">
                <div class="size-12 rounded-2xl bg-blue-50 dark:bg-blue-900/30 flex items-center justify-center">
                    <flux:icon icon="pencil-square" class="size-6 text-blue-600" />
                </div>
                <div>
                    <flux:heading size="lg">
                        {{ $editingId ? __('Refine Examination Rules') : __('New Examination Setup') }}</flux:heading>
                    <flux:subheading>{{ __('Define the constraints and metadata for this CBT session.') }}
                    </flux:subheading>
                </div>
            </div>



            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:select label="{{ __('Academic Session') }}" wire:model.live="academic_session_id">
                    <option value="">{{ __('Select Session') }}</option>
                    @foreach ($sessions as $session)
                        <option value="{{ $session->id }}">{{ $session->name }}</option>
                    @endforeach
                </flux:select>
                <flux:input type="date" label="{{ __('Exam Date') }}" wire:model="exam_date" required />
            </div>

            <div
                class="p-5 bg-zinc-50 dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 space-y-5 shadow-inner">
                <div class="flex items-center gap-2 mb-2">
                    <flux:icon icon="funnel" variant="mini" class="text-zinc-400" />
                    <flux:heading size="sm" class="uppercase tracking-widest text-zinc-500 font-bold">
                        {{ __('Course Selection Cascade') }}</flux:heading>
                </div>

                <div class="grid grid-cols-1 {{ $canSwitchInstitution ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }} gap-4">
                    @if($canSwitchInstitution)
                        <flux:select label="{{ __('Institution') }}" wire:model.live="modal_institution_id">
                            <option value="">{{ __('All Institutions') }}</option>
                            @foreach ($institutions as $institution)
                                <option value="{{ $institution->id }}">{{ $institution->acronym ?: $institution->name }}</option>
                            @endforeach
                        </flux:select>
                    @endif
                    <flux:select label="{{ __('Program') }}" wire:model.live="filter_program_id">
                        <option value="">{{ __('All Programs') }}</option>
                        @foreach ($programs as $program)
                            <option value="{{ $program->id }}">{{ $program->name }}</option>
                        @endforeach
                    </flux:select>
                    <flux:select label="{{ __('Level') }}" wire:model.live="filter_level">
                        <option value="">{{ __('All Levels') }}</option>
                        @foreach ($levels as $lvl)
                            <option value="{{ $lvl }}">{{ $lvl }}</option>
                        @endforeach
                    </flux:select>
                </div>

                <flux:select label="{{ __('Target Course') }}" wire:model="course_id" required>
                    <option value="">{{ __('-- Select Course --') }}</option>
                    @foreach ($availableCourses->sortBy(['semester', 'course_code']) as $course)
                        <option value="{{ $course->id }}">@if($canSwitchInstitution && !$modal_institution_id && $course->institution)[{{ $course->institution->acronym ?: $course->institution->name }}] @endif{{ $course->course_code }} - {{ $course->title }} ({{ $course->level }}L &middot; {{ __('Sem') }} {{ $course->semester }})</option>
                    @endforeach
                </flux:select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <flux:input type="number" label="{{ __('Duration (Mins)') }}" wire:model="duration_minutes" />
                <flux:input type="number" label="{{ __('Target Questions') }}" wire:model="total_questions" />
                <div class="flex flex-col justify-end pb-2 px-2">
                    <flux:text size="xs" class="text-zinc-500 italic">{{ __('Weight: 70%') }}</flux:text>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-4">
                <flux:card class="flex items-center gap-4 p-4">
                    <flux:checkbox wire:model="randomize_questions" />
                    <div>
                        <flux:label class="font-bold">{{ __('Shuffle Questions') }}</flux:label>
                        <flux:text size="xs">{{ __('Randomize the order of questions for students.') }}</flux:text>
                    </div>
                </flux:card>
                <flux:card class="flex items-center gap-4 p-4">
                    <flux:checkbox wire:model="randomize_options" />
                    <div>
                        <flux:label class="font-bold">{{ __('Shuffle Options') }}</flux:label>
                        <flux:text size="xs">{{ __('Randomize A, B, C, D choices for each student.') }}</flux:text>
                    </div>
                </flux:card>
            </div>

            <div class="flex gap-2 justify-end pt-4 border-t border-zinc-100 dark:border-zinc-800">
                <flux:button wire:click="closeModal">{{ __('Discard Changes') }}</flux:button>
                <flux:button variant="primary" type="submit">{{ __('Save Examination') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model="showDeleteModal" class="w-full max-w-lg">
        <div class="space-y-6">
            <div class="flex items-start gap-4">
                <div
                    class="size-12 rounded-2xl bg-red-50 dark:bg-red-900/30 flex items-center justify-center flex-shrink-0">
                    <flux:icon icon="trash" class="size-6 text-red-600" />
                </div>
                <div>
                    <flux:heading size="lg">{{ __('Delete Examination?') }}</flux:heading>
                    <flux:subheading class="mt-2">
                        {{ __('Are you sure you want to permanently delete this CBT examination? This action is irreversible and will delete all associated question banks, options, and related configurations.') }}
                    </flux:subheading>
                </div>
            </div>

            <div class="flex gap-2 justify-end pt-4 border-t border-zinc-100 dark:border-zinc-800">
                <flux:button wire:click="showDeleteModal = false">{{ __('Cancel') }}</flux:button>
                <flux:button variant="danger" wire:click="executeDelete">{{ __('Permanently Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model="showCapModal" class="w-full max-w-lg">
        <div class="space-y-5">
            <div class="flex items-start gap-4">
                <div class="size-12 rounded-2xl bg-amber-50 dark:bg-amber-900/30 flex items-center justify-center flex-shrink-0">
                    <flux:icon icon="scissors" class="size-6 text-amber-600" />
                </div>
                <div>
                    <flux:heading size="lg">{{ __('Cap Excess Questions?') }}</flux:heading>
                    <flux:subheading class="mt-1">
                        {{ $cappingExamTitle }}
                    </flux:subheading>
                </div>
            </div>

            <div class="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 space-y-3 text-sm">
                <p class="text-zinc-700 dark:text-zinc-300">
                    {{ __('This examination currently has') }} <strong>{{ $cappingTotalAdded }}</strong> {{ __('questions, exceeding its configured limit of') }} <strong>{{ $cappingLimit }}</strong>.
                </p>

                <div class="p-3 rounded-lg bg-green-50 dark:bg-green-950/30 border border-green-200 dark:border-green-900 space-y-1">
                    <div class="font-bold text-green-800 dark:text-green-300">
                        {{ __('Kept:') }} {{ __('Question 1 to Question') }} {{ $cappingLimit }} ({{ $cappingLimit }} {{ __('questions') }})
                    </div>
                    @if ($cappingFirstKeptText)
                        <div class="text-xs text-green-700 dark:text-green-400"><strong>Q1:</strong> {{ $cappingFirstKeptText }}</div>
                    @endif
                    @if ($cappingLastKeptText && $cappingLimit > 1)
                        <div class="text-xs text-green-700 dark:text-green-400"><strong>Q{{ $cappingLimit }}:</strong> {{ $cappingLastKeptText }}</div>
                    @endif
                </div>

                <div class="p-3 rounded-lg bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-900 space-y-1">
                    <div class="font-bold text-red-800 dark:text-red-300">
                        {{ __('Removed:') }} {{ __('Question') }} {{ $cappingLimit + 1 }} {{ __('to Question') }} {{ $cappingTotalAdded }} ({{ $cappingExcessCount }} {{ __('excess questions') }})
                    </div>
                    @if ($cappingFirstRemovedText)
                        <div class="text-xs text-red-700 dark:text-red-400"><strong>{{ __('Starts removing at Q') }}{{ $cappingLimit + 1 }}:</strong> {{ $cappingFirstRemovedText }}</div>
                    @endif
                    <div class="text-xs text-red-600 dark:text-red-400">
                        {{ __('All excess questions and their options will be permanently deleted.') }}
                    </div>
                </div>
            </div>

            <div class="flex gap-2 justify-end pt-3 border-t border-zinc-100 dark:border-zinc-800">
                <flux:button wire:click="$set('showCapModal', false)">{{ __('Cancel') }}</flux:button>
                <flux:button variant="danger" wire:click="executeCapQuestions">{{ __('Cap & Remove Excess') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>