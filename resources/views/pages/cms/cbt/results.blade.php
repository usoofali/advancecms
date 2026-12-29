<?php

use App\Models\CbtResultStaging;
use App\Models\Result;
use App\Services\GradingService;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Examination Results Review')] class extends Component {
    use WithPagination;

    public $selectedResultId = null;
    public bool $showReviewModal = false;
    public string $filter_session_id = '';
    public string $filter_exam_id = '';
    public string $filter_program_id = '';
    public string $filter_level = '';
    
    #[\Livewire\Attributes\Url]
    public string $filter_status = 'pending';
    
    public array $selectedResults = [];
    public bool $selectAll = false;
    public bool $showApproveAllModal = false;

    // Individual moderation state
    public bool $showModerateModal = false;
    public $moderatingResultId = null;
    public string $moderatingStudentName = '';
    public string $moderatingExamTitle = '';
    public float $moderatingCurrentRaw = 0;
    public int $moderatingMaxQuestions = 0;
    public string $moderatingCurrentStatus = 'pending';
    public string $moderateMode = 'set_raw';
    public float|string $moderateValue = 0;
    public string $moderateReason = '';

    // Batch moderation state
    public bool $showMassModerateModal = false;
    public string $massModerateTarget = 'selected';
    public string $massModerateMode = 'raw_delta';
    public float|string $massModerateDelta = 0;
    public string $massModerateReason = '';
    public int $massModerateCount = 0;

    // Deletion state
    public bool $showDeleteModal = false;
    public $deletingResultId = null;
    public string $deletingStudentName = '';
    public string $deletingExamTitle = '';
    public string $deletingStatus = 'pending';
    public float $deletingWeightedScore = 0;
    public bool $alsoRevertOfficialResult = true;

    public bool $showMassDeleteModal = false;
    public int $massDeleteCount = 0;
    public int $massDeleteApprovedCount = 0;
    public bool $massRevertOfficialResults = true;

    /**
     * Resolve role-based scoping for CBT results.
     *
     * @return array{instId: int|null, isRestrictedLecturer: bool, scopedDeptIds: array<int, int>}
     */
    private function accessScope(): array
    {
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isInstAdmin = $user->hasRole('Institutional Admin');
        $scopedDeptIds = array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', \App\Models\Department::class),
            $user->getScopedModelIds('Academic Secretary', \App\Models\Department::class),
            $user->getScopedModelIds('Exam Officer', \App\Models\Department::class)
        ));

        return [
            'instId' => $user->institution_id,
            'isRestrictedLecturer' => ! $isSuperAdmin && ! $isInstAdmin && empty($scopedDeptIds),
            'scopedDeptIds' => $scopedDeptIds,
        ];
    }

    /**
     * Ensure the current user can access and act on a staged CBT result.
     */
    private function authorizeStagingAccess(CbtResultStaging $staging): void
    {
        $staging->loadMissing('exam.course');
        $exam = $staging->exam;
        $scope = $this->accessScope();

        if (! $exam || ($scope['instId'] && (int) $exam->institution_id !== (int) $scope['instId'])) {
            abort(403, 'Unauthorized action.');
        }

        if ($scope['isRestrictedLecturer']) {
            $isAllocated = DB::table('course_allocations')
                ->where('user_id', auth()->id())
                ->where('course_id', $exam->course_id)
                ->exists();

            if (! $isAllocated) {
                abort(403, 'Unauthorized action.');
            }
        } elseif (! empty($scope['scopedDeptIds'])) {
            $course = $exam->course;
            if ($course && ! in_array($course->department_id, $scope['scopedDeptIds'])) {
                abort(403, 'Unauthorized action.');
            }
        }
    }

    public function updatedFilterSessionId(): void
    {
        $this->filter_exam_id = '';
        $this->resetPage();
        $this->selectedResults = [];
        $this->selectAll = false;
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
        $this->selectedResults = [];
        $this->selectAll = false;
    }

    public function updatedFilterProgramId(): void
    {
        $this->filter_exam_id = '';
        $this->resetPage();
        $this->selectedResults = [];
        $this->selectAll = false;
    }

    public function updatedFilterLevel(): void
    {
        $this->filter_exam_id = '';
        $this->resetPage();
        $this->selectedResults = [];
        $this->selectAll = false;
    }

    public function mount(): void
    {
        Gate::authorize('cbt_results.view');
    }

    public function updatedSelectAll($value): void
    {
        if ($value) {
            $this->selectedResults = $this->getResultsQuery()->pluck('id')->mapWithKeys(fn($id) => [$id => true])->toArray();
        } else {
            $this->selectedResults = [];
        }
    }

    public function updatedFilterExamId(): void
    {
        $this->resetPage();
        $this->selectedResults = [];
        $this->selectAll = false;
    }

    public function review($id): void
    {
        Gate::authorize('cbt_results.review');
        $staging = CbtResultStaging::findOrFail($id);
        $this->authorizeStagingAccess($staging);
        $this->selectedResultId = $id;
        $this->showReviewModal = true;
    }

    public function approve($id): void
    {
        Gate::authorize('cbt_results.approve');
        $staging = CbtResultStaging::findOrFail($id);
        $this->authorizeStagingAccess($staging);
        $this->processApproval($id);

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Result Finalized and committed to academic records.',
        ]);

        if ($this->selectedResultId == $id) {
            $this->showReviewModal = false;
        }
    }

    public function approveAllForExam(): void
    {
        Gate::authorize('cbt_results.mass_action');
        if (! $this->filter_exam_id) {
            return;
        }

        $pendingResults = $this->getResultsQuery()
            ->where('cbt_exam_id', $this->filter_exam_id)
            ->where('status', 'pending')
            ->get();

        if ($pendingResults->isEmpty()) {
            $this->dispatch('notify', ['type' => 'info', 'message' => 'No pending results found for this exam.']);

            return;
        }

        foreach ($pendingResults as $staging) {
            $this->processApproval($staging->id);
        }

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'Batch Success: '.$pendingResults->count().' results approved for this examination.',
        ]);

        $this->showApproveAllModal = false;
    }

    public function massApprove(): void
    {
        Gate::authorize('cbt_results.mass_action');
        $ids = array_keys(array_filter($this->selectedResults));

        if (empty($ids)) {
            $this->dispatch('notify', ['type' => 'warning', 'message' => 'No results selected.']);

            return;
        }

        $approvedCount = 0;
        $stagings = CbtResultStaging::whereIn('id', $ids)->get();
        foreach ($stagings as $staging) {
            $this->authorizeStagingAccess($staging);
            if ($staging->status !== 'approved') {
                $this->processApproval($staging->id);
                $approvedCount++;
            }
        }

        $this->selectedResults = [];
        $this->selectAll = false;
        $this->dispatch('notify', [
            'type' => 'success',
            'message' => "{$approvedCount} result(s) have been finalized and approved.",
        ]);
    }

    /**
     * Sync a staged CBT score into the official Result table and re-grade.
     */
    protected function syncOfficialResultFromStaging(CbtResultStaging $staging, bool $allowLower = false): void
    {
        $staging->loadMissing('exam');
        $exam = $staging->exam;

        $result = Result::firstOrNew([
            'student_id' => $staging->student_id,
            'course_id' => $exam->course_id,
            'academic_session_id' => $exam->academic_session_id,
            'semester_id' => $exam->semester_id,
        ]);

        $result->institution_id = $exam->institution_id;
        $weightedExamScore = round(((float) $staging->score_raw / max(1, (int) $exam->total_questions)) * 70, 2);

        $result->exam_score = $allowLower
            ? $weightedExamScore
            : max((float) ($result->exam_score ?? 0), $weightedExamScore);
        $result->ca_score = $result->ca_score ?? 0;

        (new GradingService)->grade($result);
    }

    /**
     * Revert or recalculate the official Result record when an approved staged CBT result is deleted.
     */
    protected function revertOfficialResultFromStaging(CbtResultStaging $staging): void
    {
        $staging->loadMissing('exam');
        $exam = $staging->exam;
        if (! $exam) {
            return;
        }

        $result = Result::query()
            ->where('student_id', $staging->student_id)
            ->where('course_id', $exam->course_id)
            ->where('academic_session_id', $exam->academic_session_id)
            ->where('semester_id', $exam->semester_id)
            ->first();

        if (! $result) {
            return;
        }

        $remainingHighestRaw = CbtResultStaging::query()
            ->where('cbt_exam_id', $staging->cbt_exam_id)
            ->where('student_id', $staging->student_id)
            ->where('id', '!=', $staging->id)
            ->where('status', 'approved')
            ->max('score_raw');

        if ($remainingHighestRaw !== null) {
            $result->exam_score = round(((float) $remainingHighestRaw / max(1, (int) $exam->total_questions)) * 70, 2);
            (new GradingService)->grade($result);

            return;
        }

        if ((float) ($result->ca_score ?? 0) <= 0) {
            $result->delete();

            return;
        }

        $result->exam_score = 0;
        (new GradingService)->grade($result);
    }

    protected function processApproval($id): void
    {
        $staging = CbtResultStaging::findOrFail($id);
        if ($staging->status === 'approved') {
            return;
        }

        DB::transaction(function () use ($staging) {
            $this->syncOfficialResultFromStaging($staging, allowLower: false);

            $staging->update([
                'status' => 'approved',
                'processed_at' => now(),
            ]);

            ActivityLogger::log(
                action: 'approved',
                module: 'CBT',
                description: "Approved CBT result for student #{$staging->student_id} (Score: {$staging->score_raw})",
                subject: $staging
            );
        });
    }

    public function reject($id): void
    {
        Gate::authorize('cbt_results.reject');
        $staging = CbtResultStaging::findOrFail($id);
        $this->authorizeStagingAccess($staging);
        $staging->update(['status' => 'rejected']);

        ActivityLogger::log(
            action: 'rejected',
            module: 'CBT',
            description: "Rejected staged CBT result #{$id}",
            subject: $staging
        );

        $this->showReviewModal = false;
        $this->dispatch('notify', [
            'type' => 'danger',
            'message' => 'Result Discarded: The staged record was marked as rejected.',
        ]);
    }

    public function openModerateModal($id): void
    {
        Gate::authorize('cbt_results.approve');
        $staging = CbtResultStaging::with(['student', 'exam.course'])->findOrFail($id);
        $this->authorizeStagingAccess($staging);

        $this->moderatingResultId = $staging->id;
        $this->moderatingStudentName = ($staging->student?->full_name ?? 'Student').' ('.($staging->student?->matric_number ?? '').')';
        $this->moderatingExamTitle = ($staging->exam?->course?->course_code ? $staging->exam->course->course_code.' - ' : '').($staging->exam?->title ?? '');
        $this->moderatingCurrentRaw = (float) $staging->score_raw;
        $this->moderatingMaxQuestions = max(1, (int) ($staging->exam?->total_questions ?? 1));
        $this->moderatingCurrentStatus = (string) $staging->status;
        $this->moderateMode = 'set_raw';
        $this->moderateValue = (float) $staging->score_raw;
        $this->moderateReason = '';
        $this->resetErrorBag(['moderateValue', 'moderateReason']);
        $this->showModerateModal = true;
    }

    public function saveModeratedScore(): void
    {
        Gate::authorize('cbt_results.approve');

        if (! $this->moderatingResultId) {
            return;
        }

        $staging = CbtResultStaging::with('exam')->findOrFail($this->moderatingResultId);
        $this->authorizeStagingAccess($staging);

        $maxQ = max(1, (int) ($staging->exam?->total_questions ?? 1));

        $this->validate([
            'moderateMode' => 'required|in:set_raw,adjust_raw',
            'moderateValue' => $this->moderateMode === 'set_raw'
                ? "required|numeric|min:0|max:{$maxQ}"
                : 'required|numeric',
            'moderateReason' => 'nullable|string|max:255',
        ]);

        $oldRaw = (float) $staging->score_raw;
        $rawTarget = $this->moderateMode === 'set_raw'
            ? (float) $this->moderateValue
            : $oldRaw + (float) $this->moderateValue;

        $newRaw = round(max(0, min($maxQ, $rawTarget)), 2);
        $newPercent = round(($newRaw / $maxQ) * 100, 2);

        DB::transaction(function () use ($staging, $oldRaw, $newRaw, $newPercent) {
            $staging->update([
                'score_raw' => $newRaw,
                'score_percent' => $newPercent,
            ]);

            if ($staging->status === 'approved') {
                $this->syncOfficialResultFromStaging($staging->fresh('exam'), allowLower: true);
            }

            $reasonSuffix = trim($this->moderateReason) !== '' ? ' | Reason: '.trim($this->moderateReason) : '';
            ActivityLogger::log(
                action: 'moderated',
                module: 'CBT',
                description: "Moderated CBT score for student #{$staging->student_id}: {$oldRaw} -> {$newRaw}{$reasonSuffix}",
                subject: $staging
            );
        });

        $this->showModerateModal = false;
        $this->reset(['moderatingResultId', 'moderateReason']);

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => "Score updated from {$oldRaw} to {$newRaw} / {$maxQ}.",
        ]);
    }

    public function openMassModerateModal(string $target = 'selected'): void
    {
        Gate::authorize('cbt_results.mass_action');
        $this->massModerateTarget = $target === 'exam' ? 'exam' : 'selected';

        if ($this->massModerateTarget === 'exam') {
            if (! $this->filter_exam_id) {
                $this->dispatch('notify', ['type' => 'warning', 'message' => 'Select an examination first.']);

                return;
            }
            $count = $this->getResultsQuery()->where('cbt_exam_id', $this->filter_exam_id)->count();
        } else {
            $ids = array_keys(array_filter($this->selectedResults));
            $count = count($ids);
        }

        if ($count === 0) {
            $this->dispatch('notify', ['type' => 'warning', 'message' => 'No results selected for moderation.']);

            return;
        }

        $this->massModerateCount = $count;
        $this->massModerateMode = 'raw_delta';
        $this->massModerateDelta = 0;
        $this->massModerateReason = '';
        $this->resetErrorBag(['massModerateDelta', 'massModerateReason']);
        $this->showMassModerateModal = true;
    }

    public function executeMassModeration(): void
    {
        Gate::authorize('cbt_results.mass_action');

        $this->validate([
            'massModerateMode' => 'required|in:raw_delta,weighted_delta',
            'massModerateDelta' => 'required|numeric|not_in:0',
            'massModerateReason' => 'nullable|string|max:255',
        ]);

        if ($this->massModerateTarget === 'exam') {
            if (! $this->filter_exam_id) {
                return;
            }
            $records = $this->getResultsQuery()->where('cbt_exam_id', $this->filter_exam_id)->with('exam')->get();
        } else {
            $ids = array_keys(array_filter($this->selectedResults));
            if (empty($ids)) {
                return;
            }
            $records = CbtResultStaging::whereIn('id', $ids)->with('exam')->get();
        }

        if ($records->isEmpty()) {
            $this->dispatch('notify', ['type' => 'warning', 'message' => 'No matching records found.']);

            return;
        }

        $delta = (float) $this->massModerateDelta;
        $updatedCount = 0;

        DB::transaction(function () use ($records, $delta, &$updatedCount) {
            foreach ($records as $staging) {
                $this->authorizeStagingAccess($staging);
                $maxQ = max(1, (int) ($staging->exam?->total_questions ?? 1));
                $rawDelta = $this->massModerateMode === 'weighted_delta'
                    ? ($delta / 70) * $maxQ
                    : $delta;

                $newRaw = round(max(0, min($maxQ, (float) $staging->score_raw + $rawDelta)), 2);
                $newPercent = round(($newRaw / $maxQ) * 100, 2);

                $staging->update([
                    'score_raw' => $newRaw,
                    'score_percent' => $newPercent,
                ]);

                if ($staging->status === 'approved') {
                    $this->syncOfficialResultFromStaging($staging->fresh('exam'), allowLower: true);
                }

                $updatedCount++;
            }

            $reasonSuffix = trim($this->massModerateReason) !== '' ? ' | Reason: '.trim($this->massModerateReason) : '';
            ActivityLogger::log(
                action: 'mass_moderated',
                module: 'CBT',
                description: "Batch moderated {$updatedCount} CBT result(s) ({$this->massModerateMode}: {$delta}){$reasonSuffix}"
            );
        });

        $this->showMassModerateModal = false;
        $this->selectedResults = [];
        $this->selectAll = false;

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => "Moderated {$updatedCount} result(s) successfully.",
        ]);
    }

    public function confirmDeleteResult($id): void
    {
        Gate::authorize('cbt_results.reject');
        $staging = CbtResultStaging::with(['student', 'exam.course'])->findOrFail($id);
        $this->authorizeStagingAccess($staging);

        $maxQ = max(1, (int) ($staging->exam?->total_questions ?? 1));
        $this->deletingResultId = $staging->id;
        $this->deletingStudentName = ($staging->student?->full_name ?? 'Student').' ('.($staging->student?->matric_number ?? '').')';
        $this->deletingExamTitle = ($staging->exam?->course?->course_code ? $staging->exam->course->course_code.' - ' : '').($staging->exam?->title ?? '');
        $this->deletingStatus = (string) $staging->status;
        $this->deletingWeightedScore = round(((float) $staging->score_raw / $maxQ) * 70, 2);
        $this->alsoRevertOfficialResult = true;
        $this->showDeleteModal = true;
    }

    public function executeDeleteResult(): void
    {
        Gate::authorize('cbt_results.reject');

        if (! $this->deletingResultId) {
            return;
        }

        $staging = CbtResultStaging::with('exam')->findOrFail($this->deletingResultId);
        $this->authorizeStagingAccess($staging);

        DB::transaction(function () use ($staging) {
            if ($staging->status === 'approved' && $this->alsoRevertOfficialResult) {
                $this->revertOfficialResultFromStaging($staging);
            }

            ActivityLogger::log(
                action: 'deleted',
                module: 'CBT',
                description: "Deleted staged CBT result #{$staging->id} for student #{$staging->student_id} (Score: {$staging->score_raw})",
                subject: $staging
            );

            $staging->delete();
        });

        if ($this->selectedResultId == $this->deletingResultId) {
            $this->showReviewModal = false;
            $this->selectedResultId = null;
        }

        unset($this->selectedResults[$this->deletingResultId]);
        $this->showDeleteModal = false;
        $this->deletingResultId = null;

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'CBT result deleted successfully.',
        ]);
    }

    public function confirmMassDelete(): void
    {
        Gate::authorize('cbt_results.mass_action');
        $ids = array_keys(array_filter($this->selectedResults));

        if (empty($ids)) {
            $this->dispatch('notify', ['type' => 'warning', 'message' => 'No results selected.']);

            return;
        }

        $records = CbtResultStaging::whereIn('id', $ids)->get();
        foreach ($records as $staging) {
            $this->authorizeStagingAccess($staging);
        }

        $this->massDeleteCount = $records->count();
        $this->massDeleteApprovedCount = $records->where('status', 'approved')->count();
        $this->massRevertOfficialResults = true;
        $this->showMassDeleteModal = true;
    }

    public function executeMassDelete(): void
    {
        Gate::authorize('cbt_results.mass_action');
        $ids = array_keys(array_filter($this->selectedResults));

        if (empty($ids)) {
            return;
        }

        $records = CbtResultStaging::whereIn('id', $ids)->with('exam')->get();
        $deletedCount = 0;

        DB::transaction(function () use ($records, &$deletedCount) {
            foreach ($records as $staging) {
                $this->authorizeStagingAccess($staging);
                if ($staging->status === 'approved' && $this->massRevertOfficialResults) {
                    $this->revertOfficialResultFromStaging($staging);
                }
                $staging->delete();
                $deletedCount++;
            }

            ActivityLogger::log(
                action: 'mass_deleted',
                module: 'CBT',
                description: "Bulk deleted {$deletedCount} staged CBT result(s)."
            );
        });

        $this->showMassDeleteModal = false;
        $this->selectedResults = [];
        $this->selectAll = false;

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => "Deleted {$deletedCount} CBT result(s).",
        ]);
    }

    protected function getResultsQuery()
    {
        $scope = $this->accessScope();
        $instId = $scope['instId'];
        $isRestrictedLecturer = $scope['isRestrictedLecturer'];
        $scopedDeptIds = $scope['scopedDeptIds'];
        $userId = auth()->id();

        $query = CbtResultStaging::whereHas('exam', function ($q) use ($instId, $isRestrictedLecturer, $userId, $scopedDeptIds) {
            $q->where('institution_id', $instId)
                ->when($this->filter_session_id, fn ($sq) => $sq->where('academic_session_id', $this->filter_session_id))
                ->when($isRestrictedLecturer, function ($sq) use ($userId) {
                    $sq->whereIn('course_id', function ($sub) use ($userId) {
                        $sub->select('course_id')
                            ->from('course_allocations')
                            ->where('user_id', $userId);
                    });
                })
                ->when(! empty($scopedDeptIds), function ($sq) use ($scopedDeptIds) {
                    $sq->whereHas('course', function ($cq) use ($scopedDeptIds) {
                        $cq->whereIn('department_id', $scopedDeptIds);
                    });
                });
        });

        if ($this->filter_status) {
            $query->where('status', $this->filter_status);
        }

        if ($this->filter_exam_id) {
            $query->where('cbt_exam_id', $this->filter_exam_id);
        }

        if ($this->filter_program_id) {
            $query->whereHas('exam.course', function ($cq) {
                $cq->where(function ($sq) {
                    $sq->where('program_id', $this->filter_program_id)
                        ->orWhereHas('programs', fn ($pq) => $pq->where('programs.id', $this->filter_program_id));
                });
            });
        }

        if ($this->filter_level) {
            $level = (int) $this->filter_level;
            $query->whereHas('exam.course', function ($cq) use ($level) {
                $cq->where('level', $level)
                    ->orWhereHas('programs', fn ($pq) => $pq->where('program_courses.level', $level));
            });
        }

        return $query;
    }

    public function with(): array
    {
        $scope = $this->accessScope();
        $instId = $scope['instId'];
        $isRestrictedLecturer = $scope['isRestrictedLecturer'];
        $scopedDeptIds = $scope['scopedDeptIds'];
        $userId = auth()->id();
        $stagingQuery = $this->getResultsQuery();

        // Analytics
        $totalResults = (clone $stagingQuery)->count();
        $avgScore = (clone $stagingQuery)->avg('score_percent') ?? 0;
        $avgRawScore = (clone $stagingQuery)->avg('score_raw') ?? 0;
        $passCount = (clone $stagingQuery)->where('score_percent', '>=', 40)->count();

        $printResults = (clone $stagingQuery)->with(['student', 'exam.course'])->latest()->get();
        $avgWeightedScore = $printResults->isNotEmpty()
            ? $printResults->avg(fn ($r) => ((float) $r->score_raw / max(1, (int) ($r->exam?->total_questions ?? 1))) * 70)
            : 0;

        // Selected result with full question context for digital script
        $selectedResult = null;
        if ($this->selectedResultId) {
            $selectedResult = CbtResultStaging::with(['student', 'exam.course'])->find($this->selectedResultId);
            if ($selectedResult && is_array($selectedResult->responses) && !empty($selectedResult->responses)) {
                // Responses now contain inline question data from the lab
                $selectedResult->script = collect($selectedResult->responses)->map(function($resp) {
                    return [
                        'question_text'  => $resp['question_text'] ?? $resp['question'] ?? 'Question text unavailable',
                        'chosen_option'  => $resp['chosen_option'] ?? $resp['chosen_option_id'] ?? null,
                        'chosen_text'    => $resp['chosen_text'] ?? null,
                        'correct_option' => $resp['correct_option'] ?? null,
                        'correct_text'   => $resp['correct_text'] ?? null,
                        'is_correct'     => $resp['is_correct'] ?? false,
                        // Legacy format support (CbtQuestion-based)
                        'question_id'    => $resp['question_id'] ?? null,
                    ];
                });
            }

            // For resits, fetch the previous attempt's score for comparison
            if ($selectedResult && $selectedResult->attempt_type === 'resit') {
                $selectedResult->previousAttempt = CbtResultStaging::where('cbt_exam_id', $selectedResult->cbt_exam_id)
                    ->where('student_id', $selectedResult->student_id)
                    ->where('attempt_number', '<', $selectedResult->attempt_number)
                    ->orderByDesc('attempt_number')
                    ->first();
            }
        }

        return [
            'results' => $stagingQuery->with(['student', 'exam.course'])->latest()->paginate(20),
            'printResults' => $printResults,
            'sessions' => \App\Models\AcademicSession::orderByDesc('id')->get(),
            'programs' => \App\Models\Program::query()
                ->when($instId, function ($q, $id) {
                    $q->whereHas('department', fn ($dq) => $dq->where('institution_id', $id));
                })
                ->orderBy('name')
                ->get(),
            'exams' => \App\Models\CbtExam::where('institution_id', $instId)
                ->when($this->filter_session_id, fn ($q) => $q->where('academic_session_id', $this->filter_session_id))
                ->when($this->filter_program_id, function ($q) {
                    $q->whereHas('course', function ($cq) {
                        $cq->where(function ($sq) {
                            $sq->where('program_id', $this->filter_program_id)
                                ->orWhereHas('programs', fn ($pq) => $pq->where('programs.id', $this->filter_program_id));
                        });
                    });
                })
                ->when($this->filter_level, function ($q) {
                    $level = (int) $this->filter_level;
                    $q->whereHas('course', function ($cq) use ($level) {
                        $cq->where('level', $level)
                            ->orWhereHas('programs', fn ($pq) => $pq->where('program_courses.level', $level));
                    });
                })
                ->when($isRestrictedLecturer, function ($q) use ($userId) {
                    $q->whereIn('course_id', function ($sub) use ($userId) {
                        $sub->select('course_id')
                            ->from('course_allocations')
                            ->where('user_id', $userId);
                    });
                })
                ->when(! empty($scopedDeptIds), function ($q) use ($scopedDeptIds) {
                    $q->whereHas('course', function ($cq) use ($scopedDeptIds) {
                        $cq->whereIn('department_id', $scopedDeptIds);
                    });
                })
                ->with('course')->get(),
            'stats' => [
                'total' => $totalResults,
                'avg' => round($avgScore, 1),
                'avg_raw' => round((float) $avgRawScore, 2),
                'avg_weighted' => round((float) $avgWeightedScore, 2),
                'pass_rate' => $totalResults > 0 ? round(($passCount / $totalResults) * 100, 1) : 0,
                'pending' => (clone $stagingQuery)->where('status', 'pending')->count(),
            ],
            'selectedCount' => count(array_filter($this->selectedResults)),
            'selectedResult' => $selectedResult,
            'currentExam' => $this->filter_exam_id ? \App\Models\CbtExam::with(['course', 'academicSession'])->find($this->filter_exam_id) : null,
            'currentSession' => $this->filter_session_id ? \App\Models\AcademicSession::find($this->filter_session_id) : null,
        ];
    }
}; ?>

