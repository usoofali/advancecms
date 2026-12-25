<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentProject extends Model
{
    use HasFactory, LogsActivity;

    public const STATUS_TOPIC_PENDING = 'Topic Pending';

    public const STATUS_TOPIC_REVISION = 'Topic Revision Required';

    public const STATUS_TOPIC_APPROVED = 'Topic Approved';

    public const STATUS_IN_PROGRESS = 'In Progress';

    public const STATUS_CORRECTIONS_REQUIRED = 'Corrections Required';

    public const STATUS_COMPLETED = 'Completed';

    /**
     * All canonical overall statuses in lifecycle order.
     *
     * @var list<string>
     */
    public const ALL_STATUSES = [
        self::STATUS_TOPIC_PENDING,
        self::STATUS_TOPIC_REVISION,
        self::STATUS_TOPIC_APPROVED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_CORRECTIONS_REQUIRED,
        self::STATUS_COMPLETED,
    ];

    protected $fillable = [
        'institution_id',
        'project_session_id',
        'student_id',
        'department_id',
        'program_id',
        'supervisor_id',
        'approved_topic_id',
        'current_stage_id',
        'overall_status',
        'progress_percentage',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'progress_percentage' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function projectSession(): BelongsTo
    {
        return $this->belongsTo(ProjectSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'supervisor_id');
    }

    public function approvedTopic(): BelongsTo
    {
        return $this->belongsTo(ProjectTopic::class, 'approved_topic_id');
    }

    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(ProjectSessionStage::class, 'current_stage_id');
    }

    public function topics(): HasMany
    {
        return $this->hasMany(ProjectTopic::class)->orderBy('topic_order');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ProjectSubmission::class)->orderBy('version_number', 'desc');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ProjectMessage::class)->latest();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProjectActivity::class)->latest();
    }

    /**
     * Get the first stage (lowest stage_order) for this project's session.
     */
    public function firstStage(): ?ProjectSessionStage
    {
        return $this->projectSession?->stages()->orderBy('stage_order')->first();
    }

    /**
     * Return all distinct stage IDs currently satisfied/approved for this project.
     * Topic approval automatically satisfies Stage 1 (Project Proposal).
     *
     * @return list<int>
     */
    public function approvedStageIds(): array
    {
        $stageIds = $this->submissions()
            ->reorder()
            ->where('status', 'Approved')
            ->distinct()
            ->pluck('stage_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($this->approved_topic_id !== null) {
            $firstStage = $this->firstStage();
            if ($firstStage && ! in_array((int) $firstStage->id, $stageIds, true)) {
                $stageIds[] = (int) $firstStage->id;
            }
        }

        return array_values(array_unique($stageIds));
    }

    /**
     * Return the next sequential stage that still needs approval, or null if all stages are satisfied.
     */
    public function nextRequiredStage(): ?ProjectSessionStage
    {
        $session = $this->projectSession;
        if (! $session) {
            return null;
        }

        $approvedIds = $this->approvedStageIds();

        return $session->stages()
            ->orderBy('stage_order')
            ->get()
            ->first(fn (ProjectSessionStage $stage) => ! in_array((int) $stage->id, $approvedIds, true));
    }

    /**
     * Determine whether the student is allowed to upload a submission for the given stage.
     *
     * @return array{allowed: bool, reason: ?string}
     */
    public function canUploadStage(ProjectSessionStage $stage): array
    {
        if ($this->overall_status === self::STATUS_COMPLETED) {
            return [
                'allowed' => false,
                'reason' => __('This project is already completed. No further submissions are accepted.'),
            ];
        }

        if ($this->approved_topic_id === null) {
            return [
                'allowed' => false,
                'reason' => __('Your project topic must be approved before you can upload chapters.'),
            ];
        }

        if ($this->supervisor_id === null) {
            return [
                'allowed' => false,
                'reason' => __('A supervisor must be assigned to your project before you can upload chapters.'),
            ];
        }

        if ((int) $stage->project_session_id !== (int) $this->project_session_id) {
            return [
                'allowed' => false,
                'reason' => __('The selected stage does not belong to your project session.'),
            ];
        }

        $approvedIds = $this->approvedStageIds();
        if (in_array((int) $stage->id, $approvedIds, true)) {
            return [
                'allowed' => false,
                'reason' => __('This stage is already approved and cannot be re-uploaded.'),
            ];
        }

        $nextStage = $this->nextRequiredStage();
        if (! $nextStage || (int) $stage->id !== (int) $nextStage->id) {
            return [
                'allowed' => false,
                'reason' => $nextStage
                    ? __('Please complete and get approval for ":stage" first before uploading this stage.', ['stage' => $nextStage->title])
                    : __('All stages for this project are already completed.'),
            ];
        }

        $hasPendingSubmission = $this->submissions()
            ->where('stage_id', $stage->id)
            ->where('status', 'Submitted')
            ->exists();

        if ($hasPendingSubmission) {
            return [
                'allowed' => false,
                'reason' => __('You already have a submission awaiting review for this stage. Please wait for your supervisor\'s feedback before uploading a new version.'),
            ];
        }

        return [
            'allowed' => true,
            'reason' => null,
        ];
    }

    /**
     * Recalculates progress percentage, current stage, and completion status.
     */
    public function updateProgress(): void
    {
        $session = $this->projectSession;
        if (! $session) {
            return;
        }

        $stages = $session->stages()->orderBy('stage_order')->get();
        $totalStages = $stages->count();
        if ($totalStages === 0) {
            $this->progress_percentage = 0;
            $this->save();

            return;
        }

        $approvedIds = $this->approvedStageIds();
        $approvedCount = $stages->filter(fn (ProjectSessionStage $s) => in_array((int) $s->id, $approvedIds, true))->count();

        $percentage = (int) round(($approvedCount / $totalStages) * 100);
        $this->progress_percentage = min(100, max(0, $percentage));

        $nextStage = $stages->first(fn (ProjectSessionStage $s) => ! in_array((int) $s->id, $approvedIds, true));

        if ($nextStage) {
            $this->current_stage_id = $nextStage->id;
        } else {
            $this->current_stage_id = $stages->last()?->id;
        }

        if ($approvedCount >= $totalStages && $this->approved_topic_id !== null) {
            $this->overall_status = self::STATUS_COMPLETED;
            $this->completed_at ??= now();
        } elseif ($this->overall_status === self::STATUS_COMPLETED) {
            $this->overall_status = $this->approved_topic_id !== null
                ? self::STATUS_IN_PROGRESS
                : self::STATUS_TOPIC_PENDING;
            $this->completed_at = null;
        }

        $this->save();
    }

    /**
     * Marks unread messages sent by other users as read.
     */
    public function markMessagesAsReadForUser(int $userId): void
    {
        $this->messages()
            ->where('sender_id', '!=', $userId)
            ->where('is_read', false)
            ->update(['is_read' => true]);
    }

    /**
     * Gets unread message count for a given user.
     */
    public function unreadMessagesCountForUser(int $userId): int
    {
        return $this->messages()
            ->where('sender_id', '!=', $userId)
            ->where('is_read', false)
            ->count();
    }

    /**
     * Registers a student for a project session if eligible.
     */
    public static function selfRegister(Student $student, ProjectSession $session): ?self
    {
        $eligibility = static::checkEligibility($student, $session->academicSession);
        if (! $eligibility['eligible']) {
            return null;
        }

        $firstStage = $session->stages()->orderBy('stage_order')->first();

        $project = static::firstOrCreate(
            [
                'project_session_id' => $session->id,
                'student_id' => $student->id,
            ],
            [
                'institution_id' => $student->institution_id,
                'department_id' => $student->department?->id ?? $student->program?->department_id,
                'program_id' => $student->program_id,
                'current_stage_id' => $firstStage?->id,
                'overall_status' => 'Topic Pending',
                'progress_percentage' => 0,
            ]
        );

        if ($project->wasRecentlyCreated) {
            $project->logActivity('Registered for Project Session', 'Student registered for project session: '.$session->title, auth()->id());
        }

        return $project;
    }

    /**
     * Checks if a given student is eligible for project registration in an academic session.
     */
    public static function checkEligibility(Student $student, AcademicSession $session): array
    {
        $program = $student->program;
        if (! $program) {
            return [
                'eligible' => false,
                'reason' => 'Student is not enrolled in a degree program.',
                'current_level' => null,
                'required_level' => null,
            ];
        }

        $currentLevel = $student->currentLevel($session);
        $durationYears = (int) ($program->duration_years ?? 0);

        if ($durationYears <= 0) {
            return [
                'eligible' => false,
                'reason' => 'Program duration is not defined.',
                'current_level' => $currentLevel,
                'required_level' => null,
            ];
        }

        $requiredFinalLevel = $durationYears * 100;
        $isEligible = ($currentLevel >= $requiredFinalLevel);

        return [
            'eligible' => $isEligible,
            'reason' => $isEligible
                ? 'Eligible: Final year student ('.$currentLevel.' Level).'
                : 'Ineligible: Student is at '.$currentLevel.' Level (Required: '.$requiredFinalLevel.' Level for '.$durationYears.'-year program).',
            'current_level' => $currentLevel,
            'required_level' => $requiredFinalLevel,
        ];
    }

    /**
     * Approves a specific topic option and rejects the others.
     * Topic approval automatically satisfies Stage 1 (Project Proposal) and advances to Stage 2.
     */
    public function approveTopic(int|ProjectTopic $topic, ?string $feedback = null, ?int $userId = null): void
    {
        if ($this->overall_status === self::STATUS_COMPLETED) {
            return;
        }

        $topicModel = $topic instanceof ProjectTopic
            ? $topic
            : $this->topics()->where('id', $topic)->firstOrFail();

        if ((int) $topicModel->student_project_id !== (int) $this->id) {
            abort(422, __('The selected topic does not belong to this project.'));
        }

        $reviewerId = $userId ?? auth()->id();

        $topicModel->update([
            'status' => 'Approved',
            'feedback' => $feedback,
            'reviewed_at' => now(),
            'reviewed_by' => $reviewerId,
        ]);

        $this->topics()
            ->where('id', '!=', $topicModel->id)
            ->update([
                'status' => 'Rejected',
                'reviewed_at' => now(),
                'reviewed_by' => $reviewerId,
            ]);

        $hasSubmissions = $this->submissions()->exists();
        $hasActiveCorrections = $this->submissions()
            ->where('status', 'Corrections Required')
            ->exists();

        $nextStatus = self::STATUS_TOPIC_APPROVED;
        if ($hasActiveCorrections) {
            $nextStatus = self::STATUS_CORRECTIONS_REQUIRED;
        } elseif ($hasSubmissions) {
            $nextStatus = self::STATUS_IN_PROGRESS;
        }

        $this->update([
            'approved_topic_id' => $topicModel->id,
            'overall_status' => $nextStatus,
        ]);

        $this->updateProgress();

        $this->logActivity('Topic Approved', "Topic '{$topicModel->topic_title}' was approved.", $reviewerId);
    }

    /**
     * Revokes the approved topic and resets all proposed topics back to Submitted status for re-evaluation.
     * Allowed at any time before Completed, preserving existing submission history.
     */
    public function revokeTopicApproval(?string $feedback = null, ?int $userId = null): void
    {
        if ($this->overall_status === self::STATUS_COMPLETED) {
            return;
        }

        $oldTopic = $this->approvedTopic;
        $title = $oldTopic ? $oldTopic->topic_title : 'topic';
        $reviewerId = $userId ?? auth()->id();

        $this->topics()->update([
            'status' => 'Submitted',
            'feedback' => $feedback,
            'reviewed_at' => now(),
            'reviewed_by' => $reviewerId,
        ]);

        $this->update([
            'approved_topic_id' => null,
            'overall_status' => self::STATUS_TOPIC_PENDING,
        ]);

        $this->updateProgress();

        $logMsg = $feedback
            ? "Approval for topic '{$title}' was revoked. Feedback: {$feedback}"
            : "Approval for topic '{$title}' was revoked and reset for review.";

        $this->logActivity('Topic Approval Revoked', $logMsg, $reviewerId);
    }

    /**
     * Requests modification from the student for all proposed topics.
     */
    public function requestTopicModification(?string $feedback = null, ?int $userId = null): void
    {
        if ($this->overall_status === self::STATUS_COMPLETED) {
            return;
        }

        $reviewerId = $userId ?? auth()->id();

        $this->topics()->update([
            'status' => 'Modification Requested',
            'feedback' => $feedback,
            'reviewed_at' => now(),
            'reviewed_by' => $reviewerId,
        ]);

        $this->update([
            'approved_topic_id' => null,
            'overall_status' => self::STATUS_TOPIC_REVISION,
        ]);

        $this->updateProgress();

        $this->logActivity('Topic Modification Requested', "Requested topic modification. Feedback: {$feedback}", $reviewerId);
    }

    public function logActivity(string $action, ?string $details = null, ?int $userId = null): void
    {
        $this->activities()->create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'details' => $details,
        ]);
    }

    public function getActivityModule(): string
    {
        return 'Student Projects';
    }
}
