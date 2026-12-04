<?php

use App\Models\Staff;
use App\Models\StaffAttendance;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('My Lecture Attendance')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $month = '';

    #[Url]
    public string $year = '';

    #[Url]
    public string $week = '';

    public function mount(): void
    {
        Gate::authorize('staff_attendance.view_own');

        if (! $this->month) {
            $this->month = (string) date('n');
        }
        if (! $this->year) {
            $this->year = (string) date('Y');
        }
    }

    public function getStaffProperty(): ?Staff
    {
        return Staff::where('email', auth()->user()->email)->first();
    }

    public function getStatsProperty(): array
    {
        $staff = $this->staff;
        if (! $staff) {
            return ['contacts' => 0, 'hours' => 0, 'amount' => 0, 'rate' => 0];
        }

        $weekInt = $this->week !== '' ? (int) $this->week : null;
        $payable = StaffAttendance::query()
            ->where('staff_id', $staff->id)
            ->inPeriod((int) $this->month, (int) $this->year, $weekInt)
            ->payable();

        $contacts = (clone $payable)->count();
        $hours = (float) (clone $payable)->sum('duration_hours');
        $rate = (float) ($staff->attendance_allowance ?? 0);

        return [
            'contacts' => $contacts,
            'hours' => round($hours, 2),
            'amount' => round($contacts * $rate, 2),
            'rate' => $rate,
        ];
    }

    public function getCourseBreakdownProperty()
    {
        $staff = $this->staff;
        if (! $staff) {
            return collect();
        }

        $weekInt = $this->week !== '' ? (int) $this->week : null;

        return StaffAttendance::query()
            ->with('courseAllocation.course')
            ->where('staff_id', $staff->id)
            ->inPeriod((int) $this->month, (int) $this->year, $weekInt)
            ->payable()
            ->get()
            ->groupBy('course_allocation_id')
            ->map(function ($group): array {
                $first = $group->first();

                return [
                    'course_code' => $first->courseAllocation?->course?->course_code ?? '—',
                    'course_title' => $first->courseAllocation?->course?->title ?? '—',
                    'contacts' => $group->count(),
                    'hours' => round((float) $group->sum('duration_hours'), 2),
                ];
            })
            ->values();
    }

    public function getHistoryProperty()
    {
        $staff = $this->staff;
        if (! $staff) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
        }

        $weekInt = $this->week !== '' ? (int) $this->week : null;

        return StaffAttendance::query()
            ->with(['courseAllocation.course', 'attendancePoint'])
            ->where('staff_id', $staff->id)
            ->inPeriod((int) $this->month, (int) $this->year, $weekInt)
            ->latest('checked_in_at')
            ->paginate(10);
    }

    public function render(): View
    {
        return view('pages::cms.attendance.staff-history', [
            'stats' => $this->stats,
            'courseBreakdown' => $this->course_breakdown,
            'history' => $this->history,
            'months' => [
                1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
                5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
                9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
            ],
            'weeks' => [
                1 => 'Week 1 (1–7)',
                2 => 'Week 2 (8–14)',
                3 => 'Week 3 (15–21)',
                4 => 'Week 4 (22–28)',
                5 => 'Week 5 (29–31)',
            ],
            'years' => range(date('Y'), date('Y') - 2),
        ]);
    }
}; ?>

