<?php

namespace App\Console\Commands;

use App\Models\ProjectSubmission;
use App\Models\ProjectTopic;
use App\Models\StudentProject;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileProjectStatusesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'projects:reconcile-statuses {--dry-run : Preview changes without modifying the database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Safely reconcile Academic Project statuses, topic split-brains, stale pending versions, and progress percentages.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->info('Running in DRY-RUN mode — no database changes will be written.');
        }

        $summary = [
            'split_brain_topics_fixed' => 0,
            'superseded_submissions' => 0,
            'topic_revision_status_fixed' => 0,
            'progress_or_status_updated' => 0,
            'marked_completed' => 0,
        ];

        $projects = StudentProject::with(['projectSession.stages', 'topics', 'submissions', 'approvedTopic'])->get();

        $runner = function () use ($projects, $dryRun, &$summary): void {
            foreach ($projects as $project) {
                $originalStatus = $project->overall_status;
                $originalProgress = (int) $project->progress_percentage;
                $originalStageId = $project->current_stage_id;

                // 1. Fix split-brain topics: approved_topic_id is set and topic is Approved,
                //    but later duplicate 'Submitted' topics were created and overall_status flipped to 'Topic Pending'.
                if ($project->approved_topic_id !== null && $project->approvedTopic?->status === 'Approved') {
                    $staleSubmittedTopics = ProjectTopic::where('student_project_id', $project->id)
                        ->where('id', '!=', $project->approved_topic_id)
                        ->where('status', 'Submitted')
                        ->get();

                    if ($staleSubmittedTopics->isNotEmpty() || $project->overall_status === StudentProject::STATUS_TOPIC_PENDING) {
                        $summary['split_brain_topics_fixed']++;
                        $this->line("  [Project #{$project->id}] Fixing post-approval topic split-brain ({$staleSubmittedTopics->count()} stale submitted topic(s)).");

                        if (! $dryRun) {
                            if ($staleSubmittedTopics->isNotEmpty()) {
                                ProjectTopic::whereIn('id', $staleSubmittedTopics->pluck('id'))->delete();
                            }

                            if ($project->overall_status === StudentProject::STATUS_TOPIC_PENDING) {
                                $hasCorrections = $project->submissions()->where('status', 'Corrections Required')->exists();
                                $hasSubmissions = $project->submissions()->exists();

                                $project->overall_status = $hasCorrections
                                    ? StudentProject::STATUS_CORRECTIONS_REQUIRED
                                    : ($hasSubmissions ? StudentProject::STATUS_IN_PROGRESS : StudentProject::STATUS_TOPIC_APPROVED);
                                $project->save();
                            }
                        }
                    }
                }

                // 2. Supersede older 'Submitted' versions on any stage that already has an 'Approved' submission.
                $approvedStageIds = $project->submissions
                    ->where('status', 'Approved')
                    ->pluck('stage_id')
                    ->unique();

                foreach ($approvedStageIds as $stageId) {
                    $stalePending = ProjectSubmission::where('student_project_id', $project->id)
                        ->where('stage_id', $stageId)
                        ->where('status', 'Submitted')
                        ->get();

                    if ($stalePending->isNotEmpty()) {
                        $summary['superseded_submissions'] += $stalePending->count();
                        $this->line("  [Project #{$project->id}] Superseding {$stalePending->count()} stale pending submission(s) on already-approved stage #{$stageId}.");

                        if (! $dryRun) {
                            ProjectSubmission::whereIn('id', $stalePending->pluck('id'))
                                ->update(['status' => 'Superseded']);
                        }
                    }
                }

                // 3. Separate overloaded 'Corrections Required' without an approved topic into 'Topic Revision Required'.
                if ($project->approved_topic_id === null && $project->overall_status === StudentProject::STATUS_CORRECTIONS_REQUIRED) {
                    $summary['topic_revision_status_fixed']++;
                    $this->line("  [Project #{$project->id}] Updating topic-phase 'Corrections Required' -> 'Topic Revision Required'.");

                    if (! $dryRun) {
                        $project->overall_status = StudentProject::STATUS_TOPIC_REVISION;
                        $project->save();
                    }
                }

                // 4. Recalculate progress percentage, current_stage_id, and Completed status.
                if (! $dryRun) {
                    $project->refresh();
                    $project->updateProgress();
                    $project->refresh();

                    if (
                        $project->overall_status !== $originalStatus
                        || (int) $project->progress_percentage !== $originalProgress
                        || $project->current_stage_id !== $originalStageId
                    ) {
                        $summary['progress_or_status_updated']++;
                        $this->line("  [Project #{$project->id}] {$originalStatus} ({$originalProgress}%) -> {$project->overall_status} ({$project->progress_percentage}%)");
                    }

                    if ($originalStatus !== StudentProject::STATUS_COMPLETED && $project->overall_status === StudentProject::STATUS_COMPLETED) {
                        $summary['marked_completed']++;
                    }
                } else {
                    $stages = $project->projectSession?->stages()->orderBy('stage_order')->get() ?? collect();
                    $totalStages = $stages->count();
                    if ($totalStages > 0) {
                        $approvedIds = $project->approvedStageIds();
                        $approvedCount = $stages->filter(fn ($s) => in_array((int) $s->id, $approvedIds, true))->count();
                        $newPct = min(100, max(0, (int) round(($approvedCount / $totalStages) * 100)));
                        $nextStage = $stages->first(fn ($s) => ! in_array((int) $s->id, $approvedIds, true));
                        $newStageId = $nextStage?->id ?? $stages->last()?->id;
                        $newStatus = ($approvedCount >= $totalStages && $project->approved_topic_id !== null)
                            ? StudentProject::STATUS_COMPLETED
                            : $project->overall_status;

                        if ($newStatus !== $originalStatus || $newPct !== $originalProgress || $newStageId !== $originalStageId) {
                            $summary['progress_or_status_updated']++;
                            $this->line("  [Project #{$project->id}] (dry-run) {$originalStatus} ({$originalProgress}%) -> {$newStatus} ({$newPct}%)");
                        }

                        if ($originalStatus !== StudentProject::STATUS_COMPLETED && $newStatus === StudentProject::STATUS_COMPLETED) {
                            $summary['marked_completed']++;
                        }
                    }
                }
            }
        };

        if ($dryRun) {
            $runner();
        } else {
            DB::transaction($runner);
        }

        $this->newLine();
        $this->table(
            ['Metric', 'Count'],
            [
                ['Split-brain topics fixed', $summary['split_brain_topics_fixed']],
                ['Stale pending submissions superseded', $summary['superseded_submissions']],
                ['Topic revision statuses separated', $summary['topic_revision_status_fixed']],
                ['Projects updated (status/progress/stage)', $summary['progress_or_status_updated']],
                ['Projects newly marked Completed', $summary['marked_completed']],
            ]
        );

        return self::SUCCESS;
    }
}