@php
    $printFilename = \App\Support\PrintFilename::make([
        'CBT-Results',
        $currentSession?->name,
        $currentExam?->course?->course_code,
        $currentExam?->title,
    ], 'CBT-Results');
@endphp

<div class="p-6" data-print-title="{{ $printFilename }}">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-8 no-print">
        <div>
            <flux:heading size="xl">{{ __('Results & Analytics') }}</flux:heading>
            <flux:subheading>{{ __('Select an examination session to review and finalize student scores.') }}</flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <flux:button icon="printer" variant="subtle" onclick="window.printWithTitle({{ \Illuminate\Support\Js::from($printFilename) }})">{{ __('Print Report') }}</flux:button>

            @if($filter_exam_id)
                @can('cbt_results.mass_action')
                    <flux:button variant="subtle" icon="adjustments-horizontal" wire:click="openMassModerateModal('exam')" :disabled="$stats['total'] == 0">
                        {{ __('Moderate Exam Scores') }}
                    </flux:button>
                    <flux:button variant="primary" icon="check-badge" wire:click="$set('showApproveAllModal', true)" :disabled="$stats['pending'] == 0">
                        {{ __('Approve All for this Exam') }}
                    </flux:button>
                @endcan
            @endif
        </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 mb-8 gap-4 no-print print:hidden">
        <flux:select wire:model.live="filter_session_id" :label="__('Session')">
            <flux:select.option value="">{{ __('All Sessions') }}</flux:select.option>
            @foreach($sessions as $session)
                <flux:select.option :value="$session->id">{{ $session->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="filter_program_id" :label="__('Program')">
            <flux:select.option value="">{{ __('Select program...') }}</flux:select.option>
            @foreach($programs as $prog)
                <flux:select.option :value="$prog->id">{{ $prog->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="filter_level" :label="__('Course Level')">
            <flux:select.option value="">{{ __('Select level...') }}</flux:select.option>
            @foreach([100, 200, 300] as $lvl)
                <flux:select.option :value="$lvl">{{ $lvl }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="filter_status" :label="__('Status')">
            <flux:select.option value="">{{ __('All Statuses') }}</flux:select.option>
            <flux:select.option value="pending">{{ __('Pending') }}</flux:select.option>
            <flux:select.option value="approved">{{ __('Approved') }}</flux:select.option>
            <flux:select.option value="rejected">{{ __('Rejected') }}</flux:select.option>
        </flux:select>

        <flux:select wire:model.live="filter_exam_id" :label="__('Examination')">
            <flux:select.option value="">{{ __('Select exam...') }}</flux:select.option>
            @foreach($exams as $exam)
                <flux:select.option :value="$exam->id">{{ $exam->course->course_code }} - {{ $exam->title }} ({{ $exam->exam_date?->format('M d, Y') ?? __('Unscheduled') }})</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    {{-- High-Density Stats Grid --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8 no-print">
        <flux:card class="p-4 bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700">
            <div class="flex items-center gap-3">
                <div class="p-2 bg-blue-50 dark:bg-blue-900/30 rounded-lg">
                    <flux:icon icon="users" class="size-5 text-blue-600" />
                </div>
                <div>
                    <flux:text size="xs" class="uppercase font-bold text-zinc-500">{{ __('Total Scripts') }}</flux:text>
                    <div class="text-xl font-black">{{ $stats['total'] }}</div>
                </div>
            </div>
        </flux:card>

        <flux:card class="p-4 bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700">
            <div class="flex items-center gap-3">
                <div class="p-2 bg-green-50 dark:bg-green-900/30 rounded-lg">
                    <flux:icon icon="chart-bar" class="size-5 text-green-600" />
                </div>
                <div class="flex-1">
                    <div class="flex justify-between items-end mb-1">
                        <flux:text size="xs" class="uppercase font-bold text-zinc-500">{{ __('Pass Rate') }}</flux:text>
                        <span class="text-xs font-bold text-green-600">{{ $stats['pass_rate'] }}%</span>
                    </div>
                    <div class="h-1 w-full bg-zinc-100 dark:bg-zinc-700 rounded-full overflow-hidden">
                        <div class="h-full bg-green-500" style="width: {{ $stats['pass_rate'] }}%"></div>
                    </div>
                </div>
            </div>
        </flux:card>

        <flux:card class="p-4 bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700">
            <div class="flex items-center gap-3">
                <div class="p-2 bg-purple-50 dark:bg-purple-900/30 rounded-lg">
                    <flux:icon icon="variable" class="size-5 text-purple-600" />
                </div>
                <div>
                    <flux:text size="xs" class="uppercase font-bold text-zinc-500">{{ __('Average Score') }}</flux:text>
                    <div class="text-xl font-black">{{ $stats['avg'] }}%</div>
                </div>
            </div>
        </flux:card>

        <flux:card class="p-4 bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700">
            <div class="flex items-center gap-3">
                <div class="p-2 bg-orange-50 dark:bg-orange-900/30 rounded-lg">
                    <flux:icon icon="clock" class="size-5 text-orange-600" />
                </div>
                <div>
                    <flux:text size="xs" class="uppercase font-bold text-zinc-500">{{ __('Awaiting Review') }}</flux:text>
                    <div class="text-xl font-black text-orange-600">{{ $stats['pending'] }}</div>
                </div>
            </div>
        </flux:card>
    </div>
    <div class="no-print">
        <div class="p-4 border-b border-zinc-200 dark:border-zinc-700 flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg">{{ __('Staged Result Records') }}</flux:heading>

            @can('cbt_results.mass_action')
                @if($selectedCount > 0)
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:badge color="blue" size="sm">{{ $selectedCount }} {{ __('selected') }}</flux:badge>
                        <flux:button size="sm" variant="primary" icon="check-circle" wire:click="massApprove">
                            {{ __('Approve Selected') }}
                        </flux:button>
                        <flux:button size="sm" variant="subtle" icon="adjustments-horizontal" wire:click="openMassModerateModal('selected')">
                            {{ __('Moderate Selected') }}
                        </flux:button>
                        <flux:button size="sm" variant="danger" icon="trash" wire:click="confirmMassDelete">
                            {{ __('Delete Selected') }}
                        </flux:button>
                    </div>
                @endif
            @endcan
        </div>
        
        <flux:table :paginate="$results">
            <flux:table.columns>
                @can('cbt_results.mass_action')
                    <flux:table.column class="w-10">
                        <flux:checkbox wire:model.live="selectAll" />
                    </flux:table.column>
                @endcan
                <flux:table.column>{{ __('Student Details') }}</flux:table.column>
                <flux:table.column>{{ __('Examination') }}</flux:table.column>
                <flux:table.column align="center">{{ __('Exam Score (70%)') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column>{{ __('Synced At') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($results as $result)
                    <flux:table.row :key="$result->id">
                        @can('cbt_results.mass_action')
                            <flux:table.cell>
                                <flux:checkbox wire:model.live="selectedResults.{{ $result->id }}" />
                            </flux:table.cell>
                        @endcan
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                <div class="size-8 rounded-full bg-zinc-100 dark:bg-zinc-700 flex items-center justify-center font-bold text-zinc-500 text-xs">
                                    {{ substr($result->student->first_name, 0, 1) }}{{ substr($result->student->last_name, 0, 1) }}
                                </div>
                                <div class="flex flex-col">
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-zinc-900 dark:text-white">{{ $result->student->full_name }}</span>
                                        @if($result->attempt_type === 'resit')
                                            <flux:badge color="purple" size="sm" variant="pill">{{ __('Resit') }} #{{ $result->attempt_number }}</flux:badge>
                                        @endif
                                    </div>
                                    <span class="text-[10px] font-mono text-zinc-400">{{ $result->student->matric_number }}</span>
                                </div>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-col">
                                <span class="text-sm font-medium">{{ $result->exam->title }}</span>
                                <span class="text-[10px] font-bold text-blue-500 uppercase tracking-tighter">{{ $result->exam->course->course_code }}</span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell align="center">
                            @php 
                                $weighted = ($result->score_raw / max(1, $result->exam->total_questions)) * 70;
                                $isPass = $result->score_percent >= 40; 
                            @endphp
                            <div class="flex flex-col items-center">
                                <span class="text-lg font-black {{ $isPass ? 'text-green-600' : 'text-red-600' }}">{{ number_format($weighted, 2) }}</span>
                                <span class="text-[9px] text-zinc-400 font-mono">{{ $result->score_raw }} / {{ $result->exam->total_questions }}</span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge :color="match($result->status) { 'approved' => 'success', 'rejected' => 'danger', default => 'orange' }" size="sm" variant="pill">
                                {{ ucfirst($result->status) }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-col">
                                <span class="text-xs text-zinc-900 dark:text-white">{{ $result->synced_at->format('M d, Y') }}</span>
                                <span class="text-[10px] text-zinc-400">{{ $result->synced_at->diffForHumans() }}</span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex justify-end">
                                <flux:dropdown>
                                    <flux:button variant="ghost" size="sm" icon="ellipsis-vertical" />
                                    <flux:menu>
                                        @can('cbt_results.review')
                                            <flux:menu.item icon="eye" wire:click="review({{ $result->id }})">
                                                {{ __('View Script') }}
                                            </flux:menu.item>
                                        @endcan
                                        @can('cbt_results.approve')
                                            <flux:menu.item icon="pencil-square" wire:click="openModerateModal({{ $result->id }})">
                                                {{ __('Moderate Score') }}
                                            </flux:menu.item>
                                            @if($result->status === 'pending')
                                                <flux:menu.item icon="check-circle" wire:click="approve({{ $result->id }})">
                                                    {{ __('Approve Result') }}
                                                </flux:menu.item>
                                            @endif
                                        @endcan
                                        @can('cbt_results.reject')
                                            <flux:menu.separator />
                                            @if($result->status === 'pending')
                                                <flux:menu.item icon="x-mark" wire:click="reject({{ $result->id }})">
                                                    {{ __('Reject Result') }}
                                                </flux:menu.item>
                                            @endif
                                            <flux:menu.item variant="danger" icon="trash" wire:click="confirmDeleteResult({{ $result->id }})">
                                                {{ __('Delete Result') }}
                                            </flux:menu.item>
                                        @endcan
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>

    {{-- Print Layout (Institutional Standard) --}}
    <div class="hidden print:block print:p-0 text-black">
        @php
            $printInst = auth()->user()->institution;
        @endphp
        
        <div class="flex items-center gap-6 border-b-4 border-black pb-6 mb-8">
            @if ($printInst && $printInst->logo_path)
                <img src="{{ asset('storage/'.$printInst->logo_path) }}" class="h-20 w-20 object-contain" alt="Logo">
            @else
                <div class="h-20 w-20 bg-zinc-100 border border-zinc-300 flex items-center justify-center">
                    <span class="text-[10px] uppercase font-bold text-zinc-400">LOGO</span>
                </div>
            @endif
            <div class="flex-1">
                <h1 class="text-3xl font-black uppercase tracking-tighter leading-none mb-1">
                    {{ $printInst?->name ?? __('Academic Institution') }}
                </h1>
                <p class="text-sm font-bold uppercase text-zinc-600 tracking-widest">
                    {{ $printInst?->address ?? __('Official Examination Records') }}
                </p>
                <div class="mt-4 inline-block px-3 py-1 bg-black text-white text-[10px] font-black uppercase tracking-[0.2em]">
                    {{ __('CBT Score Report') }}
                </div>
            </div>
            <div class="text-right">
                <div class="text-[10px] font-bold text-zinc-400 uppercase tracking-widest mb-1">{{ __('Generation Timestamp') }}</div>
                <div class="text-xs font-mono font-bold">{{ now()->format('d/m/Y H:i:s') }}</div>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-8 mb-8">
            <div class="space-y-1">
                <div class="flex gap-2 text-xs">
                    <span class="font-bold uppercase text-zinc-500 w-24 shrink-0">{{ __('Session:') }}</span>
                    <span class="font-bold text-zinc-900">{{ $currentExam?->academicSession?->name ?? $currentSession?->name ?? __('All Sessions') }}</span>
                </div>
                <div class="flex gap-2 text-xs">
                    <span class="font-bold uppercase text-zinc-500 w-24 shrink-0">{{ __('Examination:') }}</span>
                    <span class="font-black text-zinc-900 italic">{{ $currentExam?->title ?? __('General Session') }}</span>
                </div>
                <div class="flex gap-2 text-xs">
                    <span class="font-bold uppercase text-zinc-500 w-24 shrink-0">{{ __('Course:') }}</span>
                    <span class="font-bold text-zinc-900">{{ $currentExam?->course->course_code ?? '---' }} &bull; {{ $currentExam?->course->title ?? '---' }}</span>
                </div>
                <div class="flex gap-2 text-xs">
                    <span class="font-bold uppercase text-zinc-500 w-24 shrink-0">{{ __('Exam Date:') }}</span>
                    <span class="font-mono">{{ $currentExam?->exam_date?->format('l, F d, Y') ?? '---' }}</span>
                </div>
            </div>
            <div class="flex justify-end">
                <div class="border-2 border-black p-3 inline-block min-w-[210px]">
                    <div class="text-[9px] font-black uppercase tracking-widest border-b border-black pb-1 mb-2">{{ __('Score Summary') }}</div>
                    <div class="flex justify-between text-xs font-bold mb-1">
                        <span>{{ __('Scripts:') }}</span>
                        <span>{{ $stats['total'] }}</span>
                    </div>
                    <div class="flex justify-between text-xs font-bold mb-1">
                        <span>{{ __('Avg Raw Score:') }}</span>
                        <span>{{ number_format($stats['avg_raw'], 2) }}</span>
                    </div>
                    <div class="flex justify-between text-xs font-bold">
                        <span>{{ __('Avg Weighted (70%):') }}</span>
                        <span>{{ number_format($stats['avg_weighted'], 2) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <table class="w-full border-collapse border-2 border-black">
            <thead>
                <tr class="bg-zinc-100 border-b-2 border-black">
                    <th class="border border-zinc-300 px-4 py-2 text-left text-[10px] uppercase font-black">{{ __('S/N') }}</th>
                    <th class="border border-zinc-300 px-4 py-2 text-left text-[10px] uppercase font-black">{{ __('Matric Number') }}</th>
                    <th class="border border-zinc-300 px-4 py-2 text-left text-[10px] uppercase font-black">{{ __('Full Name of Student') }}</th>
                    <th class="border border-zinc-300 px-4 py-2 text-center text-[10px] uppercase font-black">{{ __('Raw Score') }}</th>
                    <th class="border border-zinc-300 px-4 py-2 text-center text-[10px] uppercase font-black bg-zinc-200">{{ __('Weighted (70%)') }}</th>
                    <th class="border border-zinc-300 px-4 py-2 text-center text-[10px] uppercase font-black">{{ __('Remark') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($printResults as $index => $result)
                    <tr class="border-b border-zinc-200">
                        <td class="border-r border-zinc-300 px-4 py-1 text-[11px]">{{ $index + 1 }}</td>
                        <td class="border-r border-zinc-300 px-4 py-1 text-[11px] font-mono">{{ $result->student->matric_number }}</td>
                        <td class="border-r border-zinc-300 px-4 py-1 text-[11px] font-bold uppercase">{{ $result->student->full_name }}</td>
                        <td class="border-r border-zinc-300 px-4 py-1 text-[11px] text-center italic text-zinc-500">{{ $result->score_raw }} / {{ $result->exam->total_questions }}</td>
                        <td class="border-r border-zinc-300 px-4 py-1 text-xs text-center font-black bg-zinc-50">
                            {{ number_format(($result->score_raw / max(1, $result->exam->total_questions)) * 70, 2) }}
                        </td>
                        <td class="px-4 py-1 text-[11px] text-center">&nbsp;</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        
        <div class="mt-24 flex justify-between px-4">
            <div class="w-64 border-t-2 border-black pt-2 text-center">
                <div class="text-[10px] font-black uppercase mb-1">{{ __('Course Lecturer') }}</div>
                <div class="text-[9px] text-zinc-400">{{ __('Signature / Date') }}</div>
            </div>
            <div class="w-64 border-t-2 border-black pt-2 text-center">
                <div class="text-[10px] font-black uppercase mb-1">{{ __('Head of Department') }}</div>
                <div class="text-[9px] text-zinc-400">{{ __('Signature / Date') }}</div>
            </div>
        </div>
    </div>

    <style>
        @media print {
            *, *::before, *::after {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }

            .no-print { display: none !important; }
            body {
                background-color: white !important;
                background-image: none !important;
                color: black !important;
            }
            .p-6 { padding: 0 !important; }
        }
    </style>
    {{-- Digital Script Review Modal --}}
    @if($selectedResult)
    <flux:modal wire:model="showReviewModal" class="w-full max-w-5xl h-[90vh] flex flex-col !p-0">
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 p-6 border-b border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 sticky top-0 z-20">
            <div class="flex items-center gap-4">
                <div class="size-14 rounded-2xl bg-zinc-100 dark:bg-zinc-800 flex items-center justify-center text-xl font-black text-zinc-400 border border-zinc-200 dark:border-zinc-700 shrink-0">
                    {{ round($selectedResult->score_percent) }}%
                </div>
                <div class="min-w-0">
                    <flux:heading size="xl" class="truncate">{{ __('Examination Script Audit') }}</flux:heading>
                    <flux:subheading class="truncate">{{ $selectedResult->student->full_name }}</flux:subheading>
                </div>
            </div>
            <div class="flex flex-wrap gap-2 w-full sm:w-auto shrink-0">
                @if($selectedResult->status === 'pending')
                    @can('cbt_results.reject')
                        <flux:button variant="subtle" icon="x-mark" wire:click="reject({{ $selectedResult->id }})" class="flex-1 sm:flex-none">{{ __('Reject') }}</flux:button>
                    @endcan
                    @can('cbt_results.approve')
                        <flux:button variant="primary" icon="check-circle" wire:click="approve({{ $selectedResult->id }})" class="flex-1 sm:flex-none">{{ __('Approve') }}</flux:button>
                    @endcan
                @else
                    <flux:badge color="zinc" size="lg" icon="check-badge" class="w-full sm:w-auto justify-center">{{ ucfirst($selectedResult->status) }}</flux:badge>
                @endif
                @can('cbt_results.reject')
                    <flux:button variant="danger" icon="trash" wire:click="confirmDeleteResult({{ $selectedResult->id }})" class="flex-1 sm:flex-none">{{ __('Delete') }}</flux:button>
                @endcan
            </div>
        </div>

        <div class="flex-1 overflow-y-auto p-6 space-y-8 bg-zinc-50 dark:bg-zinc-900/50">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <flux:card class="bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 p-4">
                    <flux:text size="xs" class="uppercase font-bold text-zinc-400 mb-2">{{ __('Score Analysis') }}</flux:text>
                    <div class="space-y-1">
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-medium text-zinc-500">{{ __('Correct Answers') }}</span>
                            <span class="font-black text-green-600">{{ $selectedResult->score_raw }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-medium text-zinc-500">{{ __('Wrong Answers') }}</span>
                            <span class="font-black text-red-600">{{ $selectedResult->exam->total_questions - $selectedResult->score_raw }}</span>
                        </div>
                    </div>
                </flux:card>
                <flux:card class="bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 p-4">
                    <flux:text size="xs" class="uppercase font-bold text-zinc-400 mb-2">{{ __('Submission Metadata') }}</flux:text>
                    <div class="space-y-1">
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-medium text-zinc-500">{{ __('Time') }}</span>
                            <span class="font-bold text-zinc-900 dark:text-white">{{ $selectedResult->created_at->format('H:i:s') }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-medium text-zinc-500">{{ __('Sync Lag') }}</span>
                            <span class="font-bold text-zinc-400">{{ $selectedResult->synced_at->diffForHumans($selectedResult->created_at, true) }}</span>
                        </div>
                    </div>
                </flux:card>
                <flux:card class="bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 p-4 sm:col-span-2 lg:col-span-1">
                    <flux:text size="xs" class="uppercase font-bold text-zinc-400 mb-2">{{ __('Security Context') }}</flux:text>
                    <div class="space-y-1">
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-medium text-zinc-500">{{ __('Attempt') }}</span>
                            <span class="font-black text-zinc-900 dark:text-white">#{{ $selectedResult->attempt_number }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-medium text-zinc-500">{{ __('Source IP') }}</span>
                            <span class="font-mono text-[10px] font-bold text-zinc-400">{{ $selectedResult->ip_address ?? '127.0.0.1' }}</span>
                        </div>
                    </div>
                </flux:card>
            </div>

            {{-- Previous Attempt Comparison (Resit only) --}}
            @if($selectedResult->attempt_type === 'resit' && isset($selectedResult->previousAttempt))
                <flux:card class="bg-purple-50 dark:bg-purple-900/20 border-purple-200 dark:border-purple-800 p-4">
                    <div class="flex items-center gap-3 mb-2">
                        <flux:icon icon="arrow-path" class="size-5 text-purple-600" />
                        <flux:text size="xs" class="uppercase font-black text-purple-600 tracking-widest">{{ __('Resit Comparison') }}</flux:text>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <div class="text-[10px] uppercase font-bold text-zinc-400 mb-1">{{ __('Previous Attempt') }} (#{{ $selectedResult->previousAttempt->attempt_number }})</div>
                            @php
                                $prevWeighted = ($selectedResult->previousAttempt->score_raw / max(1, $selectedResult->exam->total_questions)) * 70;
                            @endphp
                            <div class="text-xl font-black text-red-600">{{ number_format($prevWeighted, 2) }}</div>
                            <div class="text-[9px] text-zinc-400 font-mono">{{ $selectedResult->previousAttempt->score_raw }} / {{ $selectedResult->exam->total_questions }} correct</div>
                        </div>
                        <div>
                            <div class="text-[10px] uppercase font-bold text-zinc-400 mb-1">{{ __('Current Resit') }} (#{{ $selectedResult->attempt_number }})</div>
                            @php
                                $currWeighted = ($selectedResult->score_raw / max(1, $selectedResult->exam->total_questions)) * 70;
                            @endphp
                            <div class="text-xl font-black text-green-600">{{ number_format($currWeighted, 2) }}</div>
                            <div class="text-[9px] text-zinc-400 font-mono">{{ $selectedResult->score_raw }} / {{ $selectedResult->exam->total_questions }} correct</div>
                        </div>
                    </div>
                </flux:card>
            @endif

            <flux:separator text="{{ __('Question Breakdown') }}" />

            <div class="space-y-4 pb-12">
                @if(isset($selectedResult->script) && $selectedResult->script->isNotEmpty())
                    @foreach($selectedResult->script as $idx => $item)
                        <div class="p-5 bg-white dark:bg-zinc-800 rounded-2xl border {{ $item['is_correct'] ? 'border-green-200 dark:border-green-900/30' : 'border-red-200 dark:border-red-900/30' }}">
                            <div class="flex items-start gap-4">
                                <div class="size-8 rounded-full {{ $item['is_correct'] ? 'bg-green-100 text-green-600' : 'bg-red-100 text-red-600' }} flex items-center justify-center font-black text-sm shrink-0">
                                    {{ $idx + 1 }}
                                </div>
                                <div class="flex-1">
                                    <div class="text-sm font-bold text-zinc-900 dark:text-white mb-3 leading-relaxed">
                                        {{ $item['question_text'] }}
                                    </div>
                                    
                                    <div class="flex flex-col gap-2 text-xs">
                                        <div class="flex items-start gap-2">
                                            <span @class(['font-black uppercase tracking-widest text-[9px] mt-1 shrink-0', 'text-green-600' => $item['is_correct'], 'text-red-600' => !$item['is_correct']])>
                                                {{ __('Student:') }}
                                            </span>
                                            <span @class(['font-medium leading-relaxed', 'text-green-700' => $item['is_correct'], 'text-red-700' => !$item['is_correct']])>
                                                {{ $item['chosen_text'] ?? ('Option ' . $item['chosen_option']) }}
                                            </span>
                                        </div>
                                        
                                        @if(!$item['is_correct'] && $item['correct_text'])
                                            <div class="flex items-start gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-700/50">
                                                <span class="font-black uppercase tracking-widest text-[9px] mt-1 text-green-600 shrink-0">
                                                    {{ __('Correct:') }}
                                                </span>
                                                <span class="font-bold text-green-700 leading-relaxed">
                                                    {{ $item['correct_text'] }}
                                                </span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                @else
                    <div class="p-12 text-center text-zinc-500 italic bg-zinc-50 dark:bg-zinc-900 rounded-3xl">
                        {{ __('Response breakdown is unavailable for this record.') }}
                    </div>
                @endif
            </div>
        </div>
    </flux:modal>
    @endif

    {{-- Batch Approval Confirmation Modal --}}
    <flux:modal name="approve-all-confirmation" wire:model="showApproveAllModal" class="w-full max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Finalize Batch Results') }}</flux:heading>
                <flux:subheading>{{ __('You are about to approve and commit all pending results for this examination.') }}</flux:subheading>
            </div>

            <div class="p-4 bg-zinc-50 dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold text-zinc-500 uppercase tracking-wider">{{ __('Examination') }}</span>
                    <flux:badge color="blue" size="sm">{{ $currentExam?->course->course_code }}</flux:badge>
                </div>
                <div class="text-sm font-bold text-zinc-900 dark:text-white mb-4">{{ $currentExam?->title }}</div>
                
                <div class="flex items-center justify-between pt-4 border-t border-zinc-200 dark:border-zinc-800">
                    <span class="text-xs font-bold text-zinc-500 uppercase tracking-wider">{{ __('Pending Records') }}</span>
                    <span class="text-lg font-black text-orange-500">{{ $stats['pending'] }}</span>
                </div>
            </div>

            <flux:callout variant="danger">
                {{ __('This action will calculate weighted scores (70%) and finalize academic records for all students in this batch. This cannot be undone.') }}
            </flux:callout>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button variant="ghost" wire:click="$set('showApproveAllModal', false)">{{ __('Cancel') }}</flux:button>
                <flux:button variant="primary" wire:click="approveAllForExam" x-on:click="$slideover.close()">{{ __('Yes, Finalize All') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Individual Score Moderation Modal --}}
    <flux:modal wire:model="showModerateModal" class="w-full max-w-lg">
        <form wire:submit="saveModeratedScore" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Moderate Student Score') }}</flux:heading>
                <flux:subheading>{{ $moderatingStudentName }} &bull; {{ $moderatingExamTitle }}</flux:subheading>
            </div>

            <div class="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-zinc-500">{{ __('Current Raw Score:') }}</span>
                    <span class="font-bold font-mono">{{ $moderatingCurrentRaw }} / {{ $moderatingMaxQuestions }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-zinc-500">{{ __('Current Weighted (70%):') }}</span>
                    <span class="font-bold">{{ number_format(($moderatingCurrentRaw / max(1, $moderatingMaxQuestions)) * 70, 2) }}</span>
                </div>
                @php
                    $previewRaw = $moderateMode === 'set_raw'
                        ? (float) $moderateValue
                        : ($moderatingCurrentRaw + (float) $moderateValue);
                    $previewRaw = round(max(0, min(max(1, $moderatingMaxQuestions), $previewRaw)), 2);
                    $previewWeighted = round(($previewRaw / max(1, $moderatingMaxQuestions)) * 70, 2);
                @endphp
                <div class="flex justify-between pt-2 border-t border-zinc-200 dark:border-zinc-800">
                    <span class="font-bold text-blue-600">{{ __('Moderated Preview:') }}</span>
                    <span class="font-black text-blue-600 font-mono">{{ $previewRaw }} / {{ $moderatingMaxQuestions }} ({{ number_format($previewWeighted, 2) }} / 70)</span>
                </div>
            </div>

            @if($moderatingCurrentStatus === 'approved')
                <flux:callout variant="warning">
                    {{ __('This result is already approved. Updating it will also recalculate the official exam score and grade.') }}
                </flux:callout>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:select wire:model.live="moderateMode" label="{{ __('Moderation Mode') }}">
                    <option value="set_raw">{{ __('Set Exact Raw Score') }}</option>
                    <option value="adjust_raw">{{ __('Add / Subtract Raw Marks') }}</option>
                </flux:select>

                <flux:input type="number" step="0.5" wire:model.live="moderateValue"
                    label="{{ $moderateMode === 'set_raw' ? __('New Raw Score') : __('Marks Adjustment (+/-)') }}" required />
            </div>

            <flux:input wire:model="moderateReason" label="{{ __('Moderation Reason (Optional)') }}"
                placeholder="{{ __('e.g. Compensated faulty question #12') }}" />

            <div class="flex gap-2 justify-end pt-3 border-t border-zinc-100 dark:border-zinc-800">
                <flux:button type="button" variant="ghost" wire:click="$set('showModerateModal', false)">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary">{{ __('Save Moderated Score') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Batch Moderation Modal --}}
    <flux:modal wire:model="showMassModerateModal" class="w-full max-w-lg">
        <form wire:submit="executeMassModeration" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Batch Score Moderation') }}</flux:heading>
                <flux:subheading>
                    {{ __('Apply bonus or adjustment marks across') }} <strong>{{ $massModerateCount }}</strong> {{ __('CBT result record(s).') }}
                </flux:subheading>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:select wire:model.live="massModerateMode" label="{{ __('Adjustment Basis') }}">
                    <option value="raw_delta">{{ __('Raw Questions (+/-)') }}</option>
                    <option value="weighted_delta">{{ __('Weighted Points / 70 (+/-)') }}</option>
                </flux:select>

                <flux:input type="number" step="0.5" wire:model.live="massModerateDelta"
                    label="{{ $massModerateMode === 'raw_delta' ? __('Raw Marks (+/-)') : __('Weighted Points (+/-)') }}" required />
            </div>

            <flux:input wire:model="massModerateReason" label="{{ __('Moderation Reason (Optional)') }}"
                placeholder="{{ __('e.g. General bonus for cancelled questions') }}" />

            <flux:callout variant="warning">
                {{ __('Scores are automatically clamped between 0 and the exam maximum. Any already-approved records in this batch will also update their official result and grade.') }}
            </flux:callout>

            <div class="flex gap-2 justify-end pt-3 border-t border-zinc-100 dark:border-zinc-800">
                <flux:button type="button" variant="ghost" wire:click="$set('showMassModerateModal', false)">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary">{{ __('Apply to') }} {{ $massModerateCount }} {{ __('Records') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Single Result Deletion Modal --}}
    <flux:modal wire:model="showDeleteModal" class="w-full max-w-md">
        <div class="space-y-5">
            <div class="flex items-start gap-4">
                <div class="size-11 rounded-2xl bg-red-50 dark:bg-red-900/30 flex items-center justify-center shrink-0">
                    <flux:icon icon="trash" class="size-5 text-red-600" />
                </div>
                <div>
                    <flux:heading size="lg">{{ __('Delete Staged Result?') }}</flux:heading>
                    <flux:subheading class="mt-1">{{ $deletingStudentName }}</flux:subheading>
                </div>
            </div>

            <div class="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 text-sm space-y-1">
                <div class="flex justify-between">
                    <span class="text-zinc-500">{{ __('Examination:') }}</span>
                    <span class="font-semibold">{{ $deletingExamTitle }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-zinc-500">{{ __('Weighted Score:') }}</span>
                    <span class="font-bold">{{ number_format($deletingWeightedScore, 2) }} / 70</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-zinc-500">{{ __('Status:') }}</span>
                    <span class="font-bold capitalize">{{ $deletingStatus }}</span>
                </div>
            </div>

            @if($deletingStatus === 'approved')
                <div class="p-3 rounded-xl bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-900 space-y-2">
                    <div class="text-xs font-semibold text-red-700 dark:text-red-300">
                        {{ __('This result has already been committed to official academic records.') }}
                    </div>
                    <label class="flex items-center gap-2 text-xs text-red-800 dark:text-red-200 cursor-pointer">
                        <flux:checkbox wire:model="alsoRevertOfficialResult" />
                        <span>{{ __('Also revert/remove the exam score from official Results') }}</span>
                    </label>
                </div>
            @endif

            <div class="flex gap-2 justify-end pt-3 border-t border-zinc-100 dark:border-zinc-800">
                <flux:button variant="ghost" wire:click="$set('showDeleteModal', false)">{{ __('Cancel') }}</flux:button>
                <flux:button variant="danger" wire:click="executeDeleteResult">{{ __('Permanently Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Bulk Result Deletion Modal --}}
    <flux:modal wire:model="showMassDeleteModal" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Delete Selected Results?') }}</flux:heading>
                <flux:subheading class="mt-1">
                    {{ __('You are about to permanently delete') }} <strong>{{ $massDeleteCount }}</strong> {{ __('selected staged CBT result(s).') }}
                </flux:subheading>
            </div>

            @if($massDeleteApprovedCount > 0)
                <div class="p-3 rounded-xl bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-900 space-y-2">
                    <div class="text-xs font-semibold text-red-700 dark:text-red-300">
                        {{ $massDeleteApprovedCount }} {{ __('selected record(s) are already approved.') }}
                    </div>
                    <label class="flex items-center gap-2 text-xs text-red-800 dark:text-red-200 cursor-pointer">
                        <flux:checkbox wire:model="massRevertOfficialResults" />
                        <span>{{ __('Also revert/remove exam scores for approved records in official Results') }}</span>
                    </label>
                </div>
            @endif

            <div class="flex gap-2 justify-end pt-3 border-t border-zinc-100 dark:border-zinc-800">
                <flux:button variant="ghost" wire:click="$set('showMassDeleteModal', false)">{{ __('Cancel') }}</flux:button>
                <flux:button variant="danger" wire:click="executeMassDelete">{{ __('Delete') }} {{ $massDeleteCount }} {{ __('Results') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
