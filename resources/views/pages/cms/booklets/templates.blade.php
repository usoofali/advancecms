<?php

use App\Models\BookletTemplate;
use App\Models\Institution;
use App\Models\Program;
use App\Services\BookletGenerationService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Booklet Templates')] class extends Component
{
    use WithFileUploads, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $filter_institution_id = '';

    public bool $showModal = false;

    public bool $showPreviewModal = false;

    public bool $showDeleteModal = false;

    public ?int $editingId = null;

    public ?int $previewTemplateId = null;

    public ?int $deletingId = null;

    public string $institution_id = '';

    public string $program_id = '';

    public string $name = '';

    public string $badge_code = 'CSC';

    public string $accent_color = '#7C2456';

    public string $paper_size = 'a4_landscape';

    public string $header_title = '';

    public string $affiliation_text = '';

    public string $address_text = '';

    public string $watermark_text = '';

    public string $instructions_text = '';

    public int $examiner_rows = 24;

    public int $question_boxes = 12;

    public string $department_field_source = 'program';

    public bool $show_candidate_name = false;

    public string $serial_prefix = '';

    public int $serial_padding = 5;

    public int $next_serial_number = 1;

    public bool $is_active = true;

    public string $primary_logo_source = 'institution'; // institution | custom

    public $primary_logo;

    public ?string $existing_primary_logo_path = null;

    public string $back_crest_source = 'primary'; // primary | custom

    public $secondary_logo;

    public ?string $existing_secondary_logo_path = null;

    public $back_crest;

    public ?string $existing_back_crest_path = null;

    public function mount(): void
    {
        Gate::authorize('booklets.manage_templates');
        $user = auth()->user();

        if (! $this->canSwitchInstitution() && $user->institution_id) {
            $this->institution_id = (string) $user->institution_id;
        }
    }

    private function canSwitchInstitution(): bool
    {
        $user = auth()->user();

        return $user->hasRole('Super Admin') || ! $user->institution_id;
    }

    private function resolveEffectiveInstitutionId(): ?int
    {
        $user = auth()->user();
        if (! $this->canSwitchInstitution()) {
            return $user->institution_id ? (int) $user->institution_id : null;
        }

        return $this->filter_institution_id !== '' ? (int) $this->filter_institution_id : null;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterInstitutionId(): void
    {
        $this->resetPage();
    }

    public function updatedInstitutionId(): void
    {
        $this->program_id = '';
        $inst = $this->institution_id !== '' ? Institution::find((int) $this->institution_id) : null;
        if ($inst && ! $this->editingId) {
            $this->watermark_text = strtoupper((string) $inst->name);
        }
    }

    public function updatedProgramId(mixed $value): void
    {
        if (! $value || $this->editingId) {
            return;
        }

        $program = Program::find((int) $value);
        if ($program) {
            $this->name = "{$program->name} Booklet";
            $this->badge_code = strtoupper((string) ($program->acronym ?: substr(preg_replace('/[^A-Za-z]/', '', $program->name), 0, 3) ?: 'PRG'));
        }
    }

    public function create(): void
    {
        Gate::authorize('booklets.manage_templates');
        $this->resetForm();

        $user = auth()->user();
        $defaultInstId = $this->canSwitchInstitution()
            ? ($this->filter_institution_id !== '' ? (int) $this->filter_institution_id : Institution::orderBy('name')->value('id'))
            : $user->institution_id;

        if ($defaultInstId) {
            $this->institution_id = (string) $defaultInstId;
            $inst = Institution::find($defaultInstId);
            if ($inst) {
                $this->watermark_text = strtoupper((string) $inst->name);
            }
        }

        $this->instructions_text = implode("\n", BookletTemplate::defaultInstructions());
        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        Gate::authorize('booklets.manage_templates');
        $template = BookletTemplate::findOrFail($id);
        $this->authorizeTemplateAccess($template);

        $this->resetValidation();
        $this->editingId = $template->id;
        $this->institution_id = (string) $template->institution_id;
        $this->program_id = $template->program_id ? (string) $template->program_id : '';
        $this->name = $template->name;
        $this->badge_code = $template->badge_code;
        $this->accent_color = $template->accent_color;
        $this->paper_size = $template->paper_size;
        $this->header_title = (string) ($template->header_title ?? '');
        $this->affiliation_text = (string) ($template->affiliation_text ?? '');
        $this->address_text = (string) ($template->address_text ?? '');
        $this->watermark_text = (string) ($template->watermark_text ?? '');
        $this->instructions_text = implode("\n", $template->instructions ?: BookletTemplate::defaultInstructions());
        $this->examiner_rows = (int) $template->examiner_rows;
        $this->question_boxes = (int) $template->question_boxes;
        $this->department_field_source = $template->department_field_source;
        $this->show_candidate_name = (bool) $template->show_candidate_name;
        $this->serial_prefix = (string) ($template->serial_prefix ?? '');
        $this->serial_padding = (int) $template->serial_padding;
        $this->next_serial_number = (int) $template->next_serial_number;
        $this->is_active = (bool) $template->is_active;
        $this->existing_primary_logo_path = $template->primary_logo_path;
        $this->primary_logo_source = $template->primary_logo_path ? 'custom' : 'institution';
        $this->existing_secondary_logo_path = $template->secondary_logo_path;
        $this->existing_back_crest_path = $template->back_crest_path;
        $this->back_crest_source = $template->back_crest_path ? 'custom' : 'primary';
        $this->primary_logo = null;
        $this->secondary_logo = null;
        $this->back_crest = null;

        $this->showModal = true;
    }

    public function removeSecondaryLogo(): void
    {
        $this->secondary_logo = null;
        $this->existing_secondary_logo_path = null;
    }

    public function save(): void
    {
        Gate::authorize('booklets.manage_templates');
        $user = auth()->user();

        if (! $this->canSwitchInstitution()) {
            $this->institution_id = (string) $user->institution_id;
        }

        $validated = $this->validate([
            'institution_id' => 'required|exists:institutions,id',
            'program_id' => 'nullable|exists:programs,id',
            'name' => 'required|string|max:120',
            'badge_code' => 'required|string|max:16',
            'accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'paper_size' => 'required|in:a4_landscape,a3_landscape,a4_portrait_front',
            'header_title' => 'nullable|string|max:200',
            'affiliation_text' => 'nullable|string|max:220',
            'address_text' => 'nullable|string|max:255',
            'watermark_text' => 'nullable|string|max:160',
            'instructions_text' => 'nullable|string',
            'examiner_rows' => 'required|integer|min:10|max:32',
            'question_boxes' => 'required|integer|min:6|max:16',
            'department_field_source' => 'required|in:program,department',
            'show_candidate_name' => 'boolean',
            'serial_prefix' => 'nullable|string|max:32',
            'serial_padding' => 'required|integer|min:3|max:8',
            'next_serial_number' => 'required|integer|min:1',
            'is_active' => 'boolean',
            'primary_logo_source' => 'required|in:institution,custom',
            'primary_logo' => 'nullable|image|max:2048',
            'secondary_logo' => 'nullable|image|max:2048',
            'back_crest_source' => 'required|in:primary,custom',
            'back_crest' => 'nullable|image|max:2048',
        ]);

        $selectedInstitution = Institution::findOrFail((int) $validated['institution_id']);

        if ($this->primary_logo_source === 'institution' && empty($selectedInstitution->logo_path)) {
            $this->addError('primary_logo', __('The selected institution does not have a default logo uploaded. Please upload a custom primary logo.'));

            return;
        }

        if ($this->primary_logo_source === 'custom' && ! $this->primary_logo && ! $this->existing_primary_logo_path) {
            $this->addError('primary_logo', __('Please upload a primary institutional logo or select the institution logo option.'));

            return;
        }

        if ($validated['paper_size'] !== 'a4_portrait_front' && $this->back_crest_source === 'custom' && ! $this->back_crest && ! $this->existing_back_crest_path) {
            $this->addError('back_crest', __('Please upload a back cover crest logo or use the primary/institution logo.'));

            return;
        }

        if ($this->program_id !== '') {
            $program = Program::findOrFail((int) $this->program_id);
            if ((int) $program->institution_id !== (int) $validated['institution_id']) {
                $this->addError('program_id', 'Selected program does not belong to the chosen institution.');

                return;
            }
        }

        $instructions = collect(preg_split('/\r\n|\r|\n/', (string) $this->instructions_text))
            ->map(fn ($line) => trim((string) $line))
            ->filter()
            ->values()
            ->all();

        if (empty($instructions)) {
            $instructions = BookletTemplate::defaultInstructions();
        }

        $primaryPath = $this->primary_logo_source === 'custom' ? $this->existing_primary_logo_path : null;
        if ($this->primary_logo_source === 'custom' && $this->primary_logo) {
            if ($this->existing_primary_logo_path) {
                Storage::disk('public')->delete($this->existing_primary_logo_path);
            }
            $primaryPath = $this->primary_logo->store('booklets/logos', 'public');
        } elseif ($this->primary_logo_source === 'institution' && $this->existing_primary_logo_path) {
            Storage::disk('public')->delete($this->existing_primary_logo_path);
        }

        $secondaryPath = $this->existing_secondary_logo_path;
        if ($this->secondary_logo) {
            if ($secondaryPath) {
                Storage::disk('public')->delete($secondaryPath);
            }
            $secondaryPath = $this->secondary_logo->store('booklets/logos', 'public');
        } elseif ($this->editingId && $this->existing_secondary_logo_path === null) {
            $oldSecondary = BookletTemplate::whereKey($this->editingId)->value('secondary_logo_path');
            if ($oldSecondary) {
                Storage::disk('public')->delete($oldSecondary);
            }
        }

        $crestPath = $this->back_crest_source === 'custom' ? $this->existing_back_crest_path : null;
        if ($this->back_crest_source === 'custom' && $this->back_crest) {
            if ($this->existing_back_crest_path) {
                Storage::disk('public')->delete($this->existing_back_crest_path);
            }
            $crestPath = $this->back_crest->store('booklets/crests', 'public');
        } elseif ($this->back_crest_source === 'primary' && $this->existing_back_crest_path) {
            Storage::disk('public')->delete($this->existing_back_crest_path);
        }

        $payload = [
            'institution_id' => (int) $validated['institution_id'],
            'program_id' => $this->program_id !== '' ? (int) $this->program_id : null,
            'name' => trim($validated['name']),
            'badge_code' => strtoupper(trim($validated['badge_code'])),
            'accent_color' => strtoupper($validated['accent_color']),
            'paper_size' => $validated['paper_size'],
            'header_title' => trim((string) $validated['header_title']) ?: null,
            'affiliation_text' => trim((string) $validated['affiliation_text']) ?: null,
            'address_text' => trim((string) $validated['address_text']) ?: null,
            'primary_logo_path' => $primaryPath,
            'secondary_logo_path' => $secondaryPath,
            'back_crest_path' => $crestPath,
            'watermark_text' => trim((string) $validated['watermark_text']) ?: null,
            'instructions' => $instructions,
            'examiner_rows' => $validated['examiner_rows'],
            'question_boxes' => $validated['question_boxes'],
            'department_field_source' => $validated['department_field_source'],
            'show_candidate_name' => $this->show_candidate_name,
            'serial_prefix' => trim((string) $validated['serial_prefix']) ?: null,
            'serial_padding' => $validated['serial_padding'],
            'next_serial_number' => $validated['next_serial_number'],
            'is_active' => $this->is_active,
        ];

        if ($this->editingId) {
            $template = BookletTemplate::findOrFail($this->editingId);
            $this->authorizeTemplateAccess($template);

            $maxIssued = (int) $template->items()->max('serial_sequence');
            if ($payload['next_serial_number'] <= $maxIssued) {
                $payload['next_serial_number'] = $maxIssued + 1;
            }

            $template->update($payload);
            $msg = __('Booklet template updated successfully.');
        } else {
            BookletTemplate::create($payload);
            $msg = __('Booklet template created successfully.');
        }

        $this->showModal = false;
        $this->resetForm();
        $this->dispatch('notify', ['type' => 'success', 'message' => $msg]);
    }

    public function scaffoldProgramPresets(): void
    {
        Gate::authorize('booklets.manage_templates');
        $targetInstId = $this->resolveEffectiveInstitutionId() ?: (auth()->user()->institution_id ? (int) auth()->user()->institution_id : null);

        if (! $targetInstId) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Please filter or select an institution before scaffolding program templates.'),
            ]);

            return;
        }

        $institution = Institution::findOrFail($targetInstId);
        $programs = Program::where('institution_id', $targetInstId)->orderBy('name')->get();

        if ($programs->isEmpty()) {
            $this->dispatch('notify', [
                'type' => 'info',
                'message' => __('No programs found in this institution to scaffold.'),
            ]);

            return;
        }

        $presets = array_values(BookletGenerationService::INK_PRESETS);
        $existingProgramIds = BookletTemplate::where('institution_id', $targetInstId)
            ->whereNotNull('program_id')
            ->pluck('program_id')
            ->all();

        $created = 0;
        foreach ($programs as $idx => $program) {
            if (in_array($program->id, $existingProgramIds, true)) {
                continue;
            }

            $preset = $presets[$idx % count($presets)];
            $badge = strtoupper((string) ($program->acronym ?: substr(preg_replace('/[^A-Za-z]/', '', $program->name), 0, 3) ?: 'PRG'));

            BookletTemplate::create([
                'institution_id' => $targetInstId,
                'program_id' => $program->id,
                'name' => "{$program->name} Booklet",
                'badge_code' => $badge,
                'accent_color' => $preset['hex'],
                'paper_size' => 'a4_landscape',
                'watermark_text' => strtoupper((string) $institution->name),
                'instructions' => BookletTemplate::defaultInstructions(),
                'examiner_rows' => 24,
                'question_boxes' => 12,
                'department_field_source' => 'program',
                'show_candidate_name' => false,
                'serial_padding' => 5,
                'next_serial_number' => 1,
                'is_active' => true,
            ]);
            $created++;
        }

        $this->dispatch('notify', [
            'type' => $created > 0 ? 'success' : 'info',
            'message' => $created > 0
                ? __(':count color-coded program booklet template(s) created.', ['count' => $created])
                : __('All programs in this institution already have booklet templates.'),
        ]);
    }

    public function openPreview(int $id): void
    {
        Gate::authorize('booklets.manage_templates');
        $template = BookletTemplate::findOrFail($id);
        $this->authorizeTemplateAccess($template);
        $this->previewTemplateId = $id;
        $this->showPreviewModal = true;
    }

    public function confirmDelete(int $id): void
    {
        Gate::authorize('booklets.delete');
        $template = BookletTemplate::findOrFail($id);
        $this->authorizeTemplateAccess($template);
        $this->deletingId = $id;
        $this->showDeleteModal = true;
    }

    public function executeDelete(): void
    {
        Gate::authorize('booklets.delete');
        if (! $this->deletingId) {
            return;
        }

        $template = BookletTemplate::withCount('batches')->findOrFail($this->deletingId);
        $this->authorizeTemplateAccess($template);

        if ($template->batches_count > 0) {
            $this->showDeleteModal = false;
            $this->deletingId = null;
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => __('Cannot delete a template that already has generated booklet batches.'),
            ]);

            return;
        }

        $template->delete();
        $this->showDeleteModal = false;
        $this->deletingId = null;
        $this->dispatch('notify', ['type' => 'success', 'message' => __('Template deleted.')]);
    }

    private function authorizeTemplateAccess(BookletTemplate $template): void
    {
        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $template->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized.');
        }
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId',
            'program_id',
            'name',
            'header_title',
            'affiliation_text',
            'address_text',
            'watermark_text',
            'serial_prefix',
            'primary_logo',
            'existing_primary_logo_path',
            'secondary_logo',
            'existing_secondary_logo_path',
            'back_crest',
            'existing_back_crest_path',
        ]);
        $this->primary_logo_source = 'institution';
        $this->back_crest_source = 'primary';
        $this->badge_code = 'CSC';
        $this->accent_color = '#7C2456';
        $this->paper_size = 'a4_landscape';
        $this->examiner_rows = 24;
        $this->question_boxes = 12;
        $this->department_field_source = 'program';
        $this->show_candidate_name = false;
        $this->serial_padding = 5;
        $this->next_serial_number = 1;
        $this->is_active = true;
        $this->resetValidation();
    }

    public function with(): array
    {
        $canSwitchInstitution = $this->canSwitchInstitution();
        $effectiveInstId = $this->resolveEffectiveInstitutionId();
        $search = trim($this->search);

        $templates = BookletTemplate::query()
            ->with(['institution', 'program'])
            ->withCount(['batches', 'items'])
            ->when($effectiveInstId, fn ($q) => $q->where('institution_id', $effectiveInstId))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sq) use ($search): void {
                    $sq->where('name', 'like', "%{$search}%")
                        ->orWhere('badge_code', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(12);

        $modalInstId = $this->institution_id !== '' ? (int) $this->institution_id : $effectiveInstId;
        $selectedModalInstitution = $modalInstId ? Institution::find($modalInstId) : null;
        $previewTemplate = $this->previewTemplateId ? BookletTemplate::with('institution')->find($this->previewTemplateId) : null;

        return [
            'canSwitchInstitution' => $canSwitchInstitution,
            'institutions' => $canSwitchInstitution ? Institution::orderBy('name')->get() : collect(),
            'selectedModalInstitution' => $selectedModalInstitution,
            'modalPrograms' => $modalInstId
                ? Program::where('institution_id', $modalInstId)->orderBy('name')->get()
                : collect(),
            'templates' => $templates,
            'presets' => BookletGenerationService::INK_PRESETS,
            'paperSizes' => BookletTemplate::PAPER_SIZES,
            'previewTemplate' => $previewTemplate,
        ];
    }
}; ?>

