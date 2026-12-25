<?php

use App\Models\ProjectMessage;
use App\Models\ProjectSubmission;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentProject;
use App\Services\PaymentAccessService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] class extends Component {
    use WithFileUploads;

    public int $projectId;
    public string $activeTab = 'submissions'; // 'submissions', 'topics', 'chat', 'activity'

    // Chat Message
    public string $chat_message = '';
    public $chat_attachment = null;

    // Supervisor Reassignment
    public bool $showSupervisorModal = false;
    public ?int $assign_supervisor_id = null;

    public bool $showTopicReviewModal = false;
    public ?int $selectedTopicIdToApprove = null;
    public string $topic_action = 'Approved';
    public ?string $topic_feedback = null;

    protected function isChatParticipant(StudentProject $project): bool
    {
        $user = auth()->user();
        $student = Student::where('email', $user->email)->first();
        $isOwner = $student && (int) $project->student_id === (int) $student->id;
        $isSupervisor = $project->supervisor && strtolower((string) $user->email) === strtolower((string) $project->supervisor->email);

        return $isOwner || $isSupervisor;
    }

    public function mount(StudentProject $project): void
    {
        $user = auth()->user();
        $student = Student::where('email', $user->email)->first();
        $staff = Staff::where('email', $user->email)->first();

        $isOwner = $student && (int) $project->student_id === (int) $student->id;
        $isAssignedSupervisor = $staff && (int) $project->supervisor_id === (int) $staff->id;
        $canViewAllProjects = $user->can('projects.view');

        if (! $isOwner && ! $isAssignedSupervisor && ! $canViewAllProjects) {
            abort(403, 'Unauthorized access to project workspace.');
        }

        if ($user->institution_id && (int) $project->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized. This project belongs to another institution.');
        }

        if ($isOwner && $project->projectSession?->academicSession) {
            $missing = app(PaymentAccessService::class)->getMissingInvoicesForProjects($student, $project->projectSession->academicSession);
            if ($missing->isNotEmpty()) {
                abort(403, 'Project fee payment is required before accessing this project workspace.');
            }
        }

        $this->projectId = $project->id;
    }

    public function openAssignSupervisor(): void
    {
        Gate::authorize('projects.assign_supervisors');

        $project = StudentProject::findOrFail($this->projectId);
        $this->assign_supervisor_id = $project->supervisor_id;
        $this->showSupervisorModal = true;
    }

    public function assignSupervisor(): void
    {
        Gate::authorize('projects.assign_supervisors');

        $this->validate([
            'assign_supervisor_id' => 'required|exists:staff,id',
        ]);

        $project = StudentProject::findOrFail($this->projectId);
        $staff = Staff::findOrFail($this->assign_supervisor_id);

        if (auth()->user()->institution_id && (int) $staff->institution_id !== (int) auth()->user()->institution_id) {
            abort(403, 'Unauthorized. Selected supervisor belongs to another institution.');
        }

        $oldName = $project->supervisor ? "{$project->supervisor->first_name} {$project->supervisor->last_name}" : 'Unassigned';
        $project->update(['supervisor_id' => $staff->id]);
        $project->logActivity('Supervisor Reassigned', "Changed supervisor from {$oldName} to {$staff->first_name} {$staff->last_name}", auth()->id());

        $this->showSupervisorModal = false;
        Flux::toast('Supervisor updated successfully.', variant: 'success');
    }

    public function openTopicReviewModal(): void
    {
        Gate::authorize('projects.review_topics');

        $project = StudentProject::with(['topics', 'approvedTopic'])->findOrFail($this->projectId);
        $this->selectedTopicIdToApprove = $project->approved_topic_id
            ?? $project->topics()->where('status', 'Submitted')->first()?->id
            ?? $project->topics()->first()?->id;
        $this->topic_action = 'Approved';
        $this->topic_feedback = $project->approvedTopic?->feedback ?? '';
        $this->showTopicReviewModal = true;
    }

    public function processTopicReview(): void
    {
        Gate::authorize('projects.review_topics');

        $project = StudentProject::with('topics')->findOrFail($this->projectId);
        if ($project->overall_status === StudentProject::STATUS_COMPLETED) {
            Flux::toast('Topic changes are not allowed on a completed project.', variant: 'warning');

            return;
        }

        if ($this->topic_action === 'Approved') {
            if (! $this->selectedTopicIdToApprove) {
                Flux::toast('Please select a topic option to approve.', variant: 'warning');

                return;
            }

            $project->approveTopic($this->selectedTopicIdToApprove, $this->topic_feedback);
            Flux::toast('Selected topic approved successfully.', variant: 'success');
        } elseif ($this->topic_action === 'Revoked') {
            $project->revokeTopicApproval($this->topic_feedback);
            Flux::toast('Topic approval revoked successfully. Reset to topic review.', variant: 'success');
        } else {
            $project->requestTopicModification($this->topic_feedback);
            Flux::toast('Topic revision requested from student.', variant: 'success');
        }

        $this->showTopicReviewModal = false;
    }

    public function approveSpecificTopic(int $topicId): void
    {
        Gate::authorize('projects.review_topics');

        $project = StudentProject::with('topics')->findOrFail($this->projectId);
        if ($project->overall_status === StudentProject::STATUS_COMPLETED) {
            Flux::toast('Topic changes are not allowed on a completed project.', variant: 'warning');

            return;
        }

        $project->approveTopic($topicId);
        Flux::toast('Selected topic approved successfully.', variant: 'success');
    }

    public function revokeTopicApproval(): void
    {
        Gate::authorize('projects.review_topics');

        $project = StudentProject::with('topics')->findOrFail($this->projectId);
        if ($project->overall_status === StudentProject::STATUS_COMPLETED) {
            Flux::toast('Cannot revoke topic approval on a completed project.', variant: 'warning');

            return;
        }

        $project->revokeTopicApproval();
        Flux::toast('Topic approval revoked successfully.', variant: 'success');
    }

    public function updatedActiveTab(string $tab): void
    {
        if ($tab === 'chat') {
            $project = StudentProject::with('supervisor')->find($this->projectId);
            if ($project && $this->isChatParticipant($project)) {
                $project->markMessagesAsReadForUser(auth()->id());
            }
        }
    }

    public function sendMessage(): void
    {
        $this->validate([
            'chat_message' => 'required|string',
            'chat_attachment' => 'nullable|file|max:10240',
        ]);

        $project = StudentProject::findOrFail($this->projectId);

        $attachmentPath = null;
        $attachmentName = null;
        if ($this->chat_attachment) {
            $attachmentName = $this->chat_attachment->getClientOriginalName();
            $attachmentPath = $this->chat_attachment->store('project_messages', 'public');
        }

        ProjectMessage::create([
            'student_project_id' => $project->id,
            'sender_id' => auth()->id(),
            'message' => $this->chat_message,
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
        ]);

        $project->logActivity('Message Sent', 'Sent a message in project chat.', auth()->id());

        $this->chat_message = '';
        $this->chat_attachment = null;
    }

    public function with(): array
    {
        $project = StudentProject::with([
            'student',
            'department',
            'program',
            'supervisor',
            'projectSession.stages',
            'approvedTopic',
            'topics',
            'submissions.stage',
            'messages.sender',
            'activities.user',
        ])->findOrFail($this->projectId);

        $staffMembers = Staff::where('institution_id', auth()->user()->institution_id)->get();

        return compact('project', 'staffMembers');
    }
};
?>

