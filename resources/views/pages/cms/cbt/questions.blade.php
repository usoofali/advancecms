<?php

use App\Models\CbtExam;
use App\Models\CbtQuestion;
use App\Models\CbtOption;
use App\Models\Department;
use App\Models\Course;
use App\Models\AcademicSession;
use App\Models\Program;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Services\ActivityLogger;

new #[Layout('layouts.app')] #[Title('CBT Questions Bank')] class extends Component {
    use WithPagination, WithFileUploads;

    public $selectedExamId = '';
    public bool $showModal = false;
    public bool $showImportModal = false;
    public bool $showDeleteModal = false;
    public bool $showPurgeModal = false;
    public $questionToDelete = null;
    public $editingId = null;

    public string $question_text = '';
    public string $type = 'single';
    public int $correct_index = 0;
    public array $options = [];

    // CSV Import
    public $csvFile;

    // Filters
    public $filter_session_id = '';
    public $filter_program_id = '';
    public $filter_level = '';

    public function updatedFilterSessionId(): void
    {
        $this->selectedExamId = '';
        $this->resetPage();
    }

    public function updatedFilterProgramId(): void
    {
        $this->selectedExamId = '';
        $this->resetPage();
    }

    public function updatedFilterLevel(): void
    {
        $this->selectedExamId = '';
        $this->resetPage();
    }

    public function updatedSelectedExamId(): void
    {
        $this->resetPage();
    }

    public function mount(): void
    {
        Gate::authorize('cbt_questions.view');
        $this->resetOptions();
    }

    public function resetOptions(): void
    {
        $this->correct_index = 0;
        $this->options = [
            ['text' => '', 'is_correct' => false],
            ['text' => '', 'is_correct' => false],
            ['text' => '', 'is_correct' => false],
            ['text' => '', 'is_correct' => false],
        ];
        $this->options[$this->correct_index]['is_correct'] = true;
    }

    /**
     * Authorize access to a given CBT exam based on user role and department/course scope.
     */
    private function authorizeExamAccess(CbtExam $exam): ?string
    {
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isInstAdmin = $user->hasRole('Institutional Admin');
        $scopedDeptIds = array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        ));
        $isRestrictedLecturer = ! $isSuperAdmin && ! $isInstAdmin && empty($scopedDeptIds);

        if ($isRestrictedLecturer) {
            $isAllocated = DB::table('course_allocations')
                ->where('user_id', $user->id)
                ->where('course_id', $exam->course_id)
                ->exists();
            if (! $isAllocated) {
                return 'You do not have access to this examination.';
            }
        } elseif (! empty($scopedDeptIds)) {
            $course = Course::find($exam->course_id);
            if ($course && ! in_array($course->department_id, $scopedDeptIds)) {
                return 'This examination belongs to a course outside your department.';
            }
        }

        return null;
    }

    /**
     * Convert CSV correct answer column (1-4 or A-D, case-insensitive) into a 0-based option index.
     */
    private function normalizeCorrectIndex(mixed $rawValue): int
    {
        $normalized = strtoupper(rtrim(trim((string) $rawValue), '.)'));

        $letterMap = [
            'A' => 1,
            'B' => 2,
            'C' => 3,
            'D' => 4,
        ];

        if (isset($letterMap[$normalized])) {
            return $letterMap[$normalized] - 1;
        }

        return ((int) $normalized) - 1;
    }

    public function addOption(): void
    {
        $this->options[] = ['text' => '', 'is_correct' => false];
    }

    public function removeOption($index): void
    {
        unset($this->options[$index]);
        $this->options = array_values($this->options);
    }

    public function save(): void
    {
        if ($this->editingId) {
            Gate::authorize('cbt_questions.edit');
        } else {
            Gate::authorize('cbt_questions.create');
        }

        $this->validate([
            'selectedExamId' => [
                'required',
                'exists:cbt_exams,id',
                function ($attribute, $value, $fail) {
                    $exam = CbtExam::find($value);
                    if ($exam) {
                        $denial = $this->authorizeExamAccess($exam);
                        if ($denial !== null) {
                            $fail($denial);
                        }
                    }
                },
            ],
            'question_text' => 'required|string',
            'options.*.text' => 'required|string',
        ]);

        $limitExceeded = false;
        $examLimit = 0;

        DB::transaction(function () use (&$limitExceeded, &$examLimit) {
            $exam = CbtExam::where('id', $this->selectedExamId)->lockForUpdate()->firstOrFail();
            $examLimit = (int) $exam->total_questions;

            if (! $this->editingId) {
                $currentCount = CbtQuestion::where('cbt_exam_id', $exam->id)->count();
                if ($currentCount >= $examLimit) {
                    $limitExceeded = true;

                    return;
                }
            }

            $data = [
                'cbt_exam_id' => $this->selectedExamId,
                'question_text' => $this->question_text,
                'type' => $this->type,
                'marks' => 1,
            ];

            if ($this->editingId) {
                $question = CbtQuestion::findOrFail($this->editingId);
                $question->update($data);
                $question->options()->delete();
            } else {
                $data['uuid'] = (string) Str::uuid();
                $question = CbtQuestion::create($data);
            }

            foreach ($this->options as $index => $optionData) {
                $question->options()->create([
                    'uuid' => (string) Str::uuid(),
                    'option_text' => $optionData['text'],
                    'is_correct' => ($index === (int) $this->correct_index),
                ]);
            }

            ActivityLogger::log(
                action: $this->editingId ? 'updated' : 'created',
                module: 'CBT',
                description: ($this->editingId ? 'Updated' : 'Created').' CBT question in bank',
                subject: $question,
                subjectLabel: Str::limit(strip_tags($this->question_text), 50)
            );
        });

        if ($limitExceeded) {
            $msg = "Cannot add more questions: this examination is limited to {$examLimit} question(s).";
            $this->addError('question_text', $msg);
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $msg,
            ]);

            return;
        }

        $this->showModal = false;
        $this->reset(['editingId', 'question_text']);
        $this->resetOptions();

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Question saved successfully.',
        ]);
    }

    public function importCsv(): void
    {
        if (Gate::allows('cbt_questions.import')) {
            Gate::authorize('cbt_questions.import');
        } else {
            Gate::authorize('cbt_questions.view');
        }

        $this->validate([
            'selectedExamId' => [
                'required',
                'exists:cbt_exams,id',
                function ($attribute, $value, $fail) {
                    $exam = CbtExam::find($value);
                    if ($exam) {
                        $denial = $this->authorizeExamAccess($exam);
                        if ($denial !== null) {
                            $fail($denial);
                        }
                    }
                },
            ],
            'csvFile' => 'required|file|mimes:csv,txt|max:1024',
        ]);

        $path = $this->csvFile->getRealPath();
        $file = fopen($path, 'r');

        // Skip header
        fgetcsv($file);

        $importCount = 0;
        $skippedOverLimit = 0;
        $examLimit = 0;
        $alreadyFull = false;

        DB::transaction(function () use ($file, &$importCount, &$skippedOverLimit, &$examLimit, &$alreadyFull) {
            $exam = CbtExam::where('id', $this->selectedExamId)->lockForUpdate()->firstOrFail();
            $examLimit = (int) $exam->total_questions;
            $currentCount = CbtQuestion::where('cbt_exam_id', $exam->id)->count();
            $remainingSlots = max(0, $examLimit - $currentCount);

            if ($remainingSlots === 0) {
                $alreadyFull = true;

                return;
            }

            while (($row = fgetcsv($file)) !== false) {
                // Expected: Question Text, Opt1, Opt2, Opt3, Opt4, Correct Index (1-4), Marks
                if (count($row) < 6) {
                    continue;
                }

                if ($importCount >= $remainingSlots) {
                    $skippedOverLimit++;

                    continue;
                }

                // Ensure all columns in the row are valid UTF-8
                $row = array_map(function ($value) {
                    if ($value === null) {
                        return null;
                    }
                    if (! mb_check_encoding($value, 'UTF-8')) {
                        $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
                    }

                    return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }, $row);

                $qText = $row[0];
                $opts = [$row[1], $row[2], $row[3], $row[4]];
                $correctIdx = $this->normalizeCorrectIndex($row[5]);

                $question = CbtQuestion::create([
                    'uuid' => (string) Str::uuid(),
                    'cbt_exam_id' => $this->selectedExamId,
                    'question_text' => $qText,
                    'type' => 'single',
                    'marks' => 1,
                ]);

                foreach ($opts as $idx => $optText) {
                    if (empty($optText)) {
                        continue;
                    }
                    $question->options()->create([
                        'uuid' => (string) Str::uuid(),
                        'option_text' => $optText,
                        'is_correct' => ($idx === $correctIdx),
                    ]);
                }
                $importCount++;
            }
        });

        fclose($file);

        if ($alreadyFull) {
            $msg = "Question bank is already full ({$examLimit}/{$examLimit}). Delete questions or increase the exam limit before importing.";
            $this->addError('csvFile', $msg);
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $msg,
            ]);

            return;
        }

        $this->showImportModal = false;
        $this->reset('csvFile');

        ActivityLogger::log(
            action: 'imported',
            module: 'CBT',
            description: "Bulk imported {$importCount} CBT questions from CSV",
            subject: CbtExam::find($this->selectedExamId)
        );

        $notifyMsg = $skippedOverLimit > 0
            ? "Imported {$importCount} question(s). Exam limit of {$examLimit} reached; {$skippedOverLimit} extra row(s) were skipped."
            : "Successfully imported {$importCount} questions.";

        $this->dispatch('notify', [
            'type' => $skippedOverLimit > 0 ? 'warning' : 'success',
            'message' => $notifyMsg,
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        if (Gate::allows('cbt_questions.export')) {
            Gate::authorize('cbt_questions.export');
        } else {
            Gate::authorize('cbt_questions.view');
        }

        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isInstAdmin = $user->hasRole('Institutional Admin');
        $scopedDeptIds = array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        ));
        $isRestrictedLecturer = !$isSuperAdmin && !$isInstAdmin && empty($scopedDeptIds);

        $this->validate([
            'selectedExamId' => [
                'required',
                'exists:cbt_exams,id',
                function ($attribute, $value, $fail) use ($isRestrictedLecturer, $user, $scopedDeptIds) {
                    $exam = CbtExam::find($value);
                    if ($exam) {
                        if ($isRestrictedLecturer) {
                            $isAllocated = DB::table('course_allocations')
                                ->where('user_id', $user->id)
                                ->where('course_id', $exam->course_id)
                                ->exists();
                            if (!$isAllocated) {
                                $fail('You do not have access to this examination.');
                            }
                        } elseif (!empty($scopedDeptIds)) {
                            $course = Course::find($exam->course_id);
                            if ($course && !in_array($course->department_id, $scopedDeptIds)) {
                                $fail('This examination belongs to a course outside your department.');
                            }
                        }
                    }
                }
            ],
        ]);

        $exam = CbtExam::findOrFail($this->selectedExamId);
        $questions = CbtQuestion::where('cbt_exam_id', $this->selectedExamId)->with('options')->get();

        $filename = 'cbt_questions_' . Str::slug($exam->title ?: 'exam') . '_' . now()->format('YmdHis') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($questions, $exam) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Question Text', 'Option 1', 'Option 2', 'Option 3', 'Option 4', 'Correct Index']);

            foreach ($questions as $q) {
                $options = $q->options->values();
                $correctIdx = 1;
                foreach ($options as $idx => $opt) {
                    if ($opt->is_correct) {
                        $correctIdx = $idx + 1;
                        break;
                    }
                }

                fputcsv($file, [
                    $q->question_text,
                    $options->get(0)?->option_text ?? '',
                    $options->get(1)?->option_text ?? '',
                    $options->get(2)?->option_text ?? '',
                    $options->get(3)?->option_text ?? '',
                    $correctIdx,
                ]);
            }
            fclose($file);

            ActivityLogger::log(
                action: 'exported',
                module: 'CBT',
                description: "Exported CBT question bank to CSV for exam #{$this->selectedExamId}",
                subject: $exam
            );
        };

        return response()->stream($callback, 200, $headers);
    }

    public function edit($id): void
    {
        Gate::authorize('cbt_questions.edit');

        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isInstAdmin = $user->hasRole('Institutional Admin');
        $scopedDeptIds = array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        ));
        $isRestrictedLecturer = !$isSuperAdmin && !$isInstAdmin && empty($scopedDeptIds);

        if ($isRestrictedLecturer) {
            $isAllocated = DB::table('course_allocations')
                ->where('user_id', $user->id)
                ->where('course_id', function ($query) use ($id) {
                    $query->select('cbt_exams.course_id')
                        ->from('cbt_exams')
                        ->join('cbt_questions', 'cbt_questions.cbt_exam_id', '=', 'cbt_exams.id')
                        ->where('cbt_questions.id', $id)
                        ->limit(1);
                })
                ->exists();
            if (!$isAllocated) {
                abort(403, 'Unauthorized action.');
            }
        } elseif (!empty($scopedDeptIds)) {
            $question = CbtQuestion::find($id);
            if ($question) {
                $exam = CbtExam::find($question->cbt_exam_id);
                if ($exam) {
                    $course = Course::find($exam->course_id);
                    if ($course && !in_array($course->department_id, $scopedDeptIds)) {
                        abort(403, 'Unauthorized action.');
                    }
                }
            }
        }

        $question = CbtQuestion::with('options')->findOrFail($id);
        $this->editingId = $question->id;
        $this->question_text = $question->question_text;
        $this->type = $question->type;

        $this->options = $question->options->map(fn($o) => [
            'text' => $o->option_text,
            'is_correct' => (bool) $o->is_correct,
        ])->toArray();

        foreach ($this->options as $idx => $opt) {
            if ($opt['is_correct']) {
                $this->correct_index = $idx;
                break;
            }
        }

        $this->showModal = true;
    }

    public function confirmDelete($id): void
    {
        Gate::authorize('cbt_questions.delete');
        $this->questionToDelete = $id;
        $this->showDeleteModal = true;
    }

    public function delete(): void
    {
        Gate::authorize('cbt_questions.delete');

        if (!$this->questionToDelete) return;
        $id = $this->questionToDelete;

        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isInstAdmin = $user->hasRole('Institutional Admin');
        $scopedDeptIds = array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        ));
        $isRestrictedLecturer = !$isSuperAdmin && !$isInstAdmin && empty($scopedDeptIds);

        if ($isRestrictedLecturer) {
            $isAllocated = DB::table('course_allocations')
                ->where('user_id', $user->id)
                ->where('course_id', function ($query) use ($id) {
                    $query->select('cbt_exams.course_id')
                        ->from('cbt_exams')
                        ->join('cbt_questions', 'cbt_questions.cbt_exam_id', '=', 'cbt_exams.id')
                        ->where('cbt_questions.id', $id)
                        ->limit(1);
                })
                ->exists();
            if (!$isAllocated) {
                abort(403, 'Unauthorized action.');
            }
        } elseif (!empty($scopedDeptIds)) {
            $question = CbtQuestion::find($id);
            if ($question) {
                $exam = CbtExam::find($question->cbt_exam_id);
                if ($exam) {
                    $course = Course::find($exam->course_id);
                    if ($course && !in_array($course->department_id, $scopedDeptIds)) {
                        abort(403, 'Unauthorized action.');
                    }
                }
            }
        }

        $question = CbtQuestion::find($id);
        $qLabel = $question ? Str::limit(strip_tags($question->question_text), 50) : "Question #{$id}";
        CbtQuestion::findOrFail($id)->delete();

        ActivityLogger::log(
            action: 'deleted',
            module: 'CBT',
            description: "Deleted CBT question: {$qLabel}",
            subjectLabel: $qLabel
        );
        
        $this->showDeleteModal = false;
        $this->questionToDelete = null;

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Question deleted successfully.',
        ]);
    }

    public function confirmPurgeAll(): void
    {
        Gate::authorize('cbt_questions.delete');

        if (! $this->selectedExamId) {
            return;
        }

        $exam = CbtExam::findOrFail($this->selectedExamId);
        $denial = $this->authorizeExamAccess($exam);
        if ($denial !== null) {
            abort(403, $denial);
        }

        $this->showPurgeModal = true;
    }

    public function purgeAllQuestions(): void
    {
        Gate::authorize('cbt_questions.delete');

        if (! $this->selectedExamId) {
            return;
        }

        $exam = CbtExam::findOrFail($this->selectedExamId);
        $denial = $this->authorizeExamAccess($exam);
        if ($denial !== null) {
            abort(403, $denial);
        }

        $deletedCount = 0;

        DB::transaction(function () use ($exam, &$deletedCount): void {
            $questionIds = CbtQuestion::where('cbt_exam_id', $exam->id)->pluck('id');
            $deletedCount = $questionIds->count();

            if ($deletedCount > 0) {
                CbtOption::whereIn('cbt_question_id', $questionIds)->delete();
                CbtQuestion::whereIn('id', $questionIds)->delete();
            }
        });

        ActivityLogger::log(
            action: 'deleted',
            module: 'CBT',
            description: "Purged all {$deletedCount} CBT question(s) from exam: {$exam->title}",
            subject: $exam,
            subjectLabel: $exam->title
        );

        $this->showPurgeModal = false;
        $this->resetPage();

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => "Deleted all {$deletedCount} question(s) from this examination.",
        ]);
    }

    public function with(): array
    {
        $instId = auth()->user()->institution_id;
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isInstAdmin = $user->hasRole('Institutional Admin');
        $scopedDeptIds = array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        ));
        $isRestrictedLecturer = !$isSuperAdmin && !$isInstAdmin && empty($scopedDeptIds);

        $currentExam = $this->selectedExamId ? CbtExam::find($this->selectedExamId) : null;
        $addedCount = $this->selectedExamId ? CbtQuestion::where('cbt_exam_id', $this->selectedExamId)->count() : 0;

        return [
            'sessions' => AcademicSession::all(),
            'programs' => Program::where('institution_id', $instId)->get(),
            'exams' => CbtExam::with(['course.program'])
                ->where('institution_id', $instId)
                ->when($this->filter_session_id, fn($q) => $q->where('academic_session_id', $this->filter_session_id))
                ->when($this->filter_program_id, function ($q) {
                    $q->whereHas('course', function ($cq) {
                        $cq->where('program_id', $this->filter_program_id);
                    });
                })
                ->when($this->filter_level, function ($q) {
                    $q->whereHas('course', function ($cq) {
                        $cq->where('level', $this->filter_level);
                    });
                })
                ->when($isRestrictedLecturer, function ($q) use ($user) {
                    $q->whereIn('course_id', function ($sub) use ($user) {
                        $sub->select('course_id')
                            ->from('course_allocations')
                            ->where('user_id', $user->id);
                    });
                })
                ->when(!empty($scopedDeptIds), function ($q) use ($scopedDeptIds) {
                    $q->whereHas('course', function ($cq) use ($scopedDeptIds) {
                        $cq->whereIn('department_id', $scopedDeptIds);
                    });
                })
                ->latest()
                ->get(),
            'stats' => [
                'total_added' => $addedCount,
                'required' => $currentExam?->total_questions ?? 0,
                'remaining' => $currentExam ? max(0, $currentExam->total_questions - $addedCount) : 0,
                'is_ready' => $currentExam && $addedCount >= $currentExam->total_questions,
            ],
            'questions' => $this->selectedExamId
                ? CbtQuestion::where('cbt_exam_id', $this->selectedExamId)
                    ->with('options')
                    ->latest()
                    ->paginate(10)
                : collect(),
        ];
    }

}; ?>

