<?php

use App\Models\AcademicSession;
use App\Models\CourseAllocation;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffAttendancePoint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Manage Staff Attendance')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = 'summary';

    #[Url]
    public string $month = '';

    #[Url]
    public string $year = '';

    #[Url]
    public string $week = '';

    #[Url]
    public ?int $institution_id = null;

    #[Url]
    public ?int $staff_id = null;

    #[Url]
    public string $status = '';

    #[Url]
    public string $search = '';

    // Detail & Confirmation modals
    public ?int $selectedLogId = null;

    public ?int $detailStaffId = null;

    public ?int $detailAllocationId = null;

    public ?int $confirmingRotatePointId = null;

    public string $confirmingRotatePointName = '';

    public ?int $confirmingRejectLogId = null;

    // QR Point form
    public ?int $editingPointId = null;

    public string $point_name = '';

    public ?int $point_institution_id = null;

    public ?int $point_department_id = null;

    public string $point_latitude = '';

    public string $point_longitude = '';

    public int $point_radius_meters = 100;

    public bool $point_is_active = true;

    // Manual Check-In form
    public ?int $manual_staff_id = null;

    public ?int $manual_course_allocation_id = null;

    public string $manual_date = '';

    public int $manual_duration_hours = 1;

    public string $manual_notes = '';

    public function mount(): void
    {
        Gate::authorize('staff_attendance.manage');

        if (! $this->month) {
            $this->month = (string) date('n');
        }
        if (! $this->year) {
            $this->year = (string) date('Y');
        }
        if (! auth()->user()->hasRole('Super Admin')) {
            $this->institution_id = auth()->user()->institution_id;
            $this->point_institution_id = auth()->user()->institution_id;
        }
        $this->manual_date = date('Y-m-d');
    }

    public function updatedMonth(): void
    {
        $this->resetPage();
    }

    public function updatedYear(): void
    {
        $this->resetPage();
    }

    public function updatedWeek(): void
    {
        $this->resetPage();
    }

    public function updatedInstitutionId(): void
    {
        $this->staff_id = null;
        $this->resetPage();
    }

    public function updatedStaffId(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedManualStaffId(): void
    {
        $this->manual_course_allocation_id = null;
    }

    public function setTab(string $nextTab): void
    {
        $this->tab = in_array($nextTab, ['summary', 'logs', 'qr_points'], true) ? $nextTab : 'summary';
        $this->resetPage();
    }

    protected function scopedDepartmentIds(): array
    {
        $user = auth()->user();

        return array_values(array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        )));
    }

    protected function baseAttendanceQuery()
    {
        $weekInt = $this->week !== '' ? (int) $this->week : null;

        $query = StaffAttendance::query()
            ->inPeriod((int) $this->month, (int) $this->year, $weekInt);

        $deptIds = $this->scopedDepartmentIds();
        if (! empty($deptIds)) {
            $query->whereHas('courseAllocation.course', fn ($q) => $q->whereIn('department_id', $deptIds));
        } elseif ($this->institution_id) {
            $query->where('staff_attendances.institution_id', $this->institution_id);
        }

        if ($this->staff_id) {
            $query->where('staff_attendances.staff_id', $this->staff_id);
        }

        if ($this->status) {
            $query->where('staff_attendances.status', $this->status);
        }

        if ($this->search) {
            $search = '%'.$this->search.'%';
            $query->where(function ($q) use ($search): void {
                $q->whereHas('staff', function ($sq) use ($search): void {
                    $sq->where('first_name', 'like', $search)
                        ->orWhere('last_name', 'like', $search)
                        ->orWhere('staff_number', 'like', $search);
                })->orWhereHas('courseAllocation.course', function ($cq) use ($search): void {
                    $cq->where('course_code', 'like', $search)
                        ->orWhere('title', 'like', $search);
                });
            });
        }

        return $query;
    }

    public function getStatsProperty(): array
    {
        $payableQuery = (clone $this->baseAttendanceQuery())->payable();

        $totalContacts = (clone $payableQuery)->count();
        $activeLecturers = (clone $payableQuery)->distinct('staff_id')->count('staff_id');
        $totalHours = (float) (clone $payableQuery)->sum('duration_hours');

        $estimatedAmount = (float) (clone $payableQuery)
            ->join('staff', 'staff_attendances.staff_id', '=', 'staff.id')
            ->sum('staff.attendance_allowance');

        return [
            'contacts' => $totalContacts,
            'lecturers' => $activeLecturers,
            'hours' => round($totalHours, 2),
            'amount' => round($estimatedAmount, 2),
        ];
    }

    public function getSummaryRowsProperty()
    {
        $rows = (clone $this->baseAttendanceQuery())
            ->with(['staff', 'courseAllocation.course'])
            ->get()
            ->groupBy(fn (StaffAttendance $row): string => "{$row->staff_id}:{$row->course_allocation_id}")
            ->map(function ($group): array {
                /** @var StaffAttendance $first */
                $first = $group->first();
                $payable = $group->whereIn('status', [StaffAttendance::STATUS_SUBMITTED, StaffAttendance::STATUS_APPROVED]);
                $contacts = $payable->count();
                $hours = (float) $payable->sum('duration_hours');
                $rate = (float) ($first->staff?->attendance_allowance ?? 0);

                return [
                    'staff_id' => $first->staff_id,
                    'staff_name' => trim(($first->staff?->first_name ?? '').' '.($first->staff?->last_name ?? '')),
                    'staff_number' => $first->staff?->staff_number,
                    'course_allocation_id' => $first->course_allocation_id,
                    'course_code' => $first->courseAllocation?->course?->course_code ?? '—',
                    'course_title' => $first->courseAllocation?->course?->title ?? '—',
                    'contacts_count' => $contacts,
                    'rejected_count' => $group->where('status', StaffAttendance::STATUS_REJECTED)->count(),
                    'hours_total' => round($hours, 2),
                    'estimated_pay' => round($contacts * $rate, 2),
                ];
            })
            ->sortBy('staff_name')
            ->values();

        return $rows;
    }

    public function getLogsProperty()
    {
        return $this->baseAttendanceQuery()
            ->with(['staff', 'courseAllocation.course', 'attendancePoint', 'verifier'])
            ->latest('checked_in_at')
            ->paginate(12);
    }

    public function getDetailLogsProperty()
    {
        if (! $this->detailStaffId || ! $this->detailAllocationId) {
            return collect();
        }

        return $this->baseAttendanceQuery()
            ->where('staff_id', $this->detailStaffId)
            ->where('course_allocation_id', $this->detailAllocationId)
            ->with(['staff', 'courseAllocation.course', 'attendancePoint'])
            ->latest('checked_in_at')
            ->get();
    }

    public function getSelectedLogProperty(): ?StaffAttendance
    {
        if (! $this->selectedLogId) {
            return null;
        }

        return StaffAttendance::with(['staff', 'courseAllocation.course', 'attendancePoint', 'verifier'])
            ->find($this->selectedLogId);
    }

    public function getQrPointsProperty()
    {
        $query = StaffAttendancePoint::query()
            ->with(['institution', 'department'])
            ->latest();

        if ($this->institution_id) {
            $query->where('institution_id', $this->institution_id);
        }

        $deptIds = $this->scopedDepartmentIds();
        if (! empty($deptIds)) {
            $query->where(fn ($q) => $q->whereNull('department_id')->orWhereIn('department_id', $deptIds));
        }

        return $query->get();
    }

    public function openCourseDetails(int $staffId, int $allocationId): void
    {
        $this->detailStaffId = $staffId;
        $this->detailAllocationId = $allocationId;
        $this->js('$flux.modal("course-details-modal").show()');
    }

    public function inspectLog(int $logId): void
    {
        $this->selectedLogId = $logId;
        $this->js('$flux.modal("inspect-log-modal").show()');
    }

    public function updateLogStatus(int $logId, string $nextStatus): void
    {
        Gate::authorize('staff_attendance.manage');

        if (! in_array($nextStatus, [StaffAttendance::STATUS_APPROVED, StaffAttendance::STATUS_REJECTED, StaffAttendance::STATUS_SUBMITTED], true)) {
            return;
        }

        $log = StaffAttendance::findOrFail($logId);
        if ($this->institution_id && (int) $log->institution_id !== (int) $this->institution_id && ! auth()->user()->hasRole('Super Admin')) {
            abort(403);
        }

        $log->update([
            'status' => $nextStatus,
            'verified_by' => auth()->id(),
            'verified_at' => now(),
        ]);

        $this->dispatch('notify', [
            'message' => __('Attendance status updated to :status.', ['status' => ucfirst($nextStatus)]),
            'variant' => 'success',
        ]);
    }

    public function openCreatePointModal(): void
    {
        $this->reset(['editingPointId', 'point_name', 'point_department_id', 'point_latitude', 'point_longitude']);
        $this->point_institution_id = $this->institution_id ?? auth()->user()->institution_id;
        $this->point_radius_meters = 100;
        $this->point_is_active = true;
        $this->resetValidation();
        $this->js('$flux.modal("qr-point-modal").show()');
    }

    public function editPoint(int $pointId): void
    {
        $point = StaffAttendancePoint::findOrFail($pointId);
        $this->editingPointId = $point->id;
        $this->point_institution_id = $point->institution_id;
        $this->point_department_id = $point->department_id;
        $this->point_name = $point->name;
        $this->point_latitude = (string) $point->latitude;
        $this->point_longitude = (string) $point->longitude;
        $this->point_radius_meters = $point->radius_meters;
        $this->point_is_active = $point->is_active;
        $this->resetValidation();
        $this->js('$flux.modal("qr-point-modal").show()');
    }

    public function savePoint(): void
    {
        Gate::authorize('staff_attendance.manage');

        $instId = auth()->user()->hasRole('Super Admin')
            ? $this->point_institution_id
            : auth()->user()->institution_id;

        $this->point_institution_id = $instId;

        $validated = $this->validate([
            'point_institution_id' => ['required', 'exists:institutions,id'],
            'point_department_id' => ['nullable', 'exists:departments,id'],
            'point_name' => ['required', 'string', 'max:150'],
            'point_latitude' => ['required', 'numeric', 'between:-90,90'],
            'point_longitude' => ['required', 'numeric', 'between:-180,180'],
            'point_radius_meters' => ['required', 'integer', 'min:10', 'max:5000'],
            'point_is_active' => ['boolean'],
        ]);

        if ($this->editingPointId) {
            $point = StaffAttendancePoint::findOrFail($this->editingPointId);
            $point->update([
                'institution_id' => $validated['point_institution_id'],
                'department_id' => $validated['point_department_id'] ?: null,
                'name' => $validated['point_name'],
                'latitude' => $validated['point_latitude'],
                'longitude' => $validated['point_longitude'],
                'radius_meters' => $validated['point_radius_meters'],
                'is_active' => $validated['point_is_active'],
            ]);
            $msg = __('QR Check-In location updated.');
        } else {
            StaffAttendancePoint::create([
                'institution_id' => $validated['point_institution_id'],
                'department_id' => $validated['point_department_id'] ?: null,
                'name' => $validated['point_name'],
                'token' => Str::random(40),
                'latitude' => $validated['point_latitude'],
                'longitude' => $validated['point_longitude'],
                'radius_meters' => $validated['point_radius_meters'],
                'is_active' => $validated['point_is_active'],
                'created_by' => auth()->id(),
            ]);
            $msg = __('QR Check-In location created.');
        }

        $this->js('$flux.modal("qr-point-modal").close()');
        $this->dispatch('notify', ['message' => $msg, 'variant' => 'success']);
    }

    public function togglePoint(int $pointId): void
    {
        Gate::authorize('staff_attendance.manage');
        $point = StaffAttendancePoint::findOrFail($pointId);
        $point->update(['is_active' => ! $point->is_active]);
    }

    public function confirmRotatePoint(int $pointId): void
    {
        Gate::authorize('staff_attendance.manage');
        $point = StaffAttendancePoint::findOrFail($pointId);
        $this->confirmingRotatePointId = $point->id;
        $this->confirmingRotatePointName = $point->name;
        $this->js('$flux.modal("rotate-token-modal").show()');
    }

    public function regeneratePointToken(): void
    {
        Gate::authorize('staff_attendance.manage');

        if (! $this->confirmingRotatePointId) {
            return;
        }

        $point = StaffAttendancePoint::findOrFail($this->confirmingRotatePointId);
        $point->update(['token' => Str::random(40)]);
        $this->reset(['confirmingRotatePointId', 'confirmingRotatePointName']);
        $this->js('$flux.modal("rotate-token-modal").close()');
        $this->dispatch('notify', [
            'message' => __('QR token regenerated. Please reprint the updated poster for this location.'),
            'variant' => 'success',
        ]);
    }

    public function confirmRejectLog(int $logId): void
    {
        Gate::authorize('staff_attendance.manage');
        $this->confirmingRejectLogId = $logId;
        $this->js('$flux.modal("reject-log-modal").show()');
    }

    public function rejectConfirmedLog(): void
    {
        if (! $this->confirmingRejectLogId) {
            return;
        }

        $this->updateLogStatus($this->confirmingRejectLogId, StaffAttendance::STATUS_REJECTED);
        $this->confirmingRejectLogId = null;
        $this->js('$flux.modal("reject-log-modal").close(); $flux.modal("inspect-log-modal").close();');
    }

    public function openManualModal(): void
    {
        $this->reset(['manual_staff_id', 'manual_course_allocation_id', 'manual_notes']);
        $this->manual_date = date('Y-m-d');
        $this->manual_duration_hours = 1;
        $this->resetValidation();
        $this->js('$flux.modal("manual-checkin-modal").show()');
    }

    public function saveManualCheckIn(): void
    {
        Gate::authorize('staff_attendance.manage');

        $validated = $this->validate([
            'manual_staff_id' => ['required', 'exists:staff,id'],
            'manual_course_allocation_id' => ['required', 'exists:course_allocations,id'],
            'manual_date' => ['required', 'date', 'before_or_equal:today'],
            'manual_duration_hours' => ['required', 'integer', 'in:1,2'],
            'manual_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $staff = Staff::with('user')->findOrFail($validated['manual_staff_id']);
        $allocation = CourseAllocation::findOrFail($validated['manual_course_allocation_id']);

        $alreadyExists = StaffAttendance::query()
            ->where('staff_id', $staff->id)
            ->whereDate('date', $validated['manual_date'])
            ->where('status', '!=', StaffAttendance::STATUS_REJECTED)
            ->get()
            ->contains(fn (StaffAttendance $row): bool => in_array((int) $allocation->id, $row->coveredAllocationIds(), true));

        if ($alreadyExists) {
            $this->addError('manual_course_allocation_id', __('An attendance record already exists for this staff and course on this date.'));

            return;
        }

        StaffAttendance::create([
            'institution_id' => $staff->institution_id,
            'staff_id' => $staff->id,
            'user_id' => $staff->user?->id,
            'course_allocation_id' => $allocation->id,
            'date' => $validated['manual_date'],
            'checked_in_at' => now(),
            'duration_hours' => $validated['manual_duration_hours'],
            'status' => StaffAttendance::STATUS_APPROVED,
            'entry_method' => StaffAttendance::ENTRY_MANUAL_ADMIN,
            'verified_by' => auth()->id(),
            'verified_at' => now(),
            'notes' => $validated['manual_notes'] ?: null,
        ]);

        $this->js('$flux.modal("manual-checkin-modal").close()');
        $this->dispatch('notify', ['message' => __('Manual staff attendance recorded.'), 'variant' => 'success']);
    }

    public function purgePreviousMonthPhotos(): void
    {
        Gate::authorize('staff_attendance.manage');

        $cutoff = now()->startOfMonth()->toDateString();
        $query = StaffAttendance::query()
            ->whereNotNull('photo_base64')
            ->whereDate('date', '<', $cutoff);

        if ($this->institution_id) {
            $query->where('institution_id', $this->institution_id);
        }

        $cleared = $query->update([
            'photo_base64' => null,
            'photo_purged_at' => now(),
        ]);

        $this->js('$flux.modal("purge-photos-modal").close()');
        $this->dispatch('notify', [
            'message' => __(':count archived selfie photo(s) cleared cleanly.', ['count' => $cleared]),
            'variant' => 'success',
        ]);
    }

    public function render(): View
    {
        $instId = $this->institution_id ?? auth()->user()->institution_id;

        $staffOptions = Staff::query()
            ->where('status', 'active')
            ->when($instId, fn ($q) => $q->where('institution_id', $instId))
            ->orderBy('first_name')
            ->get();

        $manualAllocations = collect();
        if ($this->manual_staff_id) {
            $manualStaff = Staff::with('user')->find($this->manual_staff_id);
            if ($manualStaff?->user) {
                $activeIds = AcademicSession::active()->pluck('id');
                $manualAllocations = CourseAllocation::with(['course', 'academicSession'])
                    ->where('user_id', $manualStaff->user->id)
                    ->where('institution_id', $manualStaff->institution_id)
                    ->when($activeIds->isNotEmpty(), fn ($q) => $q->whereIn('academic_session_id', $activeIds))
                    ->get();
            }
        }

        return view('pages::cms.attendance.staff-manage', [
            'stats' => $this->stats,
            'summaryRows' => $this->summary_rows,
            'logs' => $this->logs,
            'detailLogs' => $this->detail_logs,
            'selectedLog' => $this->selected_log,
            'qrPoints' => $this->qr_points,
            'institutions' => Institution::orderBy('name')->get(),
            'departments' => Department::when($this->point_institution_id ?: $instId, fn ($q, $id) => $q->where('institution_id', $id))->orderBy('name')->get(),
            'staffOptions' => $staffOptions,
            'manualAllocations' => $manualAllocations,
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

<div class="mx-auto max-w-7xl space-y-6">
    <!-- Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Manage Staff Attendance') }}</flux:heading>
            <flux:subheading>{{ __('Review QR lecture check-ins, monthly & weekly contacts, on-premise QR locations, and selfie verification') }}</flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <flux:button variant="outline" icon="plus" size="sm" wire:click="openManualModal" class="w-full sm:w-auto justify-center">
                {{ __('Manual Check-In') }}
            </flux:button>
            <flux:button variant="outline" icon="qr-code" size="sm" wire:click="openCreatePointModal" class="w-full sm:w-auto justify-center">
                {{ __('Add QR Location') }}
            </flux:button>
            <flux:modal.trigger name="purge-photos-modal">
                <flux:button variant="ghost" icon="trash" size="sm" class="w-full sm:w-auto justify-center">
                    {{ __('Purge Old Selfies') }}
                </flux:button>
            </flux:modal.trigger>
        </div>
    </div>

    <!-- Responsive Filters -->
    <flux:card>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            @if(auth()->user()->hasRole('Super Admin'))
                <flux:select wire:model.live="institution_id" :label="__('Institution')">
                    <flux:select.option value="">{{ __('All Institutions') }}</flux:select.option>
                    @foreach ($institutions as $inst)
                        <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="staff_id" :label="__('Staff / Lecturer')">
                <flux:select.option value="">{{ __('All Staff') }}</flux:select.option>
                @foreach ($staffOptions as $st)
                    <flux:select.option :value="$st->id">{{ $st->first_name }} {{ $st->last_name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="month" :label="__('Month')">
                @foreach ($months as $num => $name)
                    <flux:select.option :value="$num">{{ __($name) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="week" :label="__('Week')">
                <flux:select.option value="">{{ __('All Weeks') }}</flux:select.option>
                @foreach ($weeks as $wk => $wkLabel)
                    <flux:select.option :value="$wk">{{ __($wkLabel) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="year" :label="__('Year')">
                @foreach ($years as $y)
                    <flux:select.option :value="$y">{{ $y }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="status" :label="__('Status')">
                <flux:select.option value="">{{ __('All Statuses') }}</flux:select.option>
                <flux:select.option value="submitted">{{ __('Submitted') }}</flux:select.option>
                <flux:select.option value="approved">{{ __('Approved') }}</flux:select.option>
                <flux:select.option value="rejected">{{ __('Rejected') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="mt-4">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="{{ __('Search staff name, staff ID, course code, or title...') }}" clearable />
        </div>
    </flux:card>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <flux:card class="border-t-4 border-t-accent">
            <div class="text-xs font-bold uppercase tracking-wider text-zinc-500">{{ __('Total Contacts') }}</div>
            <div class="text-3xl font-black text-zinc-900 dark:text-white mt-1">{{ $stats['contacts'] }}</div>
        </flux:card>
        <flux:card class="border-t-4 border-t-indigo-500">
            <div class="text-xs font-bold uppercase tracking-wider text-zinc-500">{{ __('Active Lecturers') }}</div>
            <div class="text-3xl font-black text-zinc-900 dark:text-white mt-1">{{ $stats['lecturers'] }}</div>
        </flux:card>
        <flux:card class="border-t-4 border-t-blue-500">
            <div class="text-xs font-bold uppercase tracking-wider text-zinc-500">{{ __('Teaching Hours') }}</div>
            <div class="text-3xl font-black text-zinc-900 dark:text-white mt-1">{{ $stats['hours'] }}h</div>
        </flux:card>
        <flux:card class="border-t-4 border-t-emerald-500">
            <div class="text-xs font-bold uppercase tracking-wider text-zinc-500">{{ __('Est. Allowance') }}</div>
            <div class="text-3xl font-black text-emerald-600 dark:text-emerald-400 mt-1">₦{{ number_format($stats['amount'], 2) }}</div>
        </flux:card>
    </div>

    <!-- Responsive Tab Switcher -->
    <div class="flex flex-wrap gap-2">
        <flux:button size="sm" :variant="$tab === 'summary' ? 'primary' : 'outline'" wire:click="setTab('summary')">
            {{ __('Course Contact Summary') }} ({{ $summaryRows->count() }})
        </flux:button>
        <flux:button size="sm" :variant="$tab === 'logs' ? 'primary' : 'outline'" wire:click="setTab('logs')">
            {{ __('Check-In Logs') }}
        </flux:button>
        <flux:button size="sm" :variant="$tab === 'qr_points' ? 'primary' : 'outline'" wire:click="setTab('qr_points')">
            {{ __('QR Locations') }} ({{ $qrPoints->count() }})
        </flux:button>
    </div>

    <!-- Tab 1: Contact Summary per Staff & Course -->
    @if($tab === 'summary')
        {{-- Mobile Cards --}}
        <div class="grid grid-cols-1 gap-3 md:hidden">
            @forelse($summaryRows as $row)
                <flux:card class="space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-bold text-zinc-900 dark:text-white truncate">{{ $row['staff_name'] }}</div>
                            <div class="text-xs font-mono text-zinc-500">{{ $row['staff_number'] }}</div>
                        </div>
                        <flux:badge color="green" size="sm">{{ $row['contacts_count'] }} {{ __('contacts') }}</flux:badge>
                    </div>
                    <div class="text-sm">
                        <span class="font-mono font-bold text-accent-content">{{ $row['course_code'] }}</span>
                        <span class="text-zinc-600 dark:text-zinc-400"> — {{ $row['course_title'] }}</span>
                    </div>
                    <div class="flex items-center justify-between text-xs pt-2 border-t border-zinc-100 dark:border-zinc-800">
                        <span class="text-zinc-500">{{ $row['hours_total'] }}h · ₦{{ number_format($row['estimated_pay'], 2) }}</span>
                        <flux:button size="xs" variant="outline" wire:click="openCourseDetails({{ $row['staff_id'] }}, {{ $row['course_allocation_id'] }})">
                            {{ __('View Details') }}
                        </flux:button>
                    </div>
                </flux:card>
            @empty
                <flux:card class="text-center py-10 text-zinc-500">{{ __('No staff lecture contacts found for the selected period.') }}</flux:card>
            @endforelse
        </div>

        {{-- Desktop Table --}}
        <flux:card class="hidden md:block">
            <div class="relative overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Staff / Lecturer') }}</flux:table.column>
                        <flux:table.column>{{ __('Course') }}</flux:table.column>
                        <flux:table.column align="center">{{ __('Contacts') }}</flux:table.column>
                        <flux:table.column align="center">{{ __('Hours') }}</flux:table.column>
                        <flux:table.column align="right">{{ __('Est. Allowance') }}</flux:table.column>
                        <flux:table.column align="right">{{ __('Details') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse($summaryRows as $row)
                            <flux:table.row>
                                <flux:table.cell>
                                    <div class="font-semibold text-zinc-900 dark:text-white">{{ $row['staff_name'] }}</div>
                                    <div class="text-xs font-mono text-zinc-500">{{ $row['staff_number'] }}</div>
                                </flux:table.cell>
                                <flux:table.cell>
                                    <div class="font-mono text-xs font-bold text-accent-content">{{ $row['course_code'] }}</div>
                                    <div class="text-xs text-zinc-600 dark:text-zinc-400 truncate max-w-xs">{{ $row['course_title'] }}</div>
                                </flux:table.cell>
                                <flux:table.cell align="center">
                                    <flux:badge color="green" size="sm">{{ $row['contacts_count'] }}</flux:badge>
                                    @if($row['rejected_count'] > 0)
                                        <span class="block text-[10px] text-red-500 mt-0.5">{{ $row['rejected_count'] }} rejected</span>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell align="center">{{ $row['hours_total'] }}h</flux:table.cell>
                                <flux:table.cell align="right" class="font-semibold">₦{{ number_format($row['estimated_pay'], 2) }}</flux:table.cell>
                                <flux:table.cell align="right">
                                    <flux:button size="xs" variant="ghost" icon="eye" wire:click="openCourseDetails({{ $row['staff_id'] }}, {{ $row['course_allocation_id'] }})">
                                        {{ __('View Details') }}
                                    </flux:button>
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="6" class="py-12 text-center text-zinc-500">
                                    {{ __('No staff lecture contacts found for the selected period.') }}
                                </flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </div>
        </flux:card>

    <!-- Tab 2: Detailed Check-In Logs -->
    @elseif($tab === 'logs')
        <div class="grid grid-cols-1 gap-3 md:hidden">
            @forelse($logs as $log)
                <flux:card class="space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-bold text-zinc-900 dark:text-white truncate">{{ $log->staff?->first_name }} {{ $log->staff?->last_name }}</div>
                            <div class="text-xs text-zinc-500">{{ $log->checked_in_at?->format('M j, Y · g:i A') }} (Wk {{ $log->weekOfMonth() }})</div>
                        </div>
                        <flux:badge size="sm" :color="match($log->status) { 'approved' => 'green', 'rejected' => 'red', default => 'blue' }">
                            {{ ucfirst($log->status) }}
                        </flux:badge>
                    </div>
                    <div class="text-sm">
                        <span class="font-mono font-bold text-accent-content">{{ $log->courseAllocation?->course?->course_code }}</span>
                        <span class="text-zinc-600 dark:text-zinc-400"> · {{ (int) $log->duration_hours }}h</span>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800 text-xs">
                        <span class="text-zinc-500">
                            {{ $log->attendancePoint?->name ?? __('Manual Entry') }}
                            @if(!is_null($log->distance_meters)) ({{ $log->distance_meters }}m) @endif
                        </span>
                        <div class="flex items-center gap-1.5">
                            <flux:button size="xs" variant="outline" wire:click="inspectLog({{ $log->id }})">{{ __('Inspect') }}</flux:button>
                            @if($log->status !== 'approved')
                                <flux:button size="xs" variant="primary" wire:click="updateLogStatus({{ $log->id }}, 'approved')">{{ __('Approve') }}</flux:button>
                            @endif
                            @if($log->status !== 'rejected')
                                <flux:button size="xs" variant="danger" wire:click="confirmRejectLog({{ $log->id }})">{{ __('Reject') }}</flux:button>
                            @endif
                        </div>
                    </div>
                </flux:card>
            @empty
                <flux:card class="text-center py-10 text-zinc-500">{{ __('No check-in logs found.') }}</flux:card>
            @endforelse
            <div>{{ $logs->links() }}</div>
        </div>

        <flux:card class="hidden md:block">
            <div class="relative overflow-x-auto">
                <flux:table :paginate="$logs">
                    <flux:table.columns>
                        <flux:table.column>{{ __('Date & Time') }}</flux:table.column>
                        <flux:table.column>{{ __('Lecturer') }}</flux:table.column>
                        <flux:table.column>{{ __('Course') }}</flux:table.column>
                        <flux:table.column>{{ __('Location & GPS') }}</flux:table.column>
                        <flux:table.column align="center">{{ __('Hours') }}</flux:table.column>
                        <flux:table.column align="center">{{ __('Status') }}</flux:table.column>
                        <flux:table.column align="right">{{ __('Actions') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse($logs as $log)
                            <flux:table.row :key="$log->id">
                                <flux:table.cell>
                                    <div class="font-medium text-zinc-900 dark:text-white">{{ $log->checked_in_at?->format('M j, Y') }}</div>
                                    <div class="text-xs text-zinc-500">{{ $log->checked_in_at?->format('g:i A') }} · Wk {{ $log->weekOfMonth() }}</div>
                                </flux:table.cell>
                                <flux:table.cell>
                                    <div class="font-semibold text-zinc-900 dark:text-white">{{ $log->staff?->first_name }} {{ $log->staff?->last_name }}</div>
                                    <div class="text-xs font-mono text-zinc-500">{{ $log->staff?->staff_number }}</div>
                                </flux:table.cell>
                                <flux:table.cell>
                                    <div class="font-mono text-xs font-bold text-accent-content">{{ $log->courseAllocation?->course?->course_code }}</div>
                                    <div class="text-xs text-zinc-500 truncate max-w-xs">{{ $log->courseAllocation?->course?->title }}</div>
                                </flux:table.cell>
                                <flux:table.cell>
                                    <div class="text-xs font-medium text-zinc-900 dark:text-white">{{ $log->attendancePoint?->name ?? __('Manual Admin Entry') }}</div>
                                    <div class="text-[11px] text-zinc-500">
                                        @if(!is_null($log->distance_meters))
                                            {{ $log->distance_meters }}m from QR ·
                                        @endif
                                        {{ $log->photo_base64 ? __('Selfie attached') : ($log->photo_purged_at ? __('Photo purged') : __('No photo')) }}
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell align="center">{{ (int) $log->duration_hours }}h</flux:table.cell>
                                <flux:table.cell align="center">
                                    <flux:badge size="sm" :color="match($log->status) { 'approved' => 'green', 'rejected' => 'red', default => 'blue' }">
                                        {{ ucfirst($log->status) }}
                                    </flux:badge>
                                </flux:table.cell>
                                <flux:table.cell align="right">
                                    <div class="flex justify-end gap-1.5">
                                        <flux:button size="xs" variant="ghost" icon="eye" wire:click="inspectLog({{ $log->id }})" />
                                        @if($log->status !== 'approved')
                                            <flux:button size="xs" variant="ghost" icon="check" wire:click="updateLogStatus({{ $log->id }}, 'approved')" />
                                        @endif
                                        @if($log->status !== 'rejected')
                                            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="confirmRejectLog({{ $log->id }})" />
                                        @endif
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="7" class="py-12 text-center text-zinc-500">{{ __('No check-in logs found.') }}</flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </div>
        </flux:card>

    <!-- Tab 3: On-Premise QR Locations -->
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @forelse($qrPoints as $point)
                <flux:card class="flex flex-col justify-between gap-4">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-zinc-900 dark:text-white truncate">{{ $point->name }}</div>
                                <div class="text-xs text-zinc-500 truncate">{{ $point->institution?->name }}</div>
                                @if($point->department)
                                    <div class="text-[11px] text-accent-content">{{ $point->department->name }}</div>
                                @endif
                            </div>
                            <flux:badge size="sm" :color="$point->is_active ? 'green' : 'zinc'">
                                {{ $point->is_active ? __('Active') : __('Inactive') }}
                            </flux:badge>
                        </div>

                        <div class="flex items-center gap-3 p-3 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200/70 dark:border-zinc-700/70">
                            <img src="{{ $point->qrImageUrl(96) }}" alt="{{ $point->name }}" class="size-16 rounded border border-zinc-200 bg-white p-0.5 shrink-0" />
                            <div class="text-xs space-y-1 min-w-0">
                                <div class="font-mono text-zinc-700 dark:text-zinc-300 truncate">{{ $point->latitude }}, {{ $point->longitude }}</div>
                                <div class="text-zinc-500">{{ __('Radius:') }} <strong>{{ $point->radius_meters }}m</strong></div>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                        <flux:button size="xs" variant="primary" icon="printer" :href="route('cms.staff-attendance.qr-poster', $point)" target="_blank">
                            {{ __('Print Poster') }}
                        </flux:button>
                        <flux:button size="xs" variant="outline" icon="pencil-square" wire:click="editPoint({{ $point->id }})">
                            {{ __('Edit') }}
                        </flux:button>
                        <flux:button size="xs" variant="ghost" wire:click="togglePoint({{ $point->id }})">
                            {{ $point->is_active ? __('Disable') : __('Enable') }}
                        </flux:button>
                        <flux:button size="xs" variant="ghost" icon="arrow-path" wire:click="confirmRotatePoint({{ $point->id }})">
                            {{ __('Rotate') }}
                        </flux:button>
                    </div>
                </flux:card>
            @empty
                <div class="col-span-full">
                    <flux:card class="text-center py-12 space-y-3">
                        <p class="text-zinc-500">{{ __('No QR check-in locations configured yet.') }}</p>
                        <flux:button variant="primary" icon="plus" wire:click="openCreatePointModal">{{ __('Create First QR Location') }}</flux:button>
                    </flux:card>
                </div>
            @endforelse
        </div>
    @endif

    <!-- Course Details Drill-Down Modal -->
    <flux:modal name="course-details-modal" class="w-[calc(100vw-2rem)] max-w-2xl">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Course Contact Details') }}</flux:heading>
            <div class="space-y-2.5 max-h-[65vh] overflow-y-auto pr-1">
                @forelse($detailLogs as $dLog)
                    <div class="p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                        <div>
                            <div class="font-semibold text-zinc-900 dark:text-white">{{ $dLog->checked_in_at?->format('D, M j, Y · g:i A') }}</div>
                            <div class="text-zinc-500">
                                {{ $dLog->attendancePoint?->name ?? __('Manual Entry') }}
                                @if(!is_null($dLog->distance_meters)) ({{ $dLog->distance_meters }}m) @endif
                                · {{ (int) $dLog->duration_hours }}h
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <flux:badge size="sm" :color="match($dLog->status) { 'approved' => 'green', 'rejected' => 'red', default => 'blue' }">
                                {{ ucfirst($dLog->status) }}
                            </flux:badge>
                            <flux:button size="xs" variant="outline" wire:click="inspectLog({{ $dLog->id }})">{{ __('Photo & Info') }}</flux:button>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500">{{ __('No check-in details found.') }}</p>
                @endforelse
            </div>
        </div>
    </flux:modal>

    <!-- Inspect Single Log & Selfie Comparison Modal -->
    <flux:modal name="inspect-log-modal" class="w-[calc(100vw-2rem)] max-w-lg">
        @if($selectedLog)
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Check-In Verification Details') }}</flux:heading>
                    <flux:subheading>{{ $selectedLog->staff?->first_name }} {{ $selectedLog->staff?->last_name }} · {{ $selectedLog->courseAllocation?->course?->course_code }}</flux:subheading>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="text-center space-y-1.5">
                        <span class="text-[11px] font-bold uppercase text-zinc-500">{{ __('Profile Photo') }}</span>
                        @if($selectedLog->staff?->photo_url)
                            <img src="{{ $selectedLog->staff->photo_url }}" alt="Profile" class="w-full h-36 object-cover rounded-xl border border-zinc-200 dark:border-zinc-700" />
                        @else
                            <div class="w-full h-36 rounded-xl bg-zinc-100 dark:bg-zinc-800 flex items-center justify-center text-xs text-zinc-400">{{ __('No Profile Photo') }}</div>
                        @endif
                    </div>
                    <div class="text-center space-y-1.5">
                        <span class="text-[11px] font-bold uppercase text-zinc-500">{{ __('Check-In Selfie') }}</span>
                        @if($selectedLog->photo_base64)
                            <img src="{{ $selectedLog->photo_base64 }}" alt="Check-in Selfie" class="w-full h-36 object-cover rounded-xl border-2 border-accent" />
                        @else
                            <div class="w-full h-36 rounded-xl bg-zinc-100 dark:bg-zinc-800 flex items-center justify-center text-xs text-zinc-400">
                                {{ $selectedLog->photo_purged_at ? __('Purged') : __('Not Captured') }}
                            </div>
                        @endif
                    </div>
                </div>

                <dl class="grid grid-cols-2 gap-3 p-3.5 rounded-xl bg-zinc-50 dark:bg-zinc-800/60 text-xs">
                    <div>
                        <dt class="text-zinc-500">{{ __('Checked In') }}</dt>
                        <dd class="font-semibold">{{ $selectedLog->checked_in_at?->format('M j, Y · g:i A') }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500">{{ __('Duration') }}</dt>
                        <dd class="font-semibold">{{ (int) $selectedLog->duration_hours }} {{ __('Hour(s)') }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500">{{ __('QR Station') }}</dt>
                        <dd class="font-semibold">{{ $selectedLog->attendancePoint?->name ?? __('Manual Entry') }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500">{{ __('GPS Proximity') }}</dt>
                        <dd class="font-semibold">{{ !is_null($selectedLog->distance_meters) ? $selectedLog->distance_meters.'m' : '—' }}</dd>
                    </div>
                </dl>

                <div class="flex flex-col sm:flex-row justify-end gap-2">
                    @if($selectedLog->status !== 'rejected')
                        <flux:button variant="danger" size="sm" wire:click="confirmRejectLog({{ $selectedLog->id }})">{{ __('Reject Contact') }}</flux:button>
                    @endif
                    @if($selectedLog->status !== 'approved')
                        <flux:button variant="primary" size="sm" wire:click="updateLogStatus({{ $selectedLog->id }}, 'approved')">{{ __('Approve Contact') }}</flux:button>
                    @endif
                </div>
            </div>
        @endif
    </flux:modal>

    <!-- Create / Edit QR Point Modal -->
    <flux:modal name="qr-point-modal" class="w-[calc(100vw-2rem)] max-w-lg">
        <form wire:submit="savePoint" class="space-y-4">
            <flux:heading size="lg">{{ $editingPointId ? __('Edit QR Check-In Location') : __('New QR Check-In Location') }}</flux:heading>

            @if(auth()->user()->hasRole('Super Admin'))
                <flux:select wire:model.live="point_institution_id" :label="__('Institution')" required>
                    <flux:select.option value="">{{ __('Select Institution...') }}</flux:select.option>
                    @foreach ($institutions as $inst)
                        <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:input wire:model="point_name" :label="__('Location / Hall Name')" placeholder="e.g. Block A Lecture Hall 1" required />

            <flux:select wire:model="point_department_id" :label="__('Department (Optional)')">
                <flux:select.option value="">{{ __('All Departments / General Venue') }}</flux:select.option>
                @foreach ($departments as $dept)
                    <flux:select.option :value="$dept->id">{{ $dept->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-medium text-zinc-700 dark:text-zinc-200">{{ __('Venue GPS Coordinates') }}</span>
                    <flux:button
                        type="button"
                        size="xs"
                        variant="outline"
                        icon="map-pin"
                        x-on:click="
                            if (!navigator.geolocation) {
                                $dispatch('notify', { message: '{{ __('GPS is not supported in this browser.') }}', variant: 'error' });
                                return;
                            }
                            navigator.geolocation.getCurrentPosition(
                                (pos) => {
                                    $wire.set('point_latitude', pos.coords.latitude.toFixed(7));
                                    $wire.set('point_longitude', pos.coords.longitude.toFixed(7));
                                    $dispatch('notify', { message: '{{ __('GPS coordinates captured successfully.') }}', variant: 'success' });
                                },
                                () => $dispatch('notify', { message: '{{ __('Unable to get GPS location. Enable location permission and try again.') }}', variant: 'error' }),
                                { enableHighAccuracy: true, timeout: 12000 }
                            );
                        "
                    >
                        {{ __('Use My Current GPS') }}
                    </flux:button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <flux:input wire:model="point_latitude" :label="__('Latitude')" placeholder="12.1702400" required />
                    <flux:input wire:model="point_longitude" :label="__('Longitude')" placeholder="6.6589300" required />
                </div>
            </div>

            <flux:input wire:model="point_radius_meters" type="number" min="10" max="5000" :label="__('Allowed Radius (Meters)')" required />
            <flux:checkbox wire:model="point_is_active" :label="__('Station is active and accepting scans')" />

            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" class="w-full sm:w-auto">{{ __('Save Location') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Manual Admin Check-In Modal -->
    <flux:modal name="manual-checkin-modal" class="w-[calc(100vw-2rem)] max-w-md">
        <form wire:submit="saveManualCheckIn" class="space-y-4">
            <flux:heading size="lg">{{ __('Record Manual Staff Check-In') }}</flux:heading>

            <flux:select wire:model.live="manual_staff_id" :label="__('Lecturer')" required>
                <flux:select.option value="">{{ __('Select Lecturer...') }}</flux:select.option>
                @foreach ($staffOptions as $st)
                    <flux:select.option :value="$st->id">{{ $st->first_name }} {{ $st->last_name }} ({{ $st->staff_number }})</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="manual_course_allocation_id" :label="__('Course Allocation')" required>
                <flux:select.option value="">{{ __('Select Allocated Course...') }}</flux:select.option>
                @foreach ($manualAllocations as $alloc)
                    <flux:select.option :value="$alloc->id">{{ $alloc->course?->course_code }} — {{ $alloc->course?->title }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <flux:input wire:model="manual_date" type="date" :label="__('Lecture Date')" required />
                <flux:select wire:model="manual_duration_hours" :label="__('Duration')" required>
                    <flux:select.option :value="1">{{ __('1 Hour') }}</flux:select.option>
                    <flux:select.option :value="2">{{ __('2 Hours') }}</flux:select.option>
                </flux:select>
            </div>

            <flux:textarea wire:model="manual_notes" :label="__('Reason / Notes')" rows="2" placeholder="{{ __('Optional audit note...') }}" />

            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" class="w-full sm:w-auto">{{ __('Save Record') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Purge Old Selfies Confirmation Modal -->
    <flux:modal name="purge-photos-modal" class="w-[calc(100vw-2rem)] max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Purge Archived Selfies?') }}</flux:heading>
                <flux:subheading>
                    {{ __('This will remove stored Base64 selfie images from previous months to free database space. All lecture check-in counts, hours, and payroll records remain intact.') }}
                </flux:subheading>
            </div>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="purgePreviousMonthPhotos" wire:loading.attr="disabled" class="w-full sm:w-auto">
                    {{ __('Purge Selfies') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <!-- Rotate QR Token Confirmation Modal -->
    <flux:modal name="rotate-token-modal" class="w-[calc(100vw-2rem)] max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Regenerate QR Token?') }}</flux:heading>
                <flux:subheading>
                    {{ __('Rotating the QR token for') }} <strong>{{ $confirmingRotatePointName }}</strong> {{ __('will invalidate all previously printed QR posters for this venue.') }}
                </flux:subheading>
            </div>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="regeneratePointToken" wire:loading.attr="disabled" class="w-full sm:w-auto">
                    {{ __('Regenerate Token') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <!-- Reject Check-In Confirmation Modal -->
    <flux:modal name="reject-log-modal" class="w-[calc(100vw-2rem)] max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Reject Lecture Contact?') }}</flux:heading>
                <flux:subheading>
                    {{ __('Rejecting this check-in will exclude it from monthly contacts, PayrollCalculator, and Attendance Payments.') }}
                </flux:subheading>
            </div>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="rejectConfirmedLog" wire:loading.attr="disabled" class="w-full sm:w-auto">
                    {{ __('Reject Contact') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