<div>
    <!-- Workspace Header -->
    <div class="mb-6 bg-white dark:bg-zinc-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4 sm:p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-3">
                    <h2 class="text-xl sm:text-2xl font-bold text-gray-900 dark:text-white">{{ $project->student->first_name }} {{ $project->student->last_name }}</h2>
                    <flux:badge :variant="$project->overall_status === 'Completed' ? 'success' : 'warning'">
                        {{ $project->overall_status }}
                    </flux:badge>
                </div>
                <p class="text-xs font-mono text-gray-500 mt-1">Matric Number: {{ $project->student->matric_number }} | Department: {{ $project->department?->name ?? 'N/A' }} | Program: <span class="px-2 py-0.5 text-xs font-bold text-gray-800 dark:text-gray-200 bg-gray-100 dark:bg-zinc-800 rounded border border-gray-200 dark:border-gray-700 inline-block">{{ $project->program->acronym ?? $project->program->name }}</span></p>
            </div>

            <div class="flex items-center gap-4">
                <div class="text-left md:text-right text-xs">
                    <span class="text-gray-500">Supervisor:</span>
                    <div class="flex items-center gap-1.5 justify-start md:justify-end">
                        <p class="font-bold text-gray-900 dark:text-white">{{ $project->supervisor ? $project->supervisor->first_name . ' ' . $project->supervisor->last_name : 'Unassigned' }}</p>
                        @can('projects.assign_supervisors')
                            <button wire:click="openAssignSupervisor" title="Change / Reassign Supervisor" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium text-xs flex items-center gap-0.5">
                                <flux:icon.pencil-square class="w-3.5 h-3.5 inline" />
                                <span>Change</span>
                            </button>
                        @endcan
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4 pt-4 border-t border-gray-100 dark:border-gray-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <span class="text-xs text-gray-500 font-medium">Approved Official Topic:</span>
                <p class="font-semibold text-gray-900 dark:text-white text-sm sm:text-base mt-0.5">
                    {{ $project->approvedTopic?->topic_title ?: 'Topic Pending Approval' }}
                </p>
            </div>
            @can('projects.review_topics')
                @if($project->overall_status !== \App\Models\StudentProject::STATUS_COMPLETED)
                    <div class="flex items-center gap-2">
                        <flux:button wire:click="openTopicReviewModal" variant="subtle" size="xs" icon="pencil-square">
                            {{ $project->approved_topic_id ? 'Change Topic' : 'Review Topics' }}
                        </flux:button>
                        @if($project->approved_topic_id)
                            <flux:button wire:click="revokeTopicApproval" wire:confirm="Are you sure you want to revoke approval for this topic?" variant="danger" size="xs" icon="arrow-path">
                                Revoke Approval
                            </flux:button>
                        @endif
                    </div>
                @endif
            @endcan
        </div>

        <!-- Progress Pipeline -->
        <div class="mt-6 pt-4 border-t border-gray-100 dark:border-gray-800">
            <div class="flex justify-between text-xs font-semibold text-gray-700 dark:text-gray-300 mb-2">
                <span>Supervision Progress</span>
                <span>{{ $project->progress_percentage }}% Completed</span>
            </div>
            <div class="w-full bg-gray-200 rounded-full h-2.5 dark:bg-gray-700">
                <div class="bg-indigo-600 h-2.5 rounded-full transition-all" style="width: {{ $project->progress_percentage }}%"></div>
            </div>
        </div>
    </div>

    <!-- Workspace Tabs -->
    <div class="flex border-b border-gray-200 dark:border-gray-800 mb-6 gap-3 sm:gap-6 overflow-x-auto whitespace-nowrap scrollbar-none pb-1">
        <button wire:click="$set('activeTab', 'submissions')" class="pb-3 text-xs sm:text-sm font-semibold border-b-2 transition {{ $activeTab === 'submissions' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' }}">
            Stage Submissions & History
        </button>
        <button wire:click="$set('activeTab', 'topics')" class="pb-3 text-xs sm:text-sm font-semibold border-b-2 transition {{ $activeTab === 'topics' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' }}">
            Topic Proposals
        </button>
        <button wire:click="$set('activeTab', 'chat')" class="pb-3 text-xs sm:text-sm font-semibold border-b-2 transition {{ $activeTab === 'chat' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' }}">
            Communication Hub
        </button>
        <button wire:click="$set('activeTab', 'activity')" class="pb-3 text-xs sm:text-sm font-semibold border-b-2 transition {{ $activeTab === 'activity' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' }}">
            Activity History Log
        </button>
    </div>

    <!-- Tab 1: Submissions -->
    @if($activeTab === 'submissions')
        <div class="space-y-4">
            @forelse($project->submissions as $sub)
                <div class="bg-white dark:bg-zinc-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4 sm:p-5">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-gray-900 dark:text-white text-sm sm:text-base">{{ $sub->stage->title }}</span>
                            <flux:badge variant="subtle">Version {{ $sub->version_number }}</flux:badge>
                        </div>
                        <flux:badge :variant="$sub->status === 'Approved' ? 'success' : ($sub->status === 'Corrections Required' ? 'danger' : 'warning')">
                            {{ $sub->status }}
                        </flux:badge>
                    </div>

                    <div class="mt-2 text-xs text-gray-500 flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                        <span>Submitted at: {{ $sub->created_at->format('M d, Y h:i A') }}</span>
                        @if($sub->file_path)
                            <a href="{{ Storage::url($sub->file_path) }}" target="_blank" class="text-indigo-600 font-medium hover:underline flex items-center gap-1">
                                <flux:icon.arrow-down-tray class="w-3.5 h-3.5" /> Download Student File
                            </a>
                        @endif
                    </div>

                    @if($sub->student_remarks)
                        <div class="mt-3 text-xs text-gray-600 dark:text-gray-400">
                            <span class="font-semibold">Student Remarks:</span> {{ $sub->student_remarks }}
                        </div>
                    @endif

                    @if($sub->supervisor_feedback)
                        <div class="mt-3 p-3 bg-gray-50 dark:bg-zinc-800/50 border border-gray-200 dark:border-gray-700 rounded-lg text-xs">
                            <span class="font-bold text-gray-800 dark:text-gray-200">Supervisor Feedback:</span>
                            <p class="text-gray-600 dark:text-gray-400 mt-1">{{ $sub->supervisor_feedback }}</p>

                            @if($sub->supervisor_file_path)
                                <div class="mt-2 pt-2 border-t text-xs">
                                    <a href="{{ Storage::url($sub->supervisor_file_path) }}" target="_blank" class="text-indigo-600 dark:text-indigo-400 font-semibold hover:underline flex items-center gap-1">
                                        <flux:icon.paper-clip class="w-3.5 h-3.5" /> Download Supervisor Annotated Document
                                    </a>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="bg-white dark:bg-zinc-900 border border-gray-200 dark:border-gray-800 rounded-xl p-8 sm:p-12 text-center text-gray-500 text-sm">
                    No submissions uploaded for this project yet.
                </div>
            @endforelse
        </div>
    @endif

    <!-- Tab 2: Topics -->
    @if($activeTab === 'topics')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($project->topics as $tpc)
                <div class="bg-white dark:bg-zinc-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4 sm:p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">Option {{ $tpc->topic_order }}</span>
                        <flux:badge :variant="$tpc->status === 'Approved' ? 'success' : ($tpc->status === 'Rejected' ? 'danger' : 'warning')">
                            {{ $tpc->status }}
                        </flux:badge>
                    </div>

                    <h4 class="font-bold text-gray-900 dark:text-white text-sm sm:text-base mt-2">{{ $tpc->topic_title }}</h4>
                    <p class="text-xs text-gray-500 mt-1">{{ $tpc->description }}</p>

                    @if($tpc->feedback)
                        <div class="mt-3 p-3 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900/50 rounded-lg text-xs text-amber-900 dark:text-amber-200">
                            <span class="font-semibold">Review Feedback:</span> {{ $tpc->feedback }}
                        </div>
                    @endif

                    @if(auth()->user()->can('projects.view') || auth()->user()->can('projects.review_topics'))
                        <div class="mt-4 pt-3 border-t border-gray-100 dark:border-gray-800 flex items-center justify-end gap-2">
                            @if($tpc->status !== 'Approved')
                                <flux:button wire:click="approveSpecificTopic({{ $tpc->id }})" variant="primary" size="xs" icon="check">
                                    Approve This Option
                                </flux:button>
                            @else
                                <flux:button wire:click="revokeTopicApproval" wire:confirm="Are you sure you want to revoke approval for this topic?" variant="danger" size="xs" icon="arrow-path">
                                    Revoke Approval
                                </flux:button>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="col-span-full bg-white dark:bg-zinc-900 border border-gray-200 dark:border-gray-800 rounded-xl p-8 sm:p-12 text-center text-gray-500 text-sm">
                    No topic proposals submitted.
                </div>
            @endforelse
        </div>
    @endif

    <!-- Tab 3: Chat -->
    @if($activeTab === 'chat')
        <div class="bg-white dark:bg-zinc-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4 sm:p-6">
            <h3 class="text-base sm:text-lg font-bold text-gray-900 dark:text-white mb-4">Project Discussion Thread</h3>

            <div class="space-y-4 max-h-96 overflow-y-auto p-4 border border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-zinc-800/30 mb-4">
                @forelse($project->messages as $msg)
                    <div class="flex flex-col {{ $msg->sender_id === auth()->id() ? 'items-end' : 'items-start' }}">
                        <div class="max-w-xs sm:max-w-md p-3 rounded-2xl text-xs {{ $msg->sender_id === auth()->id() ? 'bg-indigo-600 text-white rounded-tr-none' : 'bg-white dark:bg-zinc-900 border border-gray-200 dark:border-gray-800 text-gray-900 dark:text-white rounded-tl-none' }}">
                            <div class="font-bold text-[10px] opacity-75 mb-1">{{ $msg->sender->name }}</div>
                            <div>{{ $msg->message }}</div>
                            @if($msg->attachment_path)
                                <div class="mt-2 pt-1 border-t border-white/20">
                                    <a href="{{ Storage::url($msg->attachment_path) }}" target="_blank" class="underline font-medium">Attachment: {{ $msg->attachment_name }}</a>
                                </div>
                            @endif
                        </div>
                        <span class="text-[10px] text-gray-400 mt-1">{{ $msg->created_at->format('M d, h:i A') }}</span>
                    </div>
                @empty
                    <p class="text-xs text-gray-500 text-center py-6">No messages in chat thread yet.</p>
                @endforelse
            </div>

            <div class="space-y-2">
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                    <flux:input wire:model="chat_message" placeholder="Type message..." class="flex-1" />
                    <flux:button wire:click="sendMessage" variant="primary" icon="paper-airplane" class="w-full sm:w-auto">Send</flux:button>
                </div>
                <div class="flex items-center gap-2">
                    <label class="inline-flex items-center gap-1.5 text-xs text-gray-600 dark:text-gray-400 cursor-pointer hover:text-indigo-600 dark:hover:text-indigo-400">
                        <flux:icon.paper-clip class="w-3.5 h-3.5" />
                        <span>{{ $chat_attachment ? $chat_attachment->getClientOriginalName() : __('Attach file (optional, max 10 MB)') }}</span>
                        <input type="file" wire:model="chat_attachment" class="sr-only" />
                    </label>
                </div>
            </div>
        </div>
    @endif

    <!-- Tab 4: Activity History -->
    @if($activeTab === 'activity')
        <div class="bg-white dark:bg-zinc-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4 sm:p-6">
            <h3 class="text-base sm:text-lg font-bold text-gray-900 dark:text-white mb-4">Project Activity Audit Log</h3>

            <div class="space-y-4">
                @forelse($project->activities as $act)
                    <div class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 dark:border-gray-800 bg-gray-50/50 dark:bg-zinc-800/40">
                        <div class="p-2 bg-indigo-100 text-indigo-600 dark:bg-indigo-900/50 dark:text-indigo-300 rounded-full text-xs shrink-0">
                            <flux:icon.clock class="w-4 h-4" />
                        </div>
                        <div>
                            <div class="font-bold text-xs text-gray-900 dark:text-white">{{ $act->action }}</div>
                            <p class="text-xs text-gray-500 mt-0.5">{{ $act->details }}</p>
                            <span class="text-[10px] text-gray-400">{{ $act->created_at->format('M d, Y h:i A') }} by {{ $act->user?->name ?? 'System' }}</span>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-gray-500 text-center py-6">No activity recorded yet.</p>
                @endforelse
            </div>
        </div>
    @endif

    <!-- Change Supervisor Modal -->
    <flux:modal wire:model="showSupervisorModal" class="w-full max-w-full sm:max-w-md">
        <div class="space-y-6">
            <div>
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">Change / Reassign Supervisor</h3>
                <p class="text-xs text-gray-500">Select a staff member to supervise this student project.</p>
            </div>

            <div class="space-y-4">
                <flux:select wire:model="assign_supervisor_id" label="Supervisor Staff Member" class="!text-gray-900 dark:!text-white font-semibold">
                    <option value="">Select Lecturer / Staff</option>
                    @foreach($staffMembers as $stf)
                        <option value="{{ $stf->id }}">{{ $stf->first_name }} {{ $stf->last_name }} ({{ $stf->staff_number }})</option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex justify-end gap-3 pt-4 border-t">
                <flux:button wire:click="$set('showSupervisorModal', false)" variant="subtle">Cancel</flux:button>
                <flux:button wire:click="assignSupervisor" variant="primary">Update Supervisor</flux:button>
            </div>
        </div>
    </flux:modal>

    <!-- Topic Review Modal -->
    <flux:modal wire:model="showTopicReviewModal" class="w-full max-w-full sm:max-w-xl">
        <div class="space-y-6">
            <div>
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">Review Topics for {{ $project->student->first_name }} {{ $project->student->last_name }}</h3>
                <p class="text-xs text-gray-500">Matric: {{ $project->student->matric_number }} | Program: {{ $project->program->acronym ?? $project->program->name }}</p>
            </div>

            @if($project->approvedTopic)
                <div class="p-3 bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 rounded-lg text-xs text-emerald-900 dark:text-emerald-200 flex items-center justify-between">
                    <div>
                        <span class="font-bold">Currently Approved:</span> Option {{ $project->approvedTopic->topic_order }} — {{ $project->approvedTopic->topic_title }}
                    </div>
                    <flux:badge variant="success" size="sm">Approved</flux:badge>
                </div>
            @endif

            <div class="space-y-4">
                <label class="block text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-gray-400">Proposed Topics Submitted:</label>

                <div class="space-y-3">
                    @foreach($project->topics as $tpc)
                        <label class="p-3 rounded-lg border flex items-start gap-3 cursor-pointer transition {{ $selectedTopicIdToApprove == $tpc->id ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-950/30' : 'border-gray-200 dark:border-gray-800' }}">
                            <input type="radio" wire:model="selectedTopicIdToApprove" value="{{ $tpc->id }}" name="topic_option" class="mt-1 text-indigo-600">
                            <div class="flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-sm text-gray-900 dark:text-white">Option {{ $tpc->topic_order }}: {{ $tpc->topic_title }}</span>
                                    <flux:badge :variant="$tpc->status === 'Approved' ? 'success' : ($tpc->status === 'Rejected' ? 'danger' : 'warning')" size="sm">
                                        {{ $tpc->status }}
                                    </flux:badge>
                                </div>
                                @if($tpc->description)
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ $tpc->description }}</p>
                                @endif
                            </div>
                        </label>
                    @endforeach
                </div>

                <flux:select wire:model="topic_action" label="Coordinator Decision">
                    <option value="Approved">{{ $project->approved_topic_id ? 'Approve Selected Option (Change Approval)' : 'Approve Selected Option as Official Topic' }}</option>
                    <option value="Modification Requested">Request Topic Modification from Student</option>
                    @if($project->approved_topic_id)
                        <option value="Revoked">Revoke Topic Approval (Reset to Pending)</option>
                    @endif
                </flux:select>

                <flux:textarea wire:model="topic_feedback" label="Remarks / Feedback Comments" rows="3" placeholder="Enter comments or instructions for student..." />
            </div>

            <div class="flex items-center justify-between gap-3 pt-4 border-t border-gray-100 dark:border-gray-800">
                <div>
                    @if($project->approved_topic_id)
                        <flux:button wire:click="revokeTopicApproval" wire:confirm="Are you sure you want to revoke approval for this topic?" variant="danger" size="sm" icon="arrow-path">
                            Revoke Approval
                        </flux:button>
                    @endif
                </div>
                <div class="flex gap-2">
                    <flux:button wire:click="$set('showTopicReviewModal', false)" variant="subtle">Cancel</flux:button>
                    <flux:button wire:click="processTopicReview" variant="primary">Submit Decision</flux:button>
                </div>
            </div>
        </div>
    </flux:modal>
</div>
