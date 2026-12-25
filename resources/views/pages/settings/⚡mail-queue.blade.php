<?php

use App\Models\EmailLog;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Email Queue')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = 'pending';

    #[Url]
    public string $search = '';

    // Inspect Failed Job modal state
    public ?int $inspectingFailedJobId = null;

    public string $inspectingFailedUuid = '';

    public string $inspectingFailedName = '';

    public string $inspectingFailedAt = '';

    public string $inspectingFailedException = '';

    // View Sent Email modal state
    public ?int $viewingEmailId = null;

    public string $viewingEmailSubject = '';

    public string $viewingEmailRecipient = '';

    public string $viewingEmailSender = '';

    public string $viewingEmailMailable = '';

    public string $viewingEmailSentAt = '';

    public ?string $viewingEmailHtml = null;

    public ?string $viewingEmailText = null;

    public function mount(): void
    {
        Gate::authorize('system.manage');

        if (! in_array($this->tab, ['pending', 'failed', 'sent'], true)) {
            $this->tab = 'pending';
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['pending', 'failed', 'sent'], true)) {
            $this->tab = $tab;
            $this->resetPage();
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function processPendingQueue(): void
    {
        Gate::authorize('system.manage');

        try {
            Artisan::call('queue:work', [
                '--stop-when-empty' => true,
                '--max-time' => 25,
                '--tries' => 1,
            ]);

            ActivityLogger::log(
                action: 'processed',
                module: 'Email Queue',
                description: 'Manually processed pending queue jobs from Settings',
            );

            $this->dispatch('notify', [
                'type' => 'success',
                'message' => __('Pending queue processed. Check the Sent or Failed tabs for delivery results.'),
            ]);
        } catch (\Throwable $e) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Queue processing failed: ').$e->getMessage(),
            ]);
        }
    }

    public function deletePendingJob(int $jobId): void
    {
        Gate::authorize('system.manage');

        if (! Schema::hasTable('jobs')) {
            return;
        }

        $deleted = DB::table('jobs')->where('id', $jobId)->delete();

        if ($deleted > 0) {
            ActivityLogger::log(
                action: 'deleted',
                module: 'Email Queue',
                description: "Deleted pending queue job #{$jobId}",
            );

            $this->dispatch('notify', [
                'type' => 'success',
                'message' => __('Pending job #:id removed from queue.', ['id' => $jobId]),
            ]);
        }
    }

    public function flushPendingQueue(): void
    {
        Gate::authorize('system.manage');

        $count = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;

        if ($count > 0) {
            if (config('queue.default') === 'database') {
                Artisan::call('queue:clear', ['--force' => true]);
            } else {
                DB::table('jobs')->delete();
            }

            ActivityLogger::log(
                action: 'flushed',
                module: 'Email Queue',
                description: "Flushed {$count} pending job(s) from the queue",
            );
        }

        $this->js('$flux.modal("flush-pending-modal").close()');

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $count > 0
                ? __('Flushed :count pending job(s) from the queue.', ['count' => $count])
                : __('The pending queue is already empty.'),
        ]);
    }

    public function inspectFailedJob(int $failedJobId): void
    {
        Gate::authorize('system.manage');

        if (! Schema::hasTable('failed_jobs')) {
            return;
        }

        $job = DB::table('failed_jobs')->where('id', $failedJobId)->first();
        if (! $job) {
            return;
        }

        $this->inspectingFailedJobId = (int) $job->id;
        $this->inspectingFailedUuid = (string) $job->uuid;
        $this->inspectingFailedName = $this->extractJobDisplayName((string) $job->payload);
        $this->inspectingFailedAt = (string) $job->failed_at;
        $this->inspectingFailedException = (string) $job->exception;

        $this->js('$flux.modal("inspect-failed-job").show()');
    }

    public function retryFailedJob(string $uuid): void
    {
        Gate::authorize('system.manage');

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        ActivityLogger::log(
            action: 'retried',
            module: 'Email Queue',
            description: "Queued failed job {$uuid} for retry",
        );

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => __('Failed job pushed back onto the pending queue for retry.'),
        ]);
    }

    public function deleteFailedJob(string $uuid): void
    {
        Gate::authorize('system.manage');

        Artisan::call('queue:forget', ['id' => $uuid]);

        ActivityLogger::log(
            action: 'deleted',
            module: 'Email Queue',
            description: "Deleted failed job {$uuid}",
        );

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => __('Failed job deleted.'),
        ]);
    }

    public function flushFailedJobs(): void
    {
        Gate::authorize('system.manage');

        $count = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        if ($count > 0) {
            Artisan::call('queue:flush');

            ActivityLogger::log(
                action: 'flushed',
                module: 'Email Queue',
                description: "Cleaned {$count} failed job(s) from failed_jobs",
            );
        }

        $this->js('$flux.modal("flush-failed-modal").close()');

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $count > 0
                ? __('Cleaned :count failed job(s).', ['count' => $count])
                : __('There are no failed jobs to clean.'),
        ]);
    }

    public function viewSentEmail(int $logId): void
    {
        Gate::authorize('system.manage');

        $log = EmailLog::query()->find($logId);
        if (! $log) {
            return;
        }

        $this->viewingEmailId = $log->id;
        $this->viewingEmailSubject = $log->subject;
        $this->viewingEmailRecipient = $log->recipient_name
            ? "{$log->recipient_name} <{$log->recipient_email}>"
            : $log->recipient_email;
        $this->viewingEmailSender = $log->from_name
            ? "{$log->from_name} <{$log->from_address}>"
            : (string) ($log->from_address ?? '—');
        $this->viewingEmailMailable = (string) ($log->mailable ?? '');
        $this->viewingEmailSentAt = $log->sent_at?->format('M j, Y H:i:s') ?? '';
        $this->viewingEmailHtml = $log->body_html;
        $this->viewingEmailText = $log->body_text;

        $this->js('$flux.modal("view-sent-email").show()');
    }

    public function deleteSentLog(int $logId): void
    {
        Gate::authorize('system.manage');

        $deleted = EmailLog::query()->whereKey($logId)->delete();

        if ($deleted > 0) {
            $this->dispatch('notify', [
                'type' => 'success',
                'message' => __('Sent email log deleted.'),
            ]);
        }
    }

    public function clearSentLogs(): void
    {
        Gate::authorize('system.manage');

        $count = Schema::hasTable('email_logs') ? EmailLog::query()->count() : 0;

        if ($count > 0) {
            EmailLog::query()->delete();

            ActivityLogger::log(
                action: 'cleared',
                module: 'Email Queue',
                description: "Cleared {$count} sent email log(s)",
            );
        }

        $this->js('$flux.modal("clear-sent-modal").close()');

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => $count > 0
                ? __('Cleared :count sent email log(s).', ['count' => $count])
                : __('Sent email history is already empty.'),
        ]);
    }

    private function extractJobDisplayName(string $payload): string
    {
        $decoded = json_decode($payload, true);
        if (is_array($decoded) && ! empty($decoded['displayName']) && is_string($decoded['displayName'])) {
            return $decoded['displayName'];
        }

        return 'Queued Job';
    }

    private function extractFailureSummary(string $exception): string
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($exception)) ?: [];
        $firstLine = trim((string) ($lines[0] ?? 'Unknown error'));

        return mb_strlen($firstLine) > 180
            ? mb_substr($firstLine, 0, 177).'...'
            : $firstLine;
    }

    public function with(): array
    {
        $hasJobsTable = Schema::hasTable('jobs');
        $hasFailedTable = Schema::hasTable('failed_jobs');
        $hasEmailLogsTable = Schema::hasTable('email_logs');

        $pendingCount = $hasJobsTable ? DB::table('jobs')->count() : 0;
        $failedCount = $hasFailedTable ? DB::table('failed_jobs')->count() : 0;
        $sentCount = $hasEmailLogsTable ? EmailLog::query()->count() : 0;

        $term = trim($this->search);

        $pendingJobs = $hasJobsTable
            ? DB::table('jobs')
                ->when($term !== '', fn ($q) => $q->where('payload', 'like', "%{$term}%")->orWhere('queue', 'like', "%{$term}%"))
                ->orderByDesc('id')
                ->paginate(15, ['*'], 'pendingPage')
                ->through(function (object $job): object {
                    $fullName = $this->extractJobDisplayName((string) $job->payload);
                    $job->display_name = class_basename($fullName);
                    $job->full_name = $fullName;
                    $job->queued_at_formatted = Carbon::createFromTimestamp((int) $job->created_at)->format('M j, Y H:i:s');

                    return $job;
                })
            : collect();

        $failedJobs = $hasFailedTable
            ? DB::table('failed_jobs')
                ->when($term !== '', fn ($q) => $q->where('payload', 'like', "%{$term}%")->orWhere('exception', 'like', "%{$term}%")->orWhere('uuid', 'like', "%{$term}%"))
                ->orderByDesc('failed_at')
                ->paginate(15, ['*'], 'failedPage')
                ->through(function (object $job): object {
                    $fullName = $this->extractJobDisplayName((string) $job->payload);
                    $job->display_name = class_basename($fullName);
                    $job->full_name = $fullName;
                    $job->failure_summary = $this->extractFailureSummary((string) $job->exception);

                    return $job;
                })
            : collect();

        $sentLogs = $hasEmailLogsTable
            ? EmailLog::query()
                ->when($term !== '', function ($q) use ($term) {
                    $q->where('recipient_email', 'like', "%{$term}%")
                        ->orWhere('recipient_name', 'like', "%{$term}%")
                        ->orWhere('subject', 'like', "%{$term}%")
                        ->orWhere('mailable', 'like', "%{$term}%");
                })
                ->latest('sent_at')
                ->paginate(15, ['*'], 'sentPage')
            : collect();

        return [
            'pendingCount' => $pendingCount,
            'failedCount' => $failedCount,
            'sentCount' => $sentCount,
            'pendingJobs' => $pendingJobs,
            'failedJobs' => $failedJobs,
            'sentLogs' => $sentLogs,
            'queueDriver' => (string) config('queue.default'),
        ];
    }
}; ?>

