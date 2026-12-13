<?php

use App\Models\AcademicSession;
use App\Models\CaTest;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Manage CA Tests')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $filter_institution_id = '';

    #[Url]
    public string $filter_session = '';

    #[Url]
    public string $filter_semester = '';

    #[Url]
    public string $filter_program_id = '';

    #[Url]
    public string $filter_level = '';

    #[Url]
    public string $filter_status = '';

    public bool $showDeleteModal = false;
    public ?int $testToDelete = null;

    public function mount(): void
    {
        Gate::authorize('ca_tests.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterInstitutionId(): void
    {
        $this->filter_program_id = '';
        $this->resetPage();
    }

    public function updatedFilterSession(): void
    {
        $this->resetPage();
    }

    public function updatedFilterSemester(): void
    {
        $this->resetPage();
    }

    public function updatedFilterProgramId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterLevel(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset([
            'search',
            'filter_institution_id',
            'filter_session',
            'filter_semester',
            'filter_program_id',
            'filter_level',
            'filter_status',
        ]);
        $this->resetPage();
    }

    public function confirmDelete(int $id): void
    {
        Gate::authorize('ca_tests.edit');
        $test = CaTest::findOrFail($id);
        $user = auth()->user();

        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $test->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized action.');
        }

        $this->testToDelete = $id;
        $this->showDeleteModal = true;
    }

    public function deleteTest(): void
    {
        Gate::authorize('ca_tests.edit');
        
        if (! $this->testToDelete) {
            return;
        }
        
        $test = CaTest::findOrFail($this->testToDelete);
        $user = auth()->user();
        
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isInstAdmin = $user->hasRole('Institutional Admin');

        if (! $isSuperAdmin && $user->institution_id && (int) $test->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized action.');
        }
        
        if (! $isSuperAdmin && ! $isInstAdmin && $test->created_by_id !== $user->id) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'You are not authorized to delete this CA test. Only the creator or administrators can delete it.',
            ]);
            return;
        }

        if ($test->attempts()->count() > 0) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Cannot delete a CA test that has student attempts.',
            ]);
            return;
        }

        $test->delete();

        $this->showDeleteModal = false;
        $this->testToDelete = null;

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => 'CA Test deleted successfully.',
        ]);
    }

    public function with(): array
    {
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isInstAdmin = $user->hasRole('Institutional Admin');
        $scopedDeptIds = $isSuperAdmin ? [] : array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        ));
        $canSwitchInstitution = $isSuperAdmin || ! $user->institution_id;
        $effectiveInstId = $canSwitchInstitution
            ? ($this->filter_institution_id !== '' ? (int) $this->filter_institution_id : null)
            : $user->institution_id;

        $search = trim($this->search);
        $programId = $this->filter_program_id !== '' ? (int) $this->filter_program_id : null;
        $level = $this->filter_level !== '' ? (int) $this->filter_level : null;

        $tests = CaTest::query()
            ->with(['institution', 'course.institution', 'course.program', 'academicSession', 'semester', 'createdBy'])
            ->withCount('questions')
            ->when($effectiveInstId, fn ($q) => $q->where('institution_id', $effectiveInstId))
            ->when($this->filter_session !== '', fn ($q) => $q->where('academic_session_id', (int) $this->filter_session))
            ->when($this->filter_semester !== '', function ($q) {
                $q->whereHas('semester', fn ($sq) => $sq->whereRaw('LOWER(name) = ?', [strtolower($this->filter_semester)]));
            })
            ->when($programId || $level, function ($q) use ($programId, $level) {
                $q->whereHas('course', function ($cq) use ($programId, $level) {
                    $cq->when($programId, function ($pq) use ($programId) {
                        $pq->where(function ($sub) use ($programId) {
                            $sub->where('program_id', $programId)
                                ->orWhereHas('programs', fn ($ppq) => $ppq->where('programs.id', $programId));
                        });
                    })->when($level, function ($lq) use ($level, $programId) {
                        $lq->where(function ($sub) use ($level, $programId) {
                            $sub->where('level', $level)
                                ->orWhereHas('programs', function ($ppq) use ($level, $programId) {
                                    $ppq->where('program_courses.level', $level)
                                        ->when($programId, fn ($p3) => $p3->where('programs.id', $programId));
                                });
                        });
                    });
                });
            })
            ->when($this->filter_status !== '', fn ($q) => $q->where('is_published', $this->filter_status === 'published'))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($subQ) use ($search) {
                    $subQ->where('title', 'like', "%{$search}%")
                        ->orWhereHas('course', function ($cq) use ($search) {
                            $cq->where('course_code', 'like', "%{$search}%")
                                ->orWhere('title', 'like', "%{$search}%");
                        })
                        ->orWhereHas('academicSession', fn ($aq) => $aq->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(! $isSuperAdmin && ! $isInstAdmin, function ($q) use ($user, $scopedDeptIds) {
                $q->where(function ($subQ) use ($user, $scopedDeptIds) {
                    $subQ->whereIn('course_id', function ($allocQ) use ($user) {
                        $allocQ->select('course_id')
                            ->from('course_allocations')
                            ->where('user_id', $user->id);
                    });

                    if (! empty($scopedDeptIds)) {
                        $subQ->orWhereHas('course', function ($cq) use ($scopedDeptIds) {
                            $cq->whereIn('department_id', $scopedDeptIds);
                        });
                    }
                });
            })
            ->latest()
            ->paginate(15);

        return [
            'canSwitchInstitution' => $canSwitchInstitution,
            'institutions' => $canSwitchInstitution ? Institution::orderBy('name')->get() : collect(),
            'programs' => Program::query()
                ->when($effectiveInstId, fn ($q) => $q->where('institution_id', $effectiveInstId))
                ->when(! empty($scopedDeptIds), fn ($q) => $q->whereIn('department_id', $scopedDeptIds))
                ->orderBy('name')
                ->get(),
            'tests' => $tests,
            'sessions' => AcademicSession::orderByDesc('id')->get(),
            'levels' => [100, 200, 300],
        ];
    }
}; ?>

