<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use App\Services\BulkExamCardService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Bulk Examination Cards')] class extends Component
{
    use WithPagination;
    public int|string $session_id = '';

    public int|string $semester_id = '';

    public int|string $institution_id = '';

    public int|string $department_id = '';

    public int|string $program_id = '';

    public int|string $level = '';

    public string $batch = '';

    public string $search = '';

    public bool $only_cleared = true;

    public bool $only_registered = true;

    public bool $isDepartmentLocked = false;

    /** @var array<int, string> */
    public array $selectedStudentIds = [];

    public function mount(BulkExamCardService $service): void
    {
        Gate::authorize('registrations.bulk_print_exam_cards');

        $user = auth()->user();

        $activeSession = AcademicSession::where('status', 'active')->first();
        if ($activeSession) {
            $this->session_id = $activeSession->id;
            $activeSemester = Semester::where('academic_session_id', $activeSession->id)->first();

            if ($activeSemester) {
                $this->semester_id = $activeSemester->id;
            }
        }

        if (! $user->hasRole('Super Admin')) {
            $this->institution_id = $user->institution_id ?? '';
        }

        $scopedDeptIds = $service->scopedDepartmentIds($user);
        if ($scopedDeptIds !== []) {
            $this->isDepartmentLocked = true;
            $this->department_id = $scopedDeptIds[0];
        }
    }

    public function updatedSessionId(): void
    {
        $session = $this->session_id ? AcademicSession::find($this->session_id) : null;
        $semester = $session
            ? Semester::where('academic_session_id', $session->id)->first()
            : null;

        $this->semester_id = $semester?->id ?? '';
        if (! $session?->has_batches) {
            $this->batch = '';
        }
        $this->selectedStudentIds = [];
        $this->resetPage();
    }

    public function updatedSemesterId(): void
    {
        $this->selectedStudentIds = [];
        $this->resetPage();
    }

    public function updatedInstitutionId(): void
    {
        if (! $this->isDepartmentLocked) {
            $this->department_id = '';
        }
        $this->program_id = '';
        $this->selectedStudentIds = [];
        $this->resetPage();
    }

    public function updatedDepartmentId(): void
    {
        $this->program_id = '';
        $this->selectedStudentIds = [];
        $this->resetPage();
    }

    public function updatedProgramId(): void
    {
        $this->selectedStudentIds = [];
        $this->resetPage();
    }

    public function updatedLevel(): void
    {
        $this->selectedStudentIds = [];
        $this->resetPage();
    }

    public function updatedBatch(): void
    {
        $this->selectedStudentIds = [];
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedOnlyCleared(): void
    {
        $this->selectedStudentIds = [];
        $this->resetPage();
    }

    public function updatedOnlyRegistered(): void
    {
        $this->selectedStudentIds = [];
        $this->resetPage();
    }

    public function clearSelection(): void
    {
        $this->selectedStudentIds = [];
    }

    public function getPrintUrl(?array $studentIds = null, bool $sessionHasBatches = false): string
    {
        $params = array_filter([
            'session_id' => $this->session_id,
            'semester_id' => $this->semester_id,
            'institution_id' => $this->institution_id,
            'department_id' => $this->department_id,
            'program_id' => $this->program_id,
            'level' => $this->level,
            'batch' => $sessionHasBatches ? $this->batch : '',
            'search' => trim($this->search),
            'only_cleared' => $this->only_cleared ? '1' : '0',
            'only_registered' => $this->only_registered ? '1' : '0',
        ], fn ($value) => $value !== '' && $value !== null);

        if ($studentIds !== null && $studentIds !== []) {
            $params['student_ids'] = implode(',', array_map('intval', $studentIds));
        }

        return route('cms.students.bulk-exam-cards.print', $params);
    }

    public function with(BulkExamCardService $service): array
    {
        $user = auth()->user();
        $session = $this->session_id ? AcademicSession::find($this->session_id) : null;
        $semester = $this->semester_id ? Semester::find($this->semester_id) : null;

        $instId = $this->institution_id ?: $user->institution_id;

        $departments = $instId
            ? Department::query()
                ->where('institution_id', $instId)
                ->orWhereHas('programs', fn ($pq) => $pq->where('institution_id', $instId))
                ->orderBy('name')
                ->get()
            : collect();

        $programs = $this->department_id
            ? Program::where('department_id', $this->department_id)->orderBy('name')->get()
            : ($instId ? Program::where('institution_id', $instId)->orderBy('name')->get() : collect());

        $sessionHasBatches = (bool) $session?->has_batches;
        $batchOptions = $sessionHasBatches ? $session->getBatchesList() : [];

        $result = ($session && $semester)
            ? $service->buildForClass($user, $session, $semester, [
                'institution_id' => $this->institution_id,
                'department_id' => $this->department_id,
                'program_id' => $this->program_id,
                'level' => $this->level,
                'batch' => $sessionHasBatches ? $this->batch : '',
                'search' => $this->search,
                'only_cleared' => $this->only_cleared,
                'only_registered' => $this->only_registered,
            ], false)
            : [
                'roster' => collect(),
                'cards' => collect(),
                'counts' => ['total' => 0, 'eligible' => 0, 'uncleared' => 0, 'unregistered' => 0],
            ];

        $eligibleIds = $result['roster']
            ->where('is_eligible', true)
            ->map(fn (array $row) => (string) $row['student']->id)
            ->values()
            ->all();

        $validSelectedIds = array_values(array_intersect($this->selectedStudentIds, $eligibleIds));

        $perPage = 25;
        $currentPage = max(1, (int) $this->getPage());
        $rosterCollection = $result['roster'];
        $paginatedRoster = new LengthAwarePaginator(
            $rosterCollection->forPage($currentPage, $perPage)->values(),
            $rosterCollection->count(),
            $perPage,
            $currentPage,
            ['path' => request()->url()]
        );

        return [
            'sessions' => AcademicSession::orderBy('name', 'desc')->get(),
            'semesters' => $this->session_id ? Semester::where('academic_session_id', $this->session_id)->get() : collect(),
            'institutions' => $user->hasRole('Super Admin') ? Institution::orderBy('name')->get() : collect(),
            'departments' => $departments,
            'programs' => $programs,
            'batchOptions' => $batchOptions,
            'sessionHasBatches' => $sessionHasBatches,
            'session' => $session,
            'semester' => $semester,
            'roster' => $paginatedRoster,
            'counts' => $result['counts'],
            'validSelectedIds' => $validSelectedIds,
            'printAllUrl' => ($session && $semester) ? $this->getPrintUrl(null, $sessionHasBatches) : null,
            'printSelectedUrl' => ($session && $semester && $validSelectedIds !== []) ? $this->getPrintUrl($validSelectedIds, $sessionHasBatches) : null,
        ];
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Bulk Examination Cards') }}</flux:heading>
            <flux:subheading>{{ __('Generate and print examination cards for an entire class or selected students in one print job.') }}</flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($printSelectedUrl)
                <flux:button icon="printer" variant="filled" target="_blank" :href="$printSelectedUrl">
                    {{ __('Print Selected') }} ({{ count($validSelectedIds) }})
                </flux:button>
                <flux:button variant="ghost" wire:click="clearSelection">
                    {{ __('Clear Selection') }}
                </flux:button>
            @endif

            @if ($printAllUrl && $counts['eligible'] > 0)
                <flux:button icon="printer" variant="primary" target="_blank" :href="$printAllUrl">
                    {{ __('Print All Eligible') }} ({{ $counts['eligible'] }})
                </flux:button>
            @else
                <flux:button icon="printer" variant="primary" disabled>
                    {{ __('Print All Eligible (0)') }}
                </flux:button>
            @endif
        </div>
    </div>

    {{-- Filters --}}
    <flux:card class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            @if (auth()->user()->hasRole('Super Admin'))
                <flux:select wire:model.live="institution_id" :label="__('Institution')">
                    <flux:select.option value="">{{ __('All Institutions') }}</flux:select.option>
                    @foreach ($institutions as $inst)
                        <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="session_id" :label="__('Academic Session')">
                <flux:select.option value="">{{ __('Select Session') }}</flux:select.option>
                @foreach ($sessions as $sessionOption)
                    <flux:select.option :value="$sessionOption->id">{{ $sessionOption->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:key="semester-select-{{ $session_id }}" wire:model.live="semester_id" :label="__('Semester')" :disabled="!$session_id">
                <flux:select.option value="">{{ __('Select Semester') }}</flux:select.option>
                @foreach ($semesters as $semesterOption)
                    <flux:select.option :value="$semesterOption->id">{{ ucfirst($semesterOption->name) }}</flux:select.option>
                @endforeach
            </flux:select>

            @if (! $isDepartmentLocked)
                <flux:select wire:key="dept-select-{{ $institution_id }}" wire:model.live="department_id" :label="__('Department')">
                    <flux:select.option value="">{{ __('All Departments') }}</flux:select.option>
                    @foreach ($departments as $dept)
                        <flux:select.option :value="$dept->id">{{ $dept->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:key="prog-select-{{ $institution_id }}-{{ $department_id }}" wire:model.live="program_id" :label="__('Program')">
                <flux:select.option value="">{{ __('All Programs') }}</flux:select.option>
                @foreach ($programs as $prog)
                    <flux:select.option :value="$prog->id">{{ $prog->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="level" :label="__('Level')">
                <flux:select.option value="">{{ __('All Levels') }}</flux:select.option>
                @foreach ([100, 200, 300, 400, 500] as $lvl)
                    <flux:select.option :value="$lvl">{{ $lvl }}L</flux:select.option>
                @endforeach
            </flux:select>

            @if ($sessionHasBatches)
                <flux:select wire:key="batch-select-{{ $session_id }}" wire:model.live="batch" :label="__('Batch')">
                    <flux:select.option value="">{{ __('All Batches') }}</flux:select.option>
                    @foreach ($batchOptions as $b)
                        <flux:select.option :value="$b">{{ __('Batch ') . $b . ($b === 'A' ? ' (' . __('Default') . ')' : '') }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:input wire:model.live.debounce.300ms="search" :label="__('Search Student')" icon="magnifying-glass" :placeholder="__('Name or matric no...')" />
        </div>

        <div class="flex flex-wrap items-center gap-6 pt-3 border-t border-zinc-100 dark:border-zinc-800">
            <flux:switch wire:model.live="only_cleared" :label="__('Only fee-cleared students')" />
            <flux:switch wire:model.live="only_registered" :label="__('Only students with registered courses')" />
        </div>
    </flux:card>

    {{-- Summary Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <flux:card class="p-4">
            <div class="text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">{{ __('Matching Active Students') }}</div>
            <div class="mt-1 text-2xl font-bold text-zinc-900 dark:text-white">{{ $counts['total'] }}</div>
        </flux:card>

        <flux:card class="p-4 border-emerald-200 dark:border-emerald-900/60">
            <div class="text-xs font-medium uppercase tracking-wider text-emerald-700 dark:text-emerald-400">{{ __('Ready to Print') }}</div>
            <div class="mt-1 text-2xl font-bold text-emerald-700 dark:text-emerald-400">{{ $counts['eligible'] }}</div>
        </flux:card>

        <flux:card class="p-4 border-amber-200 dark:border-amber-900/60">
            <div class="text-xs font-medium uppercase tracking-wider text-amber-700 dark:text-amber-400">{{ __('Unpaid Exam Fees') }}</div>
            <div class="mt-1 text-2xl font-bold text-amber-700 dark:text-amber-400">{{ $counts['uncleared'] }}</div>
        </flux:card>

        <flux:card class="p-4">
            <div class="text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">{{ __('No Courses Registered') }}</div>
            <div class="mt-1 text-2xl font-bold text-zinc-700 dark:text-zinc-300">{{ $counts['unregistered'] }}</div>
        </flux:card>
    </div>

    {{-- Roster Table --}}
    @if (! $session || ! $semester)
        <flux:card class="p-12 text-center">
            <flux:icon.document-magnifying-glass class="size-10 mx-auto mb-3 text-zinc-400" />
            <flux:heading size="lg">{{ __('Select Session & Semester') }}</flux:heading>
            <flux:subheading class="mt-1">{{ __('Choose an academic session and semester above to load students for bulk exam card generation.') }}</flux:subheading>
        </flux:card>
    @else
        <flux:card wire:loading.class="opacity-60 transition-opacity">
            <div class="relative overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead>
                        <tr class="border-b border-zinc-200 dark:border-zinc-700 text-xs uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                            <th class="py-3 px-3 w-10">{{ __('Pick') }}</th>
                            <th class="py-3 px-3">{{ __('S/N') }}</th>
                            <th class="py-3 px-3">{{ __('Matric Number') }}</th>
                            <th class="py-3 px-3">{{ __('Full Name') }}</th>
                            <th class="py-3 px-3">{{ __('Program / Level') }}</th>
                            <th class="py-3 px-3">{{ __('Courses') }}</th>
                            <th class="py-3 px-3">{{ __('Eligibility') }}</th>
                            <th class="py-3 px-3 text-right">{{ __('Card') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @forelse ($roster as $index => $row)
                            @php $student = $row['student']; @endphp
                            <tr wire:key="bulk-exam-student-{{ $student->id }}" class="{{ $row['is_eligible'] ? '' : 'opacity-65 bg-zinc-50/60 dark:bg-zinc-900/40' }}">
                                <td class="py-3 px-3">
                                    @if ($row['is_eligible'])
                                        <input
                                            type="checkbox"
                                            value="{{ $student->id }}"
                                            wire:model.live="selectedStudentIds"
                                            class="rounded border-zinc-300 dark:border-zinc-600 text-zinc-900 focus:ring-zinc-500"
                                        >
                                    @else
                                        <span class="text-zinc-300 dark:text-zinc-600">&mdash;</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-zinc-500">{{ ($roster->firstItem() ?? 1) + $index }}</td>
                                <td class="py-3 px-3 font-mono font-semibold uppercase text-zinc-900 dark:text-zinc-100">
                                    {{ $student->matric_number }}
                                </td>
                                <td class="py-3 px-3 font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $student->full_name }}
                                </td>
                                <td class="py-3 px-3 text-zinc-600 dark:text-zinc-400">
                                    <div>{{ $student->program?->acronym }} &bull; {{ $student->currentLevel($session) }}L</div>
                                    <div class="text-xs text-zinc-500">{{ $student->batch ? __('Batch ') . $student->batch : __('Batch A') }}</div>
                                </td>
                                <td class="py-3 px-3">
                                    <flux:badge size="sm" :color="$row['has_courses'] ? 'zinc' : 'amber'">
                                        {{ $row['courses_count'] }} {{ \Illuminate\Support\Str::plural('course', $row['courses_count']) }}
                                    </flux:badge>
                                </td>
                                <td class="py-3 px-3">
                                    @if ($row['is_eligible'])
                                        <flux:badge size="sm" color="green">{{ __('Ready') }}</flux:badge>
                                    @else
                                        <div class="flex flex-wrap gap-1">
                                            @foreach ($row['exclusion_reasons'] as $reason)
                                                <flux:badge size="sm" color="red">{{ $reason }}</flux:badge>
                                            @endforeach
                                        </div>
                                        @if (! empty($row['missing_invoice_titles']))
                                            <div class="text-[11px] text-zinc-500 mt-1">
                                                {{ implode(', ', $row['missing_invoice_titles']) }}
                                            </div>
                                        @endif
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-right">
                                    @can('registrations.print_exam_card')
                                        <flux:button
                                            size="xs"
                                            variant="ghost"
                                            icon="eye"
                                            target="_blank"
                                            :href="route('cms.students.exam-card', ['student' => $student->id, 'session' => $session->id, 'semester' => $semester->id])"
                                        >
                                            {{ __('View') }}
                                        </flux:button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-10 text-center text-zinc-500 dark:text-zinc-400">
                                    {{ __('No active students match the selected filters.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($roster->hasPages())
                <div class="mt-4 pt-3 border-t border-zinc-100 dark:border-zinc-800">
                    {{ $roster->links() }}
                </div>
            @endif
        </flux:card>
    @endif
</div>