<section class="w-full min-w-0">
    @include('partials.settings-heading')

    <x-pages::settings.layout
        :heading="__('Email Queue & Delivery')"
        :subheading="__('Monitor pending queued emails, inspect failure reasons, retry or clean failed jobs, and view sent emails.')"
        :wide="true"
    >
        <div class="space-y-5 sm:space-y-6 min-w-0">
            {{-- Summary Cards --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
                <flux:card class="p-4 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-amber-600 dark:text-amber-400 truncate">{{ __('Pending in Queue') }}</span>
                        <flux:badge size="sm" color="zinc" class="shrink-0">{{ $queueDriver }}</flux:badge>
                    </div>
                    <div class="mt-1 text-2xl font-bold text-zinc-900 dark:text-white">{{ number_format($pendingCount) }}</div>
                </flux:card>

                <flux:card class="p-4 min-w-0">
                    <div class="text-xs font-semibold uppercase tracking-wider text-red-600 dark:text-red-400 truncate">{{ __('Failed Emails / Jobs') }}</div>
                    <div class="mt-1 text-2xl font-bold text-red-700 dark:text-red-300">{{ number_format($failedCount) }}</div>
                </flux:card>

                <flux:card class="p-4 min-w-0">
                    <div class="text-xs font-semibold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 truncate">{{ __('Successfully Sent') }}</div>
                    <div class="mt-1 text-2xl font-bold text-emerald-700 dark:text-emerald-300">{{ number_format($sentCount) }}</div>
                </flux:card>
            </div>

            {{-- Responsive Tabs, Search & Action Controls --}}
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="grid grid-cols-3 sm:inline-flex items-center gap-1 p-1 rounded-xl bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 w-full sm:w-auto">
                    <button
                        type="button"
                        wire:click="setTab('pending')"
                        class="px-2.5 sm:px-3.5 py-2 sm:py-1.5 rounded-lg text-xs font-semibold transition-all text-center truncate {{ $tab === 'pending' ? 'bg-white dark:bg-zinc-900 text-zinc-900 dark:text-white shadow-sm' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' }}"
                    >
                        {{ __('Pending') }} ({{ $pendingCount }})
                    </button>
                    <button
                        type="button"
                        wire:click="setTab('failed')"
                        class="px-2.5 sm:px-3.5 py-2 sm:py-1.5 rounded-lg text-xs font-semibold transition-all text-center truncate {{ $tab === 'failed' ? 'bg-white dark:bg-zinc-900 text-zinc-900 dark:text-white shadow-sm' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' }}"
                    >
                        {{ __('Failed') }} ({{ $failedCount }})
                    </button>
                    <button
                        type="button"
                        wire:click="setTab('sent')"
                        class="px-2.5 sm:px-3.5 py-2 sm:py-1.5 rounded-lg text-xs font-semibold transition-all text-center truncate {{ $tab === 'sent' ? 'bg-white dark:bg-zinc-900 text-zinc-900 dark:text-white shadow-sm' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' }}"
                    >
                        {{ __('Sent') }} ({{ $sentCount }})
                    </button>
                </div>

                <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2 w-full lg:w-auto">
                    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search recipient, subject, error...')" class="w-full sm:flex-1 lg:w-64 lg:flex-none" />

                    <div class="flex flex-wrap items-center gap-2">
                        @if($tab === 'pending')
                            <flux:button size="sm" variant="primary" icon="play" wire:click="processPendingQueue" wire:loading.attr="disabled" :disabled="$pendingCount === 0" class="flex-1 sm:flex-none justify-center">
                                <span wire:loading.remove wire:target="processPendingQueue">{{ __('Run Queue Now') }}</span>
                                <span wire:loading wire:target="processPendingQueue">{{ __('Processing...') }}</span>
                            </flux:button>
                            <flux:modal.trigger name="flush-pending-modal">
                                <flux:button size="sm" variant="danger" icon="trash" :disabled="$pendingCount === 0" class="flex-1 sm:flex-none justify-center">
                                    {{ __('Flush Queue') }}
                                </flux:button>
                            </flux:modal.trigger>
                        @elseif($tab === 'failed')
                            <flux:modal.trigger name="flush-failed-modal">
                                <flux:button size="sm" variant="danger" icon="trash" :disabled="$failedCount === 0" class="w-full sm:w-auto justify-center">
                                    {{ __('Clean Failed Queue') }}
                                </flux:button>
                            </flux:modal.trigger>
                        @else
                            <flux:modal.trigger name="clear-sent-modal">
                                <flux:button size="sm" variant="outline" icon="trash" :disabled="$sentCount === 0" class="w-full sm:w-auto justify-center">
                                    {{ __('Clear Sent History') }}
                                </flux:button>
                            </flux:modal.trigger>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Pending Tab --}}
            @if($tab === 'pending')
                {{-- Mobile Cards (< md) --}}
                <div class="space-y-3 md:hidden">
                    @forelse($pendingJobs as $job)
                        <flux:card :key="'pending-card-'.$job->id" class="p-4 space-y-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-semibold text-sm text-zinc-900 dark:text-zinc-100 break-words">{{ $job->display_name }}</div>
                                    <div class="text-xs font-mono text-zinc-500 break-all">{{ $job->full_name }}</div>
                                </div>
                                <flux:badge size="sm" color="zinc" class="shrink-0">#{{ $job->id }}</flux:badge>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500">
                                <flux:badge size="sm" color="zinc">{{ $job->queue }}</flux:badge>
                                <span>{{ __('Attempts:') }} {{ $job->attempts }}</span>
                                <span>·</span>
                                <span>{{ $job->queued_at_formatted }}</span>
                            </div>
                            <div class="flex justify-end pt-2 border-t border-zinc-100 dark:border-zinc-800">
                                <flux:button size="xs" variant="ghost" color="red" icon="trash" wire:click="deletePendingJob({{ $job->id }})">
                                    {{ __('Delete') }}
                                </flux:button>
                            </div>
                        </flux:card>
                    @empty
                        <flux:card class="p-8 text-center text-sm text-zinc-500">
                            {{ __('No pending jobs in the queue.') }}
                        </flux:card>
                    @endforelse

                    @if($pendingJobs instanceof \Illuminate\Contracts\Pagination\Paginator && $pendingJobs->hasPages())
                        <div class="pt-2">{{ $pendingJobs->links() }}</div>
                    @endif
                </div>

                {{-- Tablet & Desktop Table (>= md) --}}
                <flux:card class="hidden md:block">
                    <div class="relative overflow-x-auto">
                        <flux:table :paginate="$pendingJobs">
                            <flux:table.columns>
                                <flux:table.column>{{ __('ID') }}</flux:table.column>
                                <flux:table.column>{{ __('Job / Email') }}</flux:table.column>
                                <flux:table.column class="hidden lg:table-cell">{{ __('Queue') }}</flux:table.column>
                                <flux:table.column>{{ __('Attempts') }}</flux:table.column>
                                <flux:table.column>{{ __('Queued At') }}</flux:table.column>
                                <flux:table.column class="text-right">{{ __('Actions') }}</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @forelse($pendingJobs as $job)
                                    <flux:table.row :key="'pending-'.$job->id">
                                        <flux:table.cell class="font-mono text-xs">#{{ $job->id }}</flux:table.cell>
                                        <flux:table.cell>
                                            <div class="font-medium text-zinc-900 dark:text-zinc-100" title="{{ $job->full_name }}">{{ $job->display_name }}</div>
                                            <div class="text-xs text-zinc-500 font-mono truncate max-w-xs">{{ $job->full_name }}</div>
                                        </flux:table.cell>
                                        <flux:table.cell class="hidden lg:table-cell"><flux:badge size="sm" color="zinc">{{ $job->queue }}</flux:badge></flux:table.cell>
                                        <flux:table.cell class="text-xs">{{ $job->attempts }}</flux:table.cell>
                                        <flux:table.cell class="text-xs text-zinc-500 whitespace-nowrap">{{ $job->queued_at_formatted }}</flux:table.cell>
                                        <flux:table.cell class="text-right">
                                            <flux:button size="xs" variant="ghost" color="red" icon="trash" wire:click="deletePendingJob({{ $job->id }})">
                                                {{ __('Delete') }}
                                            </flux:button>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @empty
                                    <flux:table.row>
                                        <flux:table.cell colspan="6" class="py-10 text-center text-zinc-500">
                                            {{ __('No pending jobs in the queue.') }}
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforelse
                            </flux:table.rows>
                        </flux:table>
                    </div>
                </flux:card>

            {{-- Failed Tab --}}
            @elseif($tab === 'failed')
                {{-- Mobile Cards (< md) --}}
                <div class="space-y-3 md:hidden">
                    @forelse($failedJobs as $job)
                        <flux:card :key="'failed-card-'.$job->id" class="p-4 space-y-3 border-l-4 border-l-red-500">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-semibold text-sm text-zinc-900 dark:text-zinc-100 break-words">{{ $job->display_name }}</div>
                                    <div class="text-xs text-zinc-500">{{ \Carbon\Carbon::parse($job->failed_at)->format('M j, Y H:i') }} · {{ $job->queue }}</div>
                                </div>
                            </div>
                            <p class="text-xs text-red-700 dark:text-red-400 bg-red-50 dark:bg-red-950/30 border border-red-200/70 dark:border-red-900/60 rounded-lg p-2.5 break-words leading-relaxed">
                                {{ $job->failure_summary }}
                            </p>
                            <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                                <flux:button size="xs" variant="outline" icon="eye" wire:click="inspectFailedJob({{ $job->id }})">
                                    {{ __('Reason') }}
                                </flux:button>
                                <flux:button size="xs" variant="ghost" icon="arrow-path" wire:click="retryFailedJob('{{ $job->uuid }}')">
                                    {{ __('Retry') }}
                                </flux:button>
                                <flux:button size="xs" variant="ghost" color="red" icon="trash" wire:click="deleteFailedJob('{{ $job->uuid }}')">
                                    {{ __('Delete') }}
                                </flux:button>
                            </div>
                        </flux:card>
                    @empty
                        <flux:card class="p-8 text-center text-sm text-zinc-500">
                            {{ __('No failed emails or jobs found.') }}
                        </flux:card>
                    @endforelse

                    @if($failedJobs instanceof \Illuminate\Contracts\Pagination\Paginator && $failedJobs->hasPages())
                        <div class="pt-2">{{ $failedJobs->links() }}</div>
                    @endif
                </div>

                {{-- Tablet & Desktop Table (>= md) --}}
                <flux:card class="hidden md:block">
                    <div class="relative overflow-x-auto">
                        <flux:table :paginate="$failedJobs">
                            <flux:table.columns>
                                <flux:table.column>{{ __('Job / Email') }}</flux:table.column>
                                <flux:table.column>{{ __('Failure Reason') }}</flux:table.column>
                                <flux:table.column class="hidden lg:table-cell">{{ __('Failed At') }}</flux:table.column>
                                <flux:table.column class="text-right">{{ __('Actions') }}</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @forelse($failedJobs as $job)
                                    <flux:table.row :key="'failed-'.$job->id">
                                        <flux:table.cell>
                                            <div class="font-medium text-zinc-900 dark:text-zinc-100" title="{{ $job->full_name }}">{{ $job->display_name }}</div>
                                            <div class="text-xs text-zinc-500 font-mono">
                                                {{ $job->queue }}
                                                <span class="lg:hidden">· {{ \Carbon\Carbon::parse($job->failed_at)->format('M j, H:i') }}</span>
                                            </div>
                                        </flux:table.cell>
                                        <flux:table.cell class="max-w-md">
                                            <p class="text-xs text-red-700 dark:text-red-400 break-words leading-relaxed">
                                                {{ $job->failure_summary }}
                                            </p>
                                        </flux:table.cell>
                                        <flux:table.cell class="hidden lg:table-cell text-xs text-zinc-500 whitespace-nowrap">
                                            {{ \Carbon\Carbon::parse($job->failed_at)->format('M j, Y H:i') }}
                                        </flux:table.cell>
                                        <flux:table.cell class="text-right">
                                            <div class="inline-flex items-center gap-1.5">
                                                <flux:button size="xs" variant="outline" icon="eye" wire:click="inspectFailedJob({{ $job->id }})">
                                                    {{ __('Reason') }}
                                                </flux:button>
                                                <flux:button size="xs" variant="ghost" icon="arrow-path" wire:click="retryFailedJob('{{ $job->uuid }}')">
                                                    {{ __('Retry') }}
                                                </flux:button>
                                                <flux:button size="xs" variant="ghost" color="red" icon="trash" wire:click="deleteFailedJob('{{ $job->uuid }}')">
                                                    {{ __('Delete') }}
                                                </flux:button>
                                            </div>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @empty
                                    <flux:table.row>
                                        <flux:table.cell colspan="4" class="py-10 text-center text-zinc-500">
                                            {{ __('No failed emails or jobs found.') }}
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforelse
                            </flux:table.rows>
                        </flux:table>
                    </div>
                </flux:card>

            {{-- Sent Tab --}}
            @else
                {{-- Mobile Cards (< md) --}}
                <div class="space-y-3 md:hidden">
                    @forelse($sentLogs as $log)
                        <flux:card :key="'sent-card-'.$log->id" class="p-4 space-y-3">
                            <div class="space-y-1 min-w-0">
                                <div class="font-semibold text-sm text-zinc-900 dark:text-zinc-100 break-words">{{ $log->subject }}</div>
                                <div class="text-xs text-zinc-600 dark:text-zinc-300 break-all">
                                    {{ __('To:') }} {{ $log->recipient_name ? "{$log->recipient_name} <{$log->recipient_email}>" : $log->recipient_email }}
                                </div>
                                <div class="text-xs text-zinc-500 break-words">
                                    {{ __('From:') }} {{ $log->from_name ?: $log->from_address }}
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($log->mailable)
                                        <flux:badge size="sm" color="green">{{ $log->mailable }}</flux:badge>
                                    @endif
                                    <span>{{ $log->sent_at?->format('M j, Y H:i') }}</span>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                                <flux:button size="xs" variant="outline" icon="eye" wire:click="viewSentEmail({{ $log->id }})">
                                    {{ __('View Email') }}
                                </flux:button>
                                <flux:button size="xs" variant="ghost" color="red" icon="trash" wire:click="deleteSentLog({{ $log->id }})">
                                    {{ __('Delete') }}
                                </flux:button>
                            </div>
                        </flux:card>
                    @empty
                        <flux:card class="p-8 text-center text-sm text-zinc-500">
                            {{ __('No sent emails recorded yet.') }}
                        </flux:card>
                    @endforelse

                    @if($sentLogs instanceof \Illuminate\Contracts\Pagination\Paginator && $sentLogs->hasPages())
                        <div class="pt-2">{{ $sentLogs->links() }}</div>
                    @endif
                </div>

                {{-- Tablet & Desktop Table (>= md) --}}
                <flux:card class="hidden md:block">
                    <div class="relative overflow-x-auto">
                        <flux:table :paginate="$sentLogs">
                            <flux:table.columns>
                                <flux:table.column>{{ __('Recipient') }}</flux:table.column>
                                <flux:table.column>{{ __('Subject') }}</flux:table.column>
                                <flux:table.column class="hidden lg:table-cell">{{ __('Sender') }}</flux:table.column>
                                <flux:table.column>{{ __('Sent At') }}</flux:table.column>
                                <flux:table.column class="text-right">{{ __('Actions') }}</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @forelse($sentLogs as $log)
                                    <flux:table.row :key="'sent-'.$log->id">
                                        <flux:table.cell>
                                            <div class="font-medium text-zinc-900 dark:text-zinc-100 break-all">{{ $log->recipient_email }}</div>
                                            @if($log->recipient_name)
                                                <div class="text-xs text-zinc-500">{{ $log->recipient_name }}</div>
                                            @endif
                                        </flux:table.cell>
                                        <flux:table.cell>
                                            <div class="text-sm text-zinc-900 dark:text-zinc-100 break-words max-w-md">{{ $log->subject }}</div>
                                            @if($log->mailable)
                                                <flux:badge size="sm" color="green" class="mt-1">{{ $log->mailable }}</flux:badge>
                                            @endif
                                        </flux:table.cell>
                                        <flux:table.cell class="hidden lg:table-cell text-xs text-zinc-600 dark:text-zinc-400">
                                            <div>{{ $log->from_name ?: '—' }}</div>
                                            <div class="font-mono text-[11px] text-zinc-500">{{ $log->from_address }}</div>
                                        </flux:table.cell>
                                        <flux:table.cell class="text-xs text-zinc-500 whitespace-nowrap">
                                            {{ $log->sent_at?->format('M j, Y H:i') }}
                                        </flux:table.cell>
                                        <flux:table.cell class="text-right">
                                            <div class="inline-flex items-center gap-1.5">
                                                <flux:button size="xs" variant="outline" icon="eye" wire:click="viewSentEmail({{ $log->id }})">
                                                    {{ __('View') }}
                                                </flux:button>
                                                <flux:button size="xs" variant="ghost" color="red" icon="trash" wire:click="deleteSentLog({{ $log->id }})">
                                                    {{ __('Delete') }}
                                                </flux:button>
                                            </div>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @empty
                                    <flux:table.row>
                                        <flux:table.cell colspan="5" class="py-10 text-center text-zinc-500">
                                            {{ __('No sent emails recorded yet.') }}
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforelse
                            </flux:table.rows>
                        </flux:table>
                    </div>
                </flux:card>
            @endif
        </div>

        {{-- View Sent Email Modal (Responsive Preview on Any Screen) --}}
        <flux:modal name="view-sent-email" class="w-[calc(100vw-2rem)] max-w-3xl">
            <div class="space-y-4 min-w-0">
                <div class="min-w-0">
                    <flux:heading size="lg" class="break-words">{{ $viewingEmailSubject ?: __('Email Preview') }}</flux:heading>
                    <flux:subheading class="flex flex-wrap items-center gap-2 mt-1">
                        @if($viewingEmailMailable)
                            <flux:badge size="sm" color="green">{{ $viewingEmailMailable }}</flux:badge>
                        @endif
                        <span>{{ $viewingEmailSentAt }}</span>
                    </flux:subheading>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl bg-zinc-50 dark:bg-zinc-900 p-3 border border-zinc-200 dark:border-zinc-700 text-xs">
                    <div class="min-w-0">
                        <span class="text-zinc-500 block">{{ __('Recipient') }}</span>
                        <span class="font-semibold text-zinc-900 dark:text-zinc-100 break-all">{{ $viewingEmailRecipient }}</span>
                    </div>
                    <div class="min-w-0">
                        <span class="text-zinc-500 block">{{ __('Sender') }}</span>
                        <span class="font-semibold text-zinc-900 dark:text-zinc-100 break-all">{{ $viewingEmailSender }}</span>
                    </div>
                </div>

                @if($viewingEmailHtml)
                    <div class="rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-700 bg-white">
                        <iframe
                            srcdoc="{{ $viewingEmailHtml }}"
                            sandbox="allow-popups allow-popups-to-escape-sandbox"
                            title="{{ __('Email Content Preview') }}"
                            class="w-full h-[55vh] sm:h-[65vh] border-0 bg-white"
                        ></iframe>
                    </div>
                @elseif($viewingEmailText)
                    <pre class="max-h-[55vh] sm:max-h-[65vh] overflow-auto rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 p-4 text-xs sm:text-sm font-mono whitespace-pre-wrap break-words text-zinc-800 dark:text-zinc-200">{{ $viewingEmailText }}</pre>
                @else
                    <div class="rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center text-sm text-zinc-500">
                        {{ __('Email body content was not stored for this older log entry.') }}
                    </div>
                @endif

                <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="primary" class="w-full sm:w-auto justify-center">{{ __('Close') }}</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        </flux:modal>

        {{-- Inspect Failed Job Modal --}}
        <flux:modal name="inspect-failed-job" class="w-[calc(100vw-2rem)] max-w-2xl">
            <div class="space-y-4 min-w-0">
                <div class="min-w-0">
                    <flux:heading size="lg">{{ __('Failed Email / Job Details') }}</flux:heading>
                    <flux:subheading class="break-all">{{ $inspectingFailedName }}</flux:subheading>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl bg-zinc-50 dark:bg-zinc-900 p-3 border border-zinc-200 dark:border-zinc-700 text-xs">
                    <div class="min-w-0">
                        <span class="text-zinc-500 block">{{ __('Job UUID') }}</span>
                        <span class="font-mono font-semibold text-zinc-900 dark:text-zinc-100 break-all">{{ $inspectingFailedUuid }}</span>
                    </div>
                    <div class="min-w-0">
                        <span class="text-zinc-500 block">{{ __('Failed At') }}</span>
                        <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $inspectingFailedAt }}</span>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <div class="text-xs font-semibold uppercase tracking-wider text-red-600 dark:text-red-400">{{ __('Error & Stack Trace') }}</div>
                    <pre class="max-h-[50vh] overflow-auto rounded-xl bg-zinc-950 text-red-200 p-3 sm:p-4 text-xs font-mono whitespace-pre-wrap break-words">{{ $inspectingFailedException }}</pre>
                </div>

                <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Close') }}</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        </flux:modal>

        {{-- Flush Pending Queue Modal --}}
        <flux:modal name="flush-pending-modal" class="w-[calc(100vw-2rem)] max-w-md">
            <form wire:submit="flushPendingQueue" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Flush Pending Queue?') }}</flux:heading>
                    <flux:subheading>{{ __('This will permanently remove all :count pending job(s) from the queue without sending them.', ['count' => $pendingCount]) }}</flux:subheading>
                </div>

                <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="danger" class="w-full sm:w-auto justify-center">{{ __('Flush Pending Queue') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        {{-- Clean Failed Jobs Modal --}}
        <flux:modal name="flush-failed-modal" class="w-[calc(100vw-2rem)] max-w-md">
            <form wire:submit="flushFailedJobs" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Clean All Failed Jobs?') }}</flux:heading>
                    <flux:subheading>{{ __('This will permanently delete all :count failed job record(s) from the failed queue.', ['count' => $failedCount]) }}</flux:subheading>
                </div>

                <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="danger" class="w-full sm:w-auto justify-center">{{ __('Clean Failed Queue') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        {{-- Clear Sent History Modal --}}
        <flux:modal name="clear-sent-modal" class="w-[calc(100vw-2rem)] max-w-md">
            <form wire:submit="clearSentLogs" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Clear Sent Email History?') }}</flux:heading>
                    <flux:subheading>{{ __('This clears the :count recorded sent email log(s). Already delivered emails in recipients\' inboxes are unaffected.', ['count' => $sentCount]) }}</flux:subheading>
                </div>

                <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="danger" class="w-full sm:w-auto justify-center">{{ __('Clear Sent History') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    </x-pages::settings.layout>
</section>