<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('My Lecture Attendance') }}</flux:heading>
            <flux:subheading>{{ __('Track your QR check-ins, monthly & weekly contacts, and course totals') }}</flux:subheading>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 w-full sm:w-auto">
            <flux:select wire:model.live="month">
                @foreach ($months as $num => $name)
                    <flux:select.option :value="$num">{{ __($name) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="week">
                <flux:select.option value="">{{ __('All Weeks') }}</flux:select.option>
                @foreach ($weeks as $wk => $wkLabel)
                    <flux:select.option :value="$wk">{{ __($wkLabel) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="year">
                @foreach ($years as $y)
                    <flux:select.option :value="$y">{{ $y }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <flux:card class="border-t-4 border-t-accent">
            <div class="text-xs font-bold uppercase tracking-wider text-zinc-500">{{ __('Contacts Logged') }}</div>
            <div class="text-3xl font-black text-zinc-900 dark:text-white mt-1">{{ $stats['contacts'] }}</div>
        </flux:card>
        <flux:card class="border-t-4 border-t-blue-500">
            <div class="text-xs font-bold uppercase tracking-wider text-zinc-500">{{ __('Hours Recorded') }}</div>
            <div class="text-3xl font-black text-zinc-900 dark:text-white mt-1">{{ $stats['hours'] }}h</div>
        </flux:card>
        <flux:card class="border-t-4 border-t-emerald-500">
            <div class="text-xs font-bold uppercase tracking-wider text-zinc-500">{{ __('Est. Allowance') }}</div>
            <div class="text-3xl font-black text-emerald-600 dark:text-emerald-400 mt-1">₦{{ number_format($stats['amount'], 2) }}</div>
        </flux:card>
    </div>

    @if($courseBreakdown->isNotEmpty())
        <flux:card class="space-y-3">
            <flux:heading size="md">{{ __('Contacts by Course') }}</flux:heading>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($courseBreakdown as $cb)
                    <div class="p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/40 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-mono text-xs font-bold text-accent-content">{{ $cb['course_code'] }}</div>
                            <div class="text-xs text-zinc-600 dark:text-zinc-300 truncate">{{ $cb['course_title'] }}</div>
                        </div>
                        <div class="text-right shrink-0">
                            <flux:badge color="green" size="sm">{{ $cb['contacts'] }}</flux:badge>
                            <div class="text-[10px] text-zinc-500 mt-0.5">{{ $cb['hours'] }}h</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </flux:card>
    @endif

    <div class="grid grid-cols-1 gap-3 md:hidden">
        @forelse($history as $item)
            <flux:card class="space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="font-bold text-zinc-900 dark:text-white">{{ $item->checked_in_at?->format('M j, Y · g:i A') }}</div>
                        <div class="text-xs text-zinc-500">Week {{ $item->weekOfMonth() }}</div>
                    </div>
                    <flux:badge size="sm" :color="match($item->status) { 'approved' => 'green', 'rejected' => 'red', default => 'blue' }">
                        {{ ucfirst($item->status) }}
                    </flux:badge>
                </div>
                <div class="text-sm">
                    <span class="font-mono font-bold text-accent-content">{{ $item->courseAllocation?->course?->course_code }}</span>
                    <span class="text-zinc-600 dark:text-zinc-300"> — {{ $item->courseAllocation?->course?->title }}</span>
                </div>
                <div class="text-xs text-zinc-500 pt-1">
                    {{ $item->attendancePoint?->name ?? __('Manual Entry') }} · {{ (int) $item->duration_hours }}h
                </div>
            </flux:card>
        @empty
            <flux:card class="text-center py-10 text-zinc-500">{{ __('No lecture check-ins recorded for this period.') }}</flux:card>
        @endforelse
        <div>{{ $history->links() }}</div>
    </div>

    <flux:card class="hidden md:block">
        <div class="relative overflow-x-auto">
            <flux:table :paginate="$history">
                <flux:table.columns>
                    <flux:table.column>{{ __('Date & Time') }}</flux:table.column>
                    <flux:table.column>{{ __('Course') }}</flux:table.column>
                    <flux:table.column>{{ __('Location') }}</flux:table.column>
                    <flux:table.column align="center">{{ __('Duration') }}</flux:table.column>
                    <flux:table.column align="right">{{ __('Status') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse($history as $item)
                        <flux:table.row>
                            <flux:table.cell>
                                <div class="font-medium text-zinc-900 dark:text-white">{{ $item->checked_in_at?->format('M j, Y') }}</div>
                                <div class="text-xs text-zinc-500">{{ $item->checked_in_at?->format('g:i A') }} · Week {{ $item->weekOfMonth() }}</div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="font-mono text-xs font-bold text-accent-content">{{ $item->courseAllocation?->course?->course_code }}</div>
                                <div class="text-xs text-zinc-500">{{ $item->courseAllocation?->course?->title }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="text-xs text-zinc-600 dark:text-zinc-400">
                                {{ $item->attendancePoint?->name ?? __('Manual Entry') }}
                            </flux:table.cell>
                            <flux:table.cell align="center">{{ (int) $item->duration_hours }}h</flux:table.cell>
                            <flux:table.cell align="right">
                                <flux:badge size="sm" :color="match($item->status) { 'approved' => 'green', 'rejected' => 'red', default => 'blue' }">
                                    {{ ucfirst($item->status) }}
                                </flux:badge>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="py-12 text-center text-zinc-500">{{ __('No lecture check-ins recorded for this period.') }}</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </flux:card>
</div>