<div class="p-4 sm:p-6 space-y-6">
    <div class="flex flex-col gap-4">
        <div class="space-y-1">
            <flux:heading size="xl">{{ __('Booklet Cover Templates') }}</flux:heading>
            <flux:subheading>{{ __('Design color-coded examination booklet covers, security watermarks, and serial sequences per program or course group.') }}</flux:subheading>
        </div>
        <div class="grid grid-cols-1 sm:flex sm:flex-wrap items-center gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('cms.booklets.index')" wire:navigate class="w-full sm:w-auto justify-center">
                {{ __('Back to Generator') }}
            </flux:button>
            <flux:button variant="subtle" icon="sparkles" wire:click="scaffoldProgramPresets" class="w-full sm:w-auto justify-center">
                {{ __('Scaffold Program Presets') }}
            </flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create" class="w-full sm:w-auto justify-center">
                {{ __('New Template') }}
            </flux:button>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :label="__('Search')"
            placeholder="{{ __('Search template name or badge code...') }}" />

        @if ($canSwitchInstitution)
            <flux:select wire:model.live="filter_institution_id" :label="__('Institution')">
                <option value="">{{ __('All Institutions') }}</option>
                @foreach ($institutions as $institution)
                    <option value="{{ $institution->id }}">{{ $institution->acronym ?: $institution->name }}</option>
                @endforeach
            </flux:select>
        @endif
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        @forelse ($templates as $template)
            <flux:card class="flex flex-col justify-between gap-4 overflow-hidden border-t-4" style="border-top-color: {{ $template->accent_color }};">
                <div class="space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded font-black text-xs text-white tracking-wider"
                                    style="background-color: {{ $template->accent_color }};">
                                    {{ $template->badge_code }}
                                </span>
                                @if ($canSwitchInstitution && $template->institution)
                                    <flux:badge size="sm" color="zinc">{{ $template->institution->acronym ?: $template->institution->name }}</flux:badge>
                                @endif
                                @unless ($template->is_active)
                                    <flux:badge size="sm" color="amber">{{ __('Inactive') }}</flux:badge>
                                @endunless
                            </div>
                            <h3 class="mt-2 font-bold text-base text-zinc-900 dark:text-white truncate">{{ $template->name }}</h3>
                            <p class="text-xs text-zinc-500 truncate">
                                {{ $template->program ? __('Program: :name', ['name' => $template->program->name]) : __('Shared / Multi-Program Template (e.g. GSE)') }}
                            </p>
                        </div>

                        <flux:dropdown>
                            <flux:button variant="ghost" size="sm" icon="ellipsis-vertical" />
                            <flux:menu>
                                <flux:menu.item icon="eye" wire:click="openPreview({{ $template->id }})">{{ __('Preview Cover') }}</flux:menu.item>
                                <flux:menu.item icon="pencil-square" wire:click="edit({{ $template->id }})">{{ __('Edit Template') }}</flux:menu.item>
                                @can('booklets.delete')
                                    <flux:menu.separator />
                                    <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $template->id }})">
                                        {{ __('Delete') }}
                                    </flux:menu.item>
                                @endcan
                            </flux:menu>
                        </flux:dropdown>
                    </div>

                    <div class="grid grid-cols-3 gap-2 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 p-3 text-xs">
                        <div>
                            <div class="text-zinc-500">{{ __('Next Serial') }}</div>
                            <div class="font-mono font-bold text-zinc-900 dark:text-white truncate">
                                {{ $template->formatSerial($template->next_serial_number) }}
                            </div>
                        </div>
                        <div>
                            <div class="text-zinc-500">{{ __('Issued') }}</div>
                            <div class="font-bold text-zinc-900 dark:text-white">{{ number_format($template->items_count) }}</div>
                        </div>
                        <div>
                            <div class="text-zinc-500">{{ __('Paper') }}</div>
                            <div class="font-medium text-zinc-800 dark:text-zinc-200 uppercase">
                                {{ str_replace(['_landscape', '_front'], [' L', ' Front'], $template->paper_size) }}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2 border-t border-zinc-100 dark:border-zinc-800">
                    <flux:button size="xs" variant="ghost" icon="eye" wire:click="openPreview({{ $template->id }})">
                        {{ __('Preview Cover') }}
                    </flux:button>
                    <flux:button size="xs" variant="subtle" icon="document-plus"
                        :href="route('cms.booklets.index', ['template_id' => $template->id])" wire:navigate>
                        {{ __('Use Template') }}
                    </flux:button>
                </div>
            </flux:card>
        @empty
            <div class="col-span-full">
                <flux:card class="text-center py-14">
                    <flux:icon icon="swatch" class="size-12 mx-auto mb-3 text-zinc-300" />
                    <flux:heading size="md">{{ __('No Booklet Templates Yet') }}</flux:heading>
                    <flux:subheading class="mt-1">
                        {{ __('Create your first color-coded booklet template or click "Scaffold Program Presets" to auto-create templates for your programs.') }}
                    </flux:subheading>
                </flux:card>
            </div>
        @endforelse
    </div>

    <div>{{ $templates->links() }}</div>

    {{-- Create / Edit Template Modal --}}
    <flux:modal wire:model="showModal" class="w-full max-w-4xl">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? __('Edit Booklet Template') : __('New Booklet Template') }}</flux:heading>
                <flux:subheading>{{ __('Configure color theme, security watermark, institution/affiliate branding, and sequential serial format.') }}</flux:subheading>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @if ($canSwitchInstitution)
                    <flux:select wire:model.live="institution_id" :label="__('Institution')" required>
                        <option value="">{{ __('-- Select Institution --') }}</option>
                        @foreach ($institutions as $inst)
                            <option value="{{ $inst->id }}">{{ $inst->name }}</option>
                        @endforeach
                    </flux:select>
                @endif

                <flux:select wire:model.live="program_id" :label="__('Linked Program (Optional)')">
                    <option value="">{{ __('Shared / Standalone (e.g. GSE / Multi-Program)') }}</option>
                    @foreach ($modalPrograms as $prog)
                        <option value="{{ $prog->id }}">{{ $prog->acronym ? $prog->acronym . ' - ' : '' }}{{ $prog->name }}</option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="name" :label="__('Template Name')" placeholder="{{ __('e.g. Computer Science Booklet') }}" required />

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <flux:input wire:model="badge_code" :label="__('Center Badge Code')" placeholder="CSC" maxlength="16" required />
                    <flux:select wire:model="paper_size" :label="__('Paper / Fold Size')">
                        @foreach ($paperSizes as $sizeKey => $sizeLabel)
                            <option value="{{ $sizeKey }}">{{ $sizeLabel }}</option>
                        @endforeach
                    </flux:select>
                </div>
            </div>

            {{-- Color Presets --}}
            <div class="space-y-2">
                <flux:label>{{ __('Booklet Ink & Security Watermark Color') }}</flux:label>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach ($presets as $preset)
                        <button type="button" wire:click="$set('accent_color', '{{ $preset['hex'] }}')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition {{ strtoupper($accent_color) === strtoupper($preset['hex']) ? 'ring-2 ring-offset-1 ring-zinc-900 dark:ring-white border-zinc-900' : 'border-zinc-200 dark:border-zinc-700' }}">
                            <span class="size-3.5 rounded-full shrink-0" style="background-color: {{ $preset['hex'] }};"></span>
                            <span>{{ $preset['label'] }}</span>
                        </button>
                    @endforeach
                    <input type="color" wire:model.live="accent_color" class="h-8 w-12 rounded border border-zinc-300 cursor-pointer" />
                    <span class="font-mono text-xs text-zinc-500">{{ $accent_color }}</span>
                </div>
                <flux:error name="accent_color" />
            </div>

            {{-- Branding & Logos --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                <flux:input wire:model="header_title" :label="__('Header Institution Title (Optional Override)')"
                    placeholder="{{ __('Defaults to Institution Name') }}" />
                <flux:input wire:model="affiliation_text" :label="__('Affiliation Line (Optional)')"
                    placeholder="{{ __('e.g. COLLEGE OF EDUCATION , KANO STATE') }}" />
                <flux:input wire:model="address_text" :label="__('Address Line (Optional Override)')"
                    placeholder="{{ __('Defaults to Institution Address') }}" />
                <flux:input wire:model="watermark_text" :label="__('Micro-text Security Watermark (Repeated on Cover)')"
                    placeholder="{{ __('Repeating institution name watermark') }}" />
            </div>

            {{-- Required & Optional Logos Configuration --}}
            <div class="space-y-4 pt-3 border-t border-zinc-100 dark:border-zinc-800">
                <flux:heading size="sm">{{ __('Booklet Logos & Security Crest') }}</flux:heading>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    {{-- 1. Primary Institutional Logo (Top-Left, Required) --}}
                    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-3.5 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-zinc-900 dark:text-white">{{ __('Front Left Logo') }}</span>
                            <flux:badge size="sm" color="rose">{{ __('Required') }}</flux:badge>
                        </div>

                        <flux:select wire:model.live="primary_logo_source" size="sm">
                            <option value="institution">{{ __("Use Institution's Logo") }}</option>
                            <option value="custom">{{ __('Upload Custom Logo') }}</option>
                        </flux:select>

                        @if ($primary_logo_source === 'institution')
                            @if ($selectedModalInstitution?->logo_path)
                                <div class="flex items-center gap-2.5 rounded-lg bg-zinc-50 dark:bg-zinc-900 p-2">
                                    <img src="{{ \Illuminate\Support\Facades\Storage::url($selectedModalInstitution->logo_path) }}" alt="Institution Logo"
                                        class="size-10 object-contain rounded bg-white p-0.5 border border-zinc-200" />
                                    <span class="text-[11px] text-zinc-600 dark:text-zinc-400">{{ __('Linked from :name', ['name' => $selectedModalInstitution->acronym ?: $selectedModalInstitution->name]) }}</span>
                                </div>
                            @else
                                <div class="rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 p-2 text-[11px] text-amber-800 dark:text-amber-300">
                                    {{ __('This institution has no default logo. Switch to "Upload Custom Logo".') }}
                                </div>
                            @endif
                        @else
                            <input type="file" wire:model="primary_logo" accept="image/*"
                                class="block w-full text-xs text-zinc-500 file:mr-2 file:py-1 file:px-2.5 file:rounded file:border-0 file:bg-zinc-100 file:font-semibold" />
                            @if ($primary_logo)
                                <img src="{{ $primary_logo->temporaryUrl() }}" alt="Preview" class="h-12 object-contain rounded bg-white p-1 border border-zinc-200" />
                            @elseif ($existing_primary_logo_path)
                                <img src="{{ \Illuminate\Support\Facades\Storage::url($existing_primary_logo_path) }}" alt="Current Primary Logo" class="h-12 object-contain rounded bg-white p-1 border border-zinc-200" />
                            @endif
                        @endif
                        <flux:error name="primary_logo" />
                    </div>

                    {{-- 2. Back Cover Center Crest (Required for double-panel) --}}
                    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-3.5 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-zinc-900 dark:text-white">{{ __('Back Cover Crest') }}</span>
                            <flux:badge size="sm" color="rose">{{ $paper_size === 'a4_portrait_front' ? __('Front Only') : __('Required') }}</flux:badge>
                        </div>

                        <flux:select wire:model.live="back_crest_source" size="sm">
                            <option value="primary">{{ __('Use Front / Institution Logo') }}</option>
                            <option value="custom">{{ __('Upload Custom Back Crest') }}</option>
                        </flux:select>

                        @if ($back_crest_source === 'primary')
                            @php
                                $effectiveCrestUrl = $primary_logo
                                    ? $primary_logo->temporaryUrl()
                                    : ($primary_logo_source === 'custom' && $existing_primary_logo_path
                                        ? \Illuminate\Support\Facades\Storage::url($existing_primary_logo_path)
                                        : ($selectedModalInstitution?->logo_path ? \Illuminate\Support\Facades\Storage::url($selectedModalInstitution->logo_path) : null));
                            @endphp
                            @if ($effectiveCrestUrl)
                                <div class="flex items-center gap-2.5 rounded-lg bg-zinc-50 dark:bg-zinc-900 p-2">
                                    <img src="{{ $effectiveCrestUrl }}" alt="Back Crest"
                                        class="size-10 object-contain rounded bg-white p-0.5 border border-zinc-200" />
                                    <span class="text-[11px] text-zinc-600 dark:text-zinc-400">{{ __('Automatically tinted in ink color on back cover.') }}</span>
                                </div>
                            @else
                                <div class="text-[11px] text-zinc-500">{{ __('Follows the Front Left Logo.') }}</div>
                            @endif
                        @else
                            <input type="file" wire:model="back_crest" accept="image/*"
                                class="block w-full text-xs text-zinc-500 file:mr-2 file:py-1 file:px-2.5 file:rounded file:border-0 file:bg-zinc-100 file:font-semibold" />
                            @if ($back_crest)
                                <img src="{{ $back_crest->temporaryUrl() }}" alt="Preview" class="h-12 object-contain rounded bg-white p-1 border border-zinc-200" />
                            @elseif ($existing_back_crest_path)
                                <img src="{{ \Illuminate\Support\Facades\Storage::url($existing_back_crest_path) }}" alt="Current Back Crest" class="h-12 object-contain rounded bg-white p-1 border border-zinc-200" />
                            @endif
                        @endif
                        <flux:error name="back_crest" />
                    </div>

                    {{-- 3. Secondary / Affiliate Logo (Top-Right, Optional, stays Black/Monochrome) --}}
                    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-3.5 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-zinc-900 dark:text-white">{{ __('Front Right Logo') }}</span>
                            <flux:badge size="sm" color="zinc">{{ __('Optional') }}</flux:badge>
                        </div>

                        <input type="file" wire:model="secondary_logo" accept="image/*"
                            class="block w-full text-xs text-zinc-500 file:mr-2 file:py-1 file:px-2.5 file:rounded file:border-0 file:bg-zinc-100 file:font-semibold" />

                        @if ($secondary_logo)
                            <img src="{{ $secondary_logo->temporaryUrl() }}" alt="Affiliate Logo" class="h-12 object-contain rounded bg-white p-1 border border-zinc-200" />
                        @elseif ($existing_secondary_logo_path)
                            <div class="flex items-center justify-between gap-2 rounded-lg bg-zinc-50 dark:bg-zinc-900 p-2">
                                <img src="{{ \Illuminate\Support\Facades\Storage::url($existing_secondary_logo_path) }}" alt="Affiliate Logo"
                                    class="size-10 object-contain rounded bg-white p-0.5 border border-zinc-200" />
                                <flux:button type="button" size="xs" variant="ghost" wire:click="removeSecondaryLogo">{{ __('Remove') }}</flux:button>
                            </div>
                        @else
                            <p class="text-[11px] text-zinc-500">{{ __('Optional affiliate / partner emblem printed in black on the top-right.') }}</p>
                        @endif
                        <flux:error name="secondary_logo" />
                    </div>
                </div>
            </div>

            {{-- Serials & Cover Options --}}
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                <flux:input wire:model="serial_prefix" :label="__('Serial Prefix (Optional)')" placeholder="ENG-2026-" class="col-span-2 sm:col-span-1" />
                <flux:input type="number" wire:model="serial_padding" :label="__('Zero Padding')" min="3" max="8" />
                <flux:input type="number" wire:model="next_serial_number" :label="__('Next Serial #')" min="1" />
                <flux:input type="number" wire:model="examiner_rows" :label="__('Examiner Rows')" min="10" max="32" />
                <flux:input type="number" wire:model="question_boxes" :label="__('Question Boxes')" min="6" max="16" />
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-center">
                <flux:select wire:model="department_field_source" :label="__('Department Line Source')">
                    <option value="program">{{ __('Student Program Name') }}</option>
                    <option value="department">{{ __('Student Department Name') }}</option>
                </flux:select>

                <flux:checkbox wire:model="show_candidate_name" :label="__('Print Candidate Full Name')"
                    description="{{ __('Off keeps marking anonymous by Adm. No.') }}" />

                <flux:checkbox wire:model="is_active" :label="__('Active Template')"
                    description="{{ __('Available in booklet batch generator.') }}" />
            </div>

            <flux:textarea wire:model="instructions_text" rows="5" :label="__('Instructions to Candidates (1 rule per line)')" />

            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" class="w-full sm:w-auto justify-center">{{ $editingId ? __('Save Changes') : __('Create Template') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Live Scaled Preview Modal --}}
    <flux:modal wire:model="showPreviewModal" class="w-full max-w-6xl">
        @if ($previewTemplate)
            @php
                $sampleItem = new \App\Models\BookletItem([
                    'serial_number' => $previewTemplate->formatSerial($previewTemplate->next_serial_number),
                    'admission_number' => 'ADM/2026/00142',
                    'candidate_name' => 'Amina Bello',
                    'department_name' => $previewTemplate->program?->name ?? 'Computer Science',
                    'exam_code' => $previewTemplate->badge_code.' 101',
                    'paper' => 'Paper I',
                    'level_set' => '100L (2026/2027)',
                    'course_title' => 'Introduction to '.$previewTemplate->badge_code,
                    'exam_date' => now()->format('d M, Y'),
                    'exam_time' => '09:00 AM',
                ]);
            @endphp
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <div class="min-w-0">
                        <flux:heading size="lg">{{ __('Template Cover Preview') }} &bull; {{ $previewTemplate->name }}</flux:heading>
                        <flux:subheading>{{ \App\Models\BookletTemplate::PAPER_SIZES[$previewTemplate->paper_size] ?? $previewTemplate->paper_size }}</flux:subheading>
                    </div>
                </div>

                <div class="overflow-x-auto rounded-xl bg-zinc-100 dark:bg-zinc-950 p-2 sm:p-4">
                    <div class="mx-auto w-fit" style="zoom: {{ $previewTemplate->paper_size === 'a3_landscape' ? '0.45' : '0.62' }};">
                        <x-booklets.cover-sheet :template="$previewTemplate" :item="$sampleItem" :preview="true" uid="tpl-preview" />
                    </div>
                </div>

                <div class="flex justify-end">
                    <flux:modal.close>
                        <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Close') }}</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Delete Confirmation Modal --}}
    <flux:modal wire:model="showDeleteModal" class="w-full max-w-sm">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Delete Booklet Template') }}</flux:heading>
                <flux:subheading>{{ __('Are you sure? Only templates without generated booklet batches can be removed.') }}</flux:subheading>
            </div>
            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="executeDelete" class="w-full sm:w-auto justify-center">{{ __('Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
