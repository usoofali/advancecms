<?php

use App\Models\Department;
use App\Models\Program;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Edit Program')] class extends Component {
    public Program $program;
    public int|string|null $institution_id = '';
    public int|string|null $department_id = '';
    public string $name = '';
    public string $acronym = '';
    public int $duration_years = 3;
    public string $award_type = 'diploma';
    public string $status = 'active';
    public bool $results_locked = false;
    public bool $exam_scores_locked = false;

    public function mount(Program $program): void
    {
        Gate::authorize('programs.edit');

        $user_institution_id = auth()->user()->institution_id;
        if ($user_institution_id && $program->institution_id !== $user_institution_id) {
            abort(403, 'Unauthorized. This program record belongs to another institution.');
        }

        $this->program = $program;
        $this->institution_id = $program->institution_id ?? ($user_institution_id ?? '');
        $this->department_id = $program->department_id;
        $this->name = $program->name;
        $this->acronym = $program->acronym ?? '';
        $this->duration_years = $program->duration_years;
        $this->award_type = $program->award_type;
        $this->status = $program->status;
        $this->results_locked = (bool) $program->results_locked;
        $this->exam_scores_locked = (bool) $program->exam_scores_locked;
    }

    public function updatedInstitutionId(): void
    {
        if ($this->institution_id === 'null') {
            $this->institution_id = '';
        }

        $this->department_id = '';
    }

    public function save(): void
    {
        Gate::authorize('programs.edit');

        if ($this->institution_id === 'null') {
            $this->institution_id = '';
        }
        if ($this->department_id === 'null') {
            $this->department_id = '';
        }

        $this->name = trim($this->name);
        $this->acronym = strtoupper(trim($this->acronym));

        $validated = $this->validate([
            'institution_id' => ['required', 'exists:institutions,id'],
            'department_id'  => [
                'required',
                Rule::exists('departments', 'id')->where(
                    fn ($query) => $query->where('institution_id', $this->institution_id),
                ),
            ],
            'name'           => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $this->institution_id) {
                        return;
                    }

                    $exists = Program::query()
                        ->where('institution_id', $this->institution_id)
                        ->where('id', '!=', $this->program->id)
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                        ->exists();

                    if ($exists) {
                        $fail(__('A program with this name already exists in the selected institution.'));
                    }
                },
            ],
            'acronym'        => [
                'required',
                'string',
                'max:10',
                Rule::unique('programs', 'acronym')
                    ->ignore($this->program->id)
                    ->where(
                        fn ($query) => $query->where('institution_id', $this->institution_id),
                    ),
            ],
            'duration_years' => ['required', 'integer', 'min:1', 'max:10'],
            'award_type'    => ['required', 'in:certificate,diploma,degree'],
            'status'         => ['required', 'in:active,inactive'],
            'results_locked' => ['boolean'],
            'exam_scores_locked' => ['boolean'],
        ], [
            'acronym.unique' => __('A program with this acronym already exists in the selected institution.'),
        ]);

        $this->program->update($validated);

        session()->flash('success', 'Program updated successfully.');

        $this->redirect(route('cms.programs.index'), navigate: true);
    }

    public function with(): array
    {
        $instId = $this->institution_id && $this->institution_id !== 'null'
            ? (int) $this->institution_id
            : null;

        return [
            'institutions' => auth()->user()->institution_id
                ? []
                : \App\Models\Institution::query()->where('status', 'active')->orderBy('name')->get(),
            'departments' => $instId
                ? Department::query()->where('institution_id', $instId)->orderBy('name')->get()
                : collect(),
            'existingPrograms' => $instId
                ? Program::query()
                    ->where('institution_id', $instId)
                    ->where('id', '!=', $this->program->id)
                    ->orderBy('name')
                    ->get(['id', 'name', 'acronym'])
                : collect(),
        ];
    }
}; ?>

<div class="mx-auto max-w-2xl">
    <div class="mb-6">
        <flux:heading size="xl">{{ __('Edit Program') }}</flux:heading>
        <flux:subheading>{{ $name }}</flux:subheading>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:fieldset>
            <flux:legend>{{ __('Program Details') }}</flux:legend>
            <div class="grid gap-6">
                @if (!auth()->user()->institution_id)
                <flux:select wire:model.live="institution_id" :label="__('Institution')" required>
                    <flux:select.option value="">{{ __('Select institution...') }}</flux:select.option>
                    @foreach ($institutions as $inst)
                    <flux:select.option :value="$inst->id">{{ $inst->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                @endif

                <flux:select wire:model="department_id" :label="__('Department')" required :disabled="!$institution_id || $institution_id === 'null'">
                    <flux:select.option value="">{{ __('Select department...') }}</flux:select.option>
                    @foreach ($departments as $dept)
                    <flux:select.option :value="$dept->id">{{ $dept->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                @if (!auth()->user()->institution_id && $institution_id && $institution_id !== 'null')
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50/70 p-3 dark:border-zinc-700 dark:bg-zinc-900/40">
                        <div class="text-xs font-semibold text-zinc-700 dark:text-zinc-300 mb-1.5">
                            {{ __('Other Programs in Selected Institution') }} ({{ $existingPrograms->count() }})
                        </div>
                        @if ($existingPrograms->isNotEmpty())
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($existingPrograms as $existingProg)
                                    <flux:badge size="sm" color="zinc" variant="outline">
                                        {{ $existingProg->acronym ? $existingProg->acronym . ' - ' : '' }}{{ $existingProg->name }}
                                    </flux:badge>
                                @endforeach
                            </div>
                        @else
                            <div class="text-xs text-zinc-500">{{ __('No other programs registered for this institution.') }}</div>
                        @endif
                    </div>
                @endif

                <flux:input wire:model="name" :label="__('Program Name')" required />

                <flux:input wire:model="acronym" :label="__('Acronym')" required />

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                    <flux:input wire:model="duration_years" :label="__('Duration (Years)')" type="number" required />
                    <flux:select wire:model="award_type" :label="__('Award Type')">
                        <flux:select.option value="certificate">{{ __('Certificate') }}</flux:select.option>
                        <flux:select.option value="diploma">{{ __('Diploma') }}</flux:select.option>
                        <flux:select.option value="hnd">{{ __('HND') }}</flux:select.option>
                        <flux:select.option value="degree">{{ __('Degree') }}</flux:select.option>
                    </flux:select>
                </div>

                <flux:select wire:model="status" :label="__('Status')">
                    <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
                    <flux:select.option value="inactive">{{ __('Inactive') }}</flux:select.option>
                </flux:select>

                <div class="pt-2 border-t border-zinc-100 dark:border-zinc-800">
                    <flux:switch wire:model="results_locked" :label="__('Lock Results for Students')" :description="__('If enabled, students in this program will not be able to view their academic results and will see a message indicating results are being processed.')" />
                    <flux:switch wire:model="exam_scores_locked" :label="__('Lock Manual Exam Score Entry')" :description="__('If enabled, exam score fields in Result Entry will be disabled (read-only) for students in this program. CA scores can still be edited.')" />
                </div>
            </div>
        </flux:fieldset>

        <div class="flex items-center justify-end gap-3">
            <flux:button :href="route('cms.programs.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button type="submit" variant="primary">{{ __('Update Program') }}</flux:button>
        </div>
    </form>
</div>
</div>