<div class="p-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
        <div>
            <flux:heading size="xl">{{ __('Questions Bank') }}</flux:heading>
            <flux:subheading>{{ __('Manage question banks and answers for institutional CBT exams.') }}</flux:subheading>
        </div>
        @if($selectedExamId)
            <div class="flex flex-wrap items-center gap-2">
                @if($stats['is_ready'])
                    <flux:badge color="success" icon="check-circle">{{ __('Limit Reached') }} ({{ $stats['total_added'] }}/{{ $stats['required'] }})</flux:badge>
                @endif
                @canany(['cbt_questions.import', 'cbt_questions.view'])
                    <flux:button icon="arrow-up-tray" variant="subtle" wire:click="$set('showImportModal', true)" :disabled="$stats['is_ready']" class="flex-1 sm:flex-none">{{ __('Import CSV') }}</flux:button>
                @endcanany
                @canany(['cbt_questions.export', 'cbt_questions.view'])
                    <flux:button icon="arrow-down-tray" variant="subtle" wire:click="exportCsv" class="flex-1 sm:flex-none">{{ __('Export CSV') }}</flux:button>
                @endcanany
                @can('cbt_questions.delete')
                    @if($stats['total_added'] > 0)
                        <flux:button icon="trash" variant="danger" wire:click="confirmPurgeAll" class="flex-1 sm:flex-none">{{ __('Delete All') }}</flux:button>
                    @endif
                @endcan
                @can('cbt_questions.create')
                    <flux:button variant="primary" icon="plus" wire:click="$set('showModal', true)" :disabled="$stats['is_ready']" class="flex-1 sm:flex-none">{{ __('New Question') }}</flux:button>
                @endcan
            </div>
        @endif
    </div>

    <div class="mb-8">
        <flux:card class="p-0 overflow-hidden">
            <div class="p-6 bg-zinc-50 dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 space-y-6">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <flux:select label="{{ __('Academic Session') }}" wire:model.live="filter_session_id">
                        <option value="">{{ __('All Sessions') }}</option>
                        @foreach ($sessions as $session)
                            <option value="{{ $session->id }}">{{ $session->name }}</option>
                        @endforeach
                    </flux:select>

                    <flux:select label="{{ __('Program') }}" wire:model.live="filter_program_id">
                        <option value="">{{ __('All Programs') }}</option>
                        @foreach ($programs as $program)
                            <option value="{{ $program->id }}">{{ $program->name }}</option>
                        @endforeach
                    </flux:select>

                    <flux:select label="{{ __('Level') }}" wire:model.live="filter_level">
                        <option value="">{{ __('All Levels') }}</option>
                        @foreach ([100, 200, 300] as $lvl)
                            <option value="{{ $lvl }}">{{ $lvl }}</option>
                        @endforeach
                    </flux:select>
                </div>

                <flux:select label="{{ __('Target Examination') }}" wire:model.live="selectedExamId">
                    <option value="">{{ __('-- Choose an exam to manage --') }}</option>
                    @foreach ($exams as $exam)
                        <option value="{{ $exam->id }}">{{ $exam->title }} ({{ $exam->course?->course_code }}) - {{ $exam->course?->program?->acronym }} {{ $exam->course?->level }}L</option>
                    @endforeach
                </flux:select>
            </div>

            @if($selectedExamId)
                <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-zinc-200 dark:divide-zinc-800">
                    <div class="p-6">
                        <flux:text size="sm" class="uppercase tracking-wider font-bold text-zinc-500 mb-1">{{ __('Questions Added') }}</flux:text>
                        <div class="flex items-end gap-2">
                            <span class="text-3xl font-black">{{ $stats['total_added'] }}</span>
                            <span class="text-zinc-400 mb-1">/ {{ $stats['required'] }}</span>
                        </div>
                    </div>
                    <div class="p-6">
                        <flux:text size="sm" class="uppercase tracking-wider font-bold text-zinc-500 mb-1">{{ __('Readiness') }}</flux:text>
                        <div>
                            @if($stats['is_ready'])
                                <flux:badge color="success" size="lg" icon="check-circle">{{ __('Bank Ready') }}</flux:badge>
                            @else
                                <flux:badge color="orange" size="lg" icon="exclamation-triangle">{{ __('Incomplete') }}</flux:badge>
                            @endif
                        </div>
                    </div>
                    <div class="p-6">
                        <flux:text size="sm" class="uppercase tracking-wider font-bold text-zinc-500 mb-1">{{ __('Completion') }}</flux:text>
                        @php $progress = $stats['required'] > 0 ? min(100, ($stats['total_added'] / $stats['required']) * 100) : 0; @endphp
                        <div class="w-full bg-zinc-200 dark:bg-zinc-700 h-2 rounded-full mt-3 overflow-hidden">
                            <div class="bg-blue-600 h-full transition-all duration-500" style="width: {{ $progress }}%"></div>
                        </div>
                        <flux:text size="xs" class="mt-1 text-zinc-500">{{ round($progress) }}% {{ __('of minimum bank requirement') }}</flux:text>
                    </div>
                </div>
            @endif
        </flux:card>
    </div>

    @if($selectedExamId)
        <div class="space-y-4">
            <div class="flex items-center justify-between">
                <flux:heading size="lg">{{ __('Question List') }}</flux:heading>
            </div>
            
            <flux:table :paginate="$questions">
                <flux:table.columns>
                    <flux:table.column>{{ __('Question Content') }}</flux:table.column>
                    <flux:table.column>{{ __('Options & Answers') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($questions as $q)
                        <flux:table.row :key="$q->id">
                            <flux:table.cell class="max-w-md">
                                <div class="text-zinc-900 dark:text-white font-medium mb-1 line-clamp-2" title="{{ strip_tags($q->question_text) }}">
                                    {{ strip_tags($q->question_text) }}
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="grid grid-cols-2 gap-1 min-w-[300px]">
                                    @foreach($q->options as $option)
                                        <div class="flex items-center gap-2 text-xs">
                                            @if($option->is_correct)
                                                <flux:icon icon="check-circle" variant="mini" class="size-3 text-green-500" />
                                            @else
                                                <div class="size-3 rounded-full border-2 border-zinc-300"></div>
                                            @endif
                                            <span class="{{ $option->is_correct ? 'font-bold text-zinc-900 dark:text-white' : 'text-zinc-500' }} truncate max-w-[120px]">
                                                {{ $option->option_text }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex gap-2">
                                    @can('cbt_questions.edit')
                                        <flux:button variant="ghost" size="sm" icon="pencil-square" wire:click="edit({{ $q->id }})" />
                                    @endcan
                                    @can('cbt_questions.delete')
                                        <flux:button variant="ghost" size="sm" icon="trash" color="red" wire:click="confirmDelete({{ $q->id }})" />
                                    @endcan
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="4" class="text-center py-20 text-zinc-500">
                                <flux:icon icon="document-magnifying-glass" class="size-12 mx-auto mb-4 opacity-20" />
                                <p>{{ __('No questions found in the bank for this exam.') }}</p>
                                <flux:button variant="ghost" size="sm" wire:click="$set('showModal', true)">{{ __('Add your first question') }}</flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    @else
        <div class="flex flex-col items-center justify-center py-32 bg-zinc-50 dark:bg-zinc-900/50 rounded-2xl border-2 border-dashed border-zinc-200 dark:border-zinc-800">
            <div class="p-4 bg-white dark:bg-zinc-800 rounded-full shadow-sm mb-6">
                <flux:icon icon="academic-cap" class="size-12 text-blue-500" />
            </div>
            <flux:heading size="lg">{{ __('Select an Examination') }}</flux:heading>
            <flux:text class="text-zinc-500 max-w-xs text-center mt-2">{{ __('Please choose a target exam from the dropdown above to manage its question bank.') }}</flux:text>
        </div>
    @endif

    {{-- Add/Edit Modal --}}
    <flux:modal wire:model="showModal" class="w-full max-w-4xl">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? __('Update Question') : __('Create New Question') }}</flux:heading>
                <flux:subheading>{{ __('Define the question content and the correct response.') }}</flux:subheading>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-5 gap-8">
                <div class="md:col-span-3 space-y-6">
                    <flux:textarea label="{{ __('Question Text') }}" wire:model="question_text" rows="8" placeholder="{{ __('Type the question content here...') }}" />
                </div>

                <div class="md:col-span-2 space-y-4">
                    <div class="flex items-center justify-between">
                        <flux:label>{{ __('Options') }}</flux:label>
                        <flux:button variant="ghost" size="xs" icon="plus" wire:click="addOption">{{ __('Add') }}</flux:button>
                    </div>

                    <div class="space-y-3 max-h-[400px] overflow-y-auto pr-2">
                        <flux:radio.group wire:model="correct_index">
                            @foreach($options as $index => $option)
                                <div class="group relative flex items-start gap-2 bg-zinc-50 dark:bg-zinc-900 p-3 rounded-lg border border-zinc-200 dark:border-zinc-800 mb-3" wire:key="option-{{ $index }}">
                                    <div class="mt-2">
                                        <flux:radio value="{{ $index }}" />
                                    </div>
                                    <flux:textarea class="flex-1 bg-transparent border-none focus:ring-0 p-0 text-sm" wire:model="options.{{ $index }}.text" placeholder="{{ __('Option text...') }}" rows="2" />
                                    
                                    @if(count($options) > 2)
                                        <button type="button" wire:click="removeOption({{ $index }})" class="opacity-0 group-hover:opacity-100 transition-opacity absolute -right-2 -top-2 bg-red-100 text-red-600 rounded-full p-1 shadow-sm">
                                            <flux:icon icon="x-mark" variant="mini" class="size-3" />
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        </flux:radio.group>
                    </div>
                    <flux:text size="xs" class="text-zinc-500 italic">{{ __('Click the radio button to mark as correct.') }}</flux:text>
                </div>
            </div>

            <div class="flex gap-2 justify-end pt-4 border-t border-zinc-100 dark:border-zinc-800">
                <flux:button wire:click="showModal = false">{{ __('Cancel') }}</flux:button>
                <flux:button variant="primary" type="submit">{{ __('Save to Bank') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Import Modal --}}
    <flux:modal wire:model="showImportModal" class="w-full max-w-lg">
        <form wire:submit="importCsv" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Import Question Bank') }}</flux:heading>
                <flux:subheading>{{ __('Upload a CSV file to bulk add questions to this exam.') }}</flux:subheading>
            </div>

            <div class="p-6 border-2 border-dashed border-zinc-200 dark:border-zinc-800 rounded-2xl bg-zinc-50 dark:bg-zinc-900 flex flex-col items-center text-center">
                <flux:icon icon="arrow-up-tray" class="size-10 text-zinc-400 mb-4" />
                <input type="file" wire:model="csvFile" class="block w-full text-sm text-zinc-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100" />
                @error('csvFile') <flux:text color="danger" size="xs" class="mt-2">{{ $message }}</flux:text> @enderror
            </div>

            <div class="space-y-3">
                <flux:text size="sm" class="font-bold">{{ __('CSV Template Requirements:') }}</flux:text>
                @if($selectedExamId)
                    <flux:text size="xs" class="text-blue-600 dark:text-blue-400 font-medium">
                        {{ __('Remaining capacity:') }} {{ $stats['remaining'] }} {{ __('of') }} {{ $stats['required'] }} {{ __('questions') }}.
                    </flux:text>
                @endif
                <ul class="text-xs text-zinc-500 space-y-1 list-disc pl-4">
                    <li>{{ __('Column 1: Question Text') }}</li>
                    <li>{{ __('Column 2-5: Option 1, 2, 3, 4') }}</li>
                    <li>{{ __('Column 6: Correct Answer (1, 2, 3, 4 or A, B, C, D)') }}</li>
                </ul>
            </div>

            <div class="flex gap-2 justify-end">
                <flux:button wire:click="showImportModal = false">{{ __('Cancel') }}</flux:button>
                <flux:button variant="primary" type="submit" wire:loading.attr="disabled">
                    <span wire:loading.remove>{{ __('Begin Import') }}</span>
                    <span wire:loading>{{ __('Processing...') }}</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete Modal --}}
    <flux:modal wire:model="showDeleteModal" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete Question') }}</flux:heading>
                <flux:subheading>
                    <p class="mt-1">{{ __('Are you sure you want to delete this question? This action cannot be undone.') }}</p>
                </flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="delete">{{ __('Delete Question') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Purge All Questions Modal --}}
    <flux:modal wire:model="showPurgeModal" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete All Questions') }}</flux:heading>
                <flux:subheading>
                    <p class="mt-1">
                        {{ __('Are you sure you want to permanently delete all :count question(s) in this examination? This action cannot be undone.', ['count' => $stats['total_added']]) }}
                    </p>
                </flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="purgeAllQuestions">{{ __('Delete All Questions') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