<div class="p-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
        <div>
            <flux:heading size="xl">{{ __('Manage CA Tests') }}</flux:heading>
            <flux:subheading>{{ __('Setup and monitor Continuous Assessment tests.') }}</flux:subheading>
        </div>
        <div class="flex items-center gap-3">
            @can('ca_tests.view')
                <flux:button variant="ghost" icon="trophy" :href="route('cms.ca-tests.lecturer.leaderboard')" wire:navigate>
                    {{ __('Leaderboards') }}
                </flux:button>
                <flux:button variant="ghost" icon="chart-bar" :href="route('cms.ca-tests.lecturer.results')" wire:navigate>
                    {{ __('CA Results') }}
                </flux:button>
            @endcan
            @can('ca_tests.create')
                <div class="flex-shrink-0">
                    <flux:button variant="primary" icon="plus" :href="route('cms.ca-tests.lecturer.create')" wire:navigate>
                        {{ __('Create Test') }}
                    </flux:button>
                </div>
            @endcan
        </div>
    </div>

    <div class="mb-8 space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="sm:col-span-2 {{ $canSwitchInstitution ? 'lg:col-span-2' : 'lg:col-span-2' }}">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :label="__('Search')"
                    placeholder="{{ __('Search by title, course code, or session...') }}" />
            </div>

            @if ($canSwitchInstitution)
                <flux:select wire:model.live="filter_institution_id" :label="__('Institution')">
                    <option value="">{{ __('All Institutions') }}</option>
                    @foreach ($institutions as $institution)
                        <option value="{{ $institution->id }}">{{ $institution->acronym ?: $institution->name }}</option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="filter_session" :label="__('Session')">
                <option value="">{{ __('All Sessions') }}</option>
                @foreach ($sessions as $session)
                    <option value="{{ $session->id }}">{{ $session->name }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="filter_semester" :label="__('Semester')">
                <option value="">{{ __('All Semesters') }}</option>
                <option value="first">{{ __('First Semester') }}</option>
                <option value="second">{{ __('Second Semester') }}</option>
            </flux:select>

            <flux:select wire:model.live="filter_program_id" :label="__('Program')">
                <option value="">{{ __('All Programs') }}</option>
                @foreach ($programs as $program)
                    <option value="{{ $program->id }}">{{ $program->acronym ? $program->acronym . ' - ' : '' }}{{ $program->name }}</option>
                @endforeach
            </flux:select>

            <div class="grid grid-cols-2 gap-3 {{ $canSwitchInstitution ? 'lg:col-span-6 sm:grid-cols-2 lg:grid-cols-4' : '' }}">
                <flux:select wire:model.live="filter_level" :label="__('Level')">
                    <option value="">{{ __('All Levels') }}</option>
                    @foreach ($levels as $lvl)
                        <option value="{{ $lvl }}">{{ $lvl }}L</option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="filter_status" :label="__('Status')">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="published">{{ __('Published') }}</option>
                    <option value="draft">{{ __('Draft') }}</option>
                </flux:select>
            </div>
        </div>

        <div class="flex items-center justify-between gap-2">
            <div>
                @if ($search !== '' || $filter_institution_id !== '' || $filter_session !== '' || $filter_semester !== '' || $filter_program_id !== '' || $filter_level !== '' || $filter_status !== '')
                    <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="resetFilters">
                        {{ __('Clear Filters') }}
                    </flux:button>
                @endif
            </div>
            <flux:badge color="zinc" variant="outline">{{ $tests->total() }} {{ __('Total Tests') }}</flux:badge>
        </div>
    </div>

    <flux:table :paginate="$tests">
        <flux:table.columns>
            <flux:table.column>{{ __('Test Title / Course') }}</flux:table.column>
            <flux:table.column>{{ __('Term') }}</flux:table.column>
            <flux:table.column>{{ __('Owner') }}</flux:table.column>
            <flux:table.column>{{ __('Type / Attempts') }}</flux:table.column>
            <flux:table.column>{{ __('Questions / Duration') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($tests as $test)
                <flux:table.row :key="$test->id">
                    <flux:table.cell>
                        <div class="flex flex-col">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-zinc-900 dark:text-white">{{ $test->title }}</span>
                                @if ($canSwitchInstitution && $test->institution)
                                    <flux:badge color="zinc" size="sm">{{ $test->institution->acronym ?: $test->institution->name }}</flux:badge>
                                @endif
                            </div>
                            <span class="text-sm text-zinc-500">
                                {{ $test->course?->course_code ?? '' }}{{ $test->course ? ' - ' . $test->course->title : '' }}
                            </span>
                        </div>
                    </flux:table.cell>

                    <flux:table.cell>
                        @if($test->academicSession)
                        <div class="flex flex-col">
                            <span class="text-sm text-zinc-900 dark:text-white">{{ $test->academicSession->name }}</span>
                            <span class="text-xs text-zinc-500 capitalize">{{ $test->semester->name ?? '' }} {{ __('Semester') }}</span>
                        </div>
                        @else
                        <span class="text-xs text-zinc-400 italic">{{ __('Unassigned') }}</span>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>
                        <span class="text-sm text-zinc-700 dark:text-zinc-300">
                            {{ $test->createdBy?->name ?? __('Admin') }}
                        </span>
                    </flux:table.cell>

                    <flux:table.cell>
                        <div class="flex flex-col gap-1 items-start">
                            <flux:badge :color="$test->test_type === 'practice' ? 'blue' : 'emerald'" size="sm">
                                {{ ucfirst($test->test_type) }}
                            </flux:badge>
                            <span class="text-xs text-zinc-500">{{ __('Max Attempts:') }} {{ $test->max_attempts }}</span>
                        </div>
                    </flux:table.cell>

                    <flux:table.cell>
                        <div class="flex flex-col gap-1 items-start">
                            <span class="text-sm font-bold text-zinc-900 dark:text-white">
                                {{ $test->questions_count }} {{ __('Questions') }}
                            </span>
                            <span class="text-xs text-zinc-600 dark:text-zinc-400">
                                <flux:icon icon="clock" class="size-3 inline-block mr-1" />
                                {{ $test->duration_minutes ? $test->duration_minutes . ' mins' : __('Untimed') }}
                            </span>
                        </div>
                    </flux:table.cell>

                    <flux:table.cell>
                        <flux:badge :color="$test->is_published ? 'success' : 'zinc'" size="sm" variant="pill">
                            {{ $test->is_published ? __('Published') : __('Draft') }}
                        </flux:badge>
                    </flux:table.cell>

                    <flux:table.cell>
                        <flux:dropdown>
                            <flux:button variant="ghost" size="sm" icon="ellipsis-vertical" />
                            <flux:menu>
                                @can('ca_tests.edit')
                                    <flux:menu.item icon="pencil-square" :href="route('cms.ca-tests.lecturer.create') . '?edit=' . $test->id" wire:navigate>
                                        {{ __('Edit Rules') }}
                                    </flux:menu.item>
                                @endcan
                                <flux:menu.item icon="question-mark-circle" :href="route('cms.ca-tests.lecturer.questions') . '?test_id=' . $test->id" wire:navigate>
                                    {{ __('Manage Questions') }}
                                </flux:menu.item>
                                <flux:menu.item icon="lock-closed" :href="route('cms.ca-tests.lecturer.access') . '?test_id=' . $test->id" wire:navigate>
                                    {{ __('Manage Access') }}
                                </flux:menu.item>
                                <flux:menu.item icon="chart-bar" :href="route('cms.ca-tests.lecturer.results', array_filter(['institution_id' => $test->institution_id, 'session_id' => $test->academic_session_id, 'semester_id' => $test->semester_id, 'course_id' => $test->course_id, 'test_id' => $test->id]))" wire:navigate>
                                    {{ __('View Results') }}
                                </flux:menu.item>
                                @can('ca_tests.edit')
                                    @if(auth()->user()->hasRole('Super Admin') || auth()->user()->hasRole('Institutional Admin') || $test->created_by_id === auth()->id())
                                        <flux:menu.separator />
                                        <flux:menu.item icon="trash" variant="danger"
                                            wire:click="confirmDelete({{ $test->id }})">
                                            {{ __('Delete Test') }}
                                        </flux:menu.item>
                                    @endif
                                @endcan
                            </flux:menu>
                        </flux:dropdown>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7" class="text-center py-20 text-zinc-500">
                        <flux:icon icon="document-text" class="size-12 mx-auto mb-4 opacity-20" />
                        <p class="font-medium text-zinc-800 dark:text-zinc-200">{{ __('No CA Tests Found') }}</p>
                        <p class="text-sm text-zinc-500 mt-1">{{ __('Get started by creating your first continuous assessment.') }}</p>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model="showDeleteModal" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete CA Test') }}</flux:heading>
                <flux:subheading>
                    <p class="mt-1">{{ __('Are you sure you want to delete this CA test? All associated questions will be permanently removed. This action cannot be undone.') }}</p>
                </flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="deleteTest">{{ __('Delete Test') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
