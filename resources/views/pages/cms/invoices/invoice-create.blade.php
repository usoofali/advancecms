<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\InstitutionBankAccount;
use App\Models\Invoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Manage Invoice')] class extends Component
{
    public ?Invoice $invoice = null;

    /** @var int|string|null */
    public $institution_id = null;

    public string $title = '';
    public $academic_session_id;
    public string $category = Invoice::CATEGORY_GENERAL;
    public $semester_id;
    public string $due_date = '';
    public $department_id;
    public $program_id;
    public string $level = '';
    
    public bool $is_required_for_results = false;
    public bool $is_required_for_exams = false;
    public bool $is_required_for_registration = false;
    public bool $is_required_for_course_form = false;
    public bool $is_required_for_placements = false;
    public bool $is_required_for_projects = false;

    public int $required_percent_for_results = 100;
    public int $required_percent_for_exams = 100;
    public int $required_percent_for_registration = 100;
    public int $required_percent_for_course_form = 100;
    public int $required_percent_for_placements = 100;
    public int $required_percent_for_projects = 100;

    /** @var int|string|null */
    public $institution_bank_account_id = null;

    public string $account_name = '';
    public string $account_number = '';
    public string $bank_name = '';

    public array $items = [['item_name' => '', 'amount' => '']];
    public array $scopedDepartmentIds = [];

    public function mount(?Invoice $invoice = null): void
    {
        if ($invoice && $invoice->exists) {
            $this->invoice = $invoice;
            $this->institution_id = (int) $invoice->institution_id;
            $this->title = $invoice->title;
            $this->academic_session_id = $invoice->academic_session_id;
            $this->due_date = $invoice->due_date->format('Y-m-d');
            $this->department_id = $invoice->department_id;
            $this->program_id = $invoice->program_id;
            $this->level = $invoice->level ?? '';
            $this->is_required_for_results = (bool) $invoice->is_required_for_results;
            $this->is_required_for_exams = (bool) $invoice->is_required_for_exams;
            $this->is_required_for_registration = (bool) $invoice->is_required_for_registration;
            $this->is_required_for_course_form = (bool) $invoice->is_required_for_course_form;
            $this->is_required_for_placements = (bool) $invoice->is_required_for_placements;
            $this->is_required_for_projects = (bool) $invoice->is_required_for_projects;
            $this->required_percent_for_results = (int) ($invoice->required_percent_for_results ?? 100);
            $this->required_percent_for_exams = (int) ($invoice->required_percent_for_exams ?? 100);
            $this->required_percent_for_registration = (int) ($invoice->required_percent_for_registration ?? 100);
            $this->required_percent_for_course_form = (int) ($invoice->required_percent_for_course_form ?? 100);
            $this->required_percent_for_placements = (int) ($invoice->required_percent_for_placements ?? 100);
            $this->required_percent_for_projects = (int) ($invoice->required_percent_for_projects ?? 100);
            $this->category = $invoice->category ?? Invoice::CATEGORY_GENERAL;
            $this->semester_id = $invoice->semester_id;
            $this->institution_bank_account_id = $invoice->institution_bank_account_id;
            $this->account_name = $invoice->resolvedAccountName() ?? '';
            $this->account_number = $invoice->resolvedAccountNumber() ?? '';
            $this->bank_name = $invoice->resolvedBankName() ?? '';
            $this->items = $invoice->items->count() > 0 ? $invoice->items->map(fn ($item) => [
                'item_name' => $item->item_name,
                'amount' => $item->amount,
            ])->toArray() : [['item_name' => 'General Fee', 'amount' => $invoice->total_amount ?: 1000]];
        } else {
            $this->academic_session_id = AcademicSession::first()?->id;
            $this->due_date = now()->addMonth()->format('Y-m-d');
            $user = Auth::user();
            if (! $user->hasRole('Super Admin') && $user->institution_id) {
                $this->applyDefaultBankAccount((int) $user->institution_id);
            }
        }

        $user = Auth::user();

        // 1. Check polymorphic scoped roles
        $scopedDeptIds = array_unique(array_merge(
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Accountant', Department::class)
        ));

        if (!empty($scopedDeptIds)) {
            $this->scopedDepartmentIds = $scopedDeptIds;
            if (!$this->department_id && count($scopedDeptIds) === 1) {
                $this->department_id = $scopedDeptIds[0];
            }
        } else {
            // 2. Fallback: Legacy HOD check
            $staff = \App\Models\Staff::where('email', $user->email)->first();
            if ($staff) {
                $deptIds = Department::where('hod_id', $staff->id)->pluck('id')->toArray();
                if (!empty($deptIds)) {
                    $this->scopedDepartmentIds = $deptIds;
                    if (!$this->department_id && count($deptIds) === 1) {
                        $this->department_id = $deptIds[0];
                    }
                }
            }
        }
    }

    public function effectiveInstitutionId(): ?int
    {
        if ($this->invoice?->exists) {
            return (int) $this->invoice->institution_id;
        }

        $user = Auth::user();

        if ($user->hasRole('Super Admin')) {
            return $this->institution_id !== null && $this->institution_id !== ''
                ? (int) $this->institution_id
                : null;
        }

        return $user->institution_id ? (int) $user->institution_id : null;
    }

    public function updatedInstitutionId(): void
    {
        if (! Auth::user()->hasRole('Super Admin') || $this->invoice?->exists) {
            return;
        }

        $this->department_id = null;
        $this->program_id = null;
        $this->semester_id = null;
        $this->institution_bank_account_id = null;
        $this->bank_name = '';
        $this->account_name = '';
        $this->account_number = '';

        if ($this->institution_id) {
            $this->applyDefaultBankAccount((int) $this->institution_id);
        }
    }

    public function updatedInstitutionBankAccountId(): void
    {
        $effectiveInstitutionId = $this->effectiveInstitutionId();

        if (! $this->institution_bank_account_id || ! $effectiveInstitutionId) {
            $this->bank_name = '';
            $this->account_name = '';
            $this->account_number = '';

            return;
        }

        $account = InstitutionBankAccount::query()
            ->where('institution_id', $effectiveInstitutionId)
            ->find($this->institution_bank_account_id);

        if ($account) {
            $this->bank_name = $account->bank_name;
            $this->account_name = $account->account_name;
            $this->account_number = $account->account_number;
        }
    }

    private function applyDefaultBankAccount(int $institutionId): void
    {
        $defaultAccount = InstitutionBankAccount::query()
            ->where('institution_id', $institutionId)
            ->active()
            ->where('is_default', true)
            ->first();

        if ($defaultAccount) {
            $this->institution_bank_account_id = $defaultAccount->id;
            $this->bank_name = $defaultAccount->bank_name;
            $this->account_name = $defaultAccount->account_name;
            $this->account_number = $defaultAccount->account_number;
        }
    }

    public function updatedAcademicSessionId(): void
    {
        $this->semester_id = null;
    }

    public function addItem()
    {
        $this->items[] = ['item_name' => '', 'amount' => ''];
    }

    public function removeItem($index)
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function save($status = 'draft')
    {
        $user = Auth::user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        $isEditing = (bool) $this->invoice?->exists;

        if ($isSuperAdmin && ! $isEditing) {
            $this->validate([
                'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            ]);
        }

        $effectiveInstitutionId = $isEditing
            ? (int) $this->invoice->institution_id
            : ($isSuperAdmin
                ? (int) $this->institution_id
                : ($user->institution_id !== null ? (int) $user->institution_id : null));

        $this->validate([
            'title' => 'required|string|max:255',
            'academic_session_id' => 'required|exists:academic_sessions,id',
            'due_date' => 'required|date',
            'department_id' => [
                'required',
                Rule::exists('departments', 'id')->where(
                    fn ($q) => $q->where('institution_id', $effectiveInstitutionId)
                ),
                !empty($this->scopedDepartmentIds) ? Rule::in($this->scopedDepartmentIds) : null,
            ],
            'program_id' => [
                'nullable',
                Rule::exists('programs', 'id')->where(
                    fn ($q) => $q->where('department_id', $this->department_id)
                ),
            ],
            'level' => ['nullable', Rule::in(['', '100', '200', '300', '400'])],
            'category' => 'required|string',
            'is_required_for_results' => 'boolean',
            'is_required_for_exams' => 'boolean',
            'is_required_for_registration' => 'boolean',
            'is_required_for_course_form' => 'boolean',
            'is_required_for_projects' => 'boolean',
            'required_percent_for_results' => 'nullable|integer|min:0|max:100',
            'required_percent_for_exams' => 'nullable|integer|min:0|max:100',
            'required_percent_for_registration' => 'nullable|integer|min:0|max:100',
            'required_percent_for_course_form' => 'nullable|integer|min:0|max:100',
            'required_percent_for_projects' => 'nullable|integer|min:0|max:100',
            'semester_id' => 'required_if:category,'.Invoice::CATEGORY_EXAM.','.Invoice::CATEGORY_RESULT.'|nullable|exists:semesters,id',
            'institution_bank_account_id' => [
                'nullable',
                Rule::exists('institution_bank_accounts', 'id')->where(
                    fn ($q) => $q->where('institution_id', $effectiveInstitutionId)
                ),
            ],
            'account_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|string|max:30',
            'bank_name' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.item_name' => 'required|string|max:255',
            'items.*.amount' => 'required|numeric|min:0',
        ], [
            'semester_id.required_if' => 'A semester must be selected for Examination and Result Checking fees.',
        ]);

        // Determine target_type for database compatibility
        $targetType = 'dept';
        if ($this->program_id) {
            $targetType = 'program';
        } elseif ($this->level) {
            $targetType = 'level';
        }

        if ($status === 'published' && $this->category !== Invoice::CATEGORY_GENERAL) {
            $conflictQuery = Invoice::where('category', $this->category)
                ->where('institution_id', $effectiveInstitutionId)
                ->where('academic_session_id', $this->academic_session_id)
                ->where('semester_id', $this->semester_id)
                ->where('target_type', $targetType)
                ->where('status', 'published')
                ->when($this->invoice, fn ($q) => $q->where('id', '!=', $this->invoice->id))
                ->where(function ($q) {
                    $q->where('department_id', $this->department_id)
                        ->where('program_id', $this->program_id)
                        ->where('level', $this->level ?: null);
                });

            if ($conflictQuery->exists()) {
                $this->addError('category', 'A published invoice for this category and target scope already exists.');
                return;
            }
        }

        $selectedBankAccount = $this->institution_bank_account_id
            ? InstitutionBankAccount::query()
                ->where('institution_id', $effectiveInstitutionId)
                ->find($this->institution_bank_account_id)
            : null;

        $data = [
            'institution_id' => $effectiveInstitutionId,
            'title' => $this->title,
            'academic_session_id' => $this->academic_session_id,
            'due_date' => $this->due_date,
            'target_type' => $targetType,
            'department_id' => $this->department_id,
            'program_id' => $this->program_id ?: null,
            'level' => $this->level ?: null,
            'is_required_for_results' => $this->is_required_for_results,
            'is_required_for_exams' => $this->is_required_for_exams,
            'is_required_for_registration' => $this->is_required_for_registration,
            'is_required_for_course_form' => $this->is_required_for_course_form,
            'is_required_for_placements' => $this->is_required_for_placements,
            'is_required_for_projects' => $this->is_required_for_projects,
            'required_percent_for_results' => (int) ($this->required_percent_for_results ?? 100),
            'required_percent_for_exams' => (int) ($this->required_percent_for_exams ?? 100),
            'required_percent_for_registration' => (int) ($this->required_percent_for_registration ?? 100),
            'required_percent_for_course_form' => (int) ($this->required_percent_for_course_form ?? 100),
            'required_percent_for_placements' => (int) ($this->required_percent_for_placements ?? 100),
            'required_percent_for_projects' => (int) ($this->required_percent_for_projects ?? 100),
            'category' => $this->category,
            'semester_id' => $this->semester_id ?: null,
            'institution_bank_account_id' => $selectedBankAccount?->id,
            'account_name' => $selectedBankAccount ? $selectedBankAccount->account_name : ($this->account_name ?: null),
            'account_number' => $selectedBankAccount ? $selectedBankAccount->account_number : ($this->account_number ?: null),
            'bank_name' => $selectedBankAccount ? $selectedBankAccount->bank_name : ($this->bank_name ?: null),
            'status' => $status,
        ];

        if ($this->invoice) {
            $this->invoice->update($data);
            $invoice = $this->invoice;
            $invoice->items()->delete();
        } else {
            $data['created_by'] = Auth::id();
            $invoice = Invoice::create($data);
        }

        foreach ($this->items as $item) {
            $invoice->items()->create($item);
        }

        session()->flash('success', 'Invoice '.($this->invoice ? 'updated' : 'created').' successfully.');

        return $this->redirectRoute('cms.invoices.index', navigate: true);
    }
};
?>

<div class="max-w-4xl space-y-8">
    <div class="flex items-center justify-between">
        <div>
            <flux:heading size="xl">{{ $invoice ? 'Edit Invoice' : 'Create New Invoice' }}</flux:heading>
            <flux:subheading>{{ $invoice ? 'Update invoice details and fee items.' : 'Define fee items and set target
                groups.' }}</flux:subheading>
        </div>
    </div>

    <form class="space-y-8">
        <flux:card class="space-y-6">
            @if(auth()->user()->hasRole('Super Admin'))
                @if($invoice)
                    <flux:field>
                        <flux:label>{{ __('Institution') }}</flux:label>
                        <flux:text class="text-zinc-900 dark:text-zinc-100">{{ $invoice->institution?->name ?? '—' }}</flux:text>
                    </flux:field>
                @else
                    <flux:field>
                        <flux:label>{{ __('Institution') }}</flux:label>
                        <flux:select wire:model.live="institution_id" :placeholder="__('Select Institution')" required>
                            <flux:select.option value="">{{ __('Select Institution') }}</flux:select.option>
                            @foreach(Institution::query()->where('status', 'active')->orderBy('name')->get() as $institution)
                                <flux:select.option :value="$institution->id">{{ $institution->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="institution_id" />
                    </flux:field>
                @endif
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Basic Info -->
                <flux:field>
                    <flux:label>Invoice Title</flux:label>
                    <flux:input wire:model="title" placeholder="e.g. ND1 Registration Fees" />
                    <flux:error name="title" />
                </flux:field>

                <flux:field>
                    <flux:label>Academic Session</flux:label>
                    <flux:select wire:model.live="academic_session_id" required>
                        @foreach(\App\Models\AcademicSession::all() as $session)
                        <flux:select.option :value="$session->id">{{ $session->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="academic_session_id" />
                </flux:field>

                <flux:field>
                    <flux:label>Due Date</flux:label>
                    <flux:input type="date" wire:model="due_date" />
                    <flux:error name="due_date" />
                </flux:field>

                <flux:field>
                    <flux:label>Invoice Category</flux:label>
                    <flux:select wire:model="category">
                        <flux:select.option value="{{ Invoice::CATEGORY_GENERAL }}">General Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_ADMISSION }}">Admission Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_EXAM }}">Examination Fee (Locks Exam Card)</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_RESULT }}">Result Checking Fee (Locks Results)</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_REGISTRATION }}">Registration Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_INDEXING }}">Indexing Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_PRACTICAL }}">Practical Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_PROJECT }}">Project Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_PLACEMENT }}">Placement / SIWES Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_REFRESHMENT }}">Refreshment Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_NATIONAL }}">National Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_INDUCTION }}">Induction Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_CERTIFICATE }}">Certificate Fee</flux:select.option>
                        <flux:select.option value="{{ Invoice::CATEGORY_DEPARTMENTAL }}">Departmental Fee</flux:select.option>
                    </flux:select>
                    <flux:error name="category" />
                </flux:field>

                <flux:field>
                    <flux:label>Semester (Optional)</flux:label>
                    <flux:select wire:model="semester_id" :disabled="!$academic_session_id" :placeholder="__('Select Semester')">
                        <flux:select.option value="">{{ __('All Semesters') }}</flux:select.option>
                        @if ($academic_session_id)
                            @foreach(\App\Models\Semester::where('academic_session_id', $academic_session_id)->get() as $semester)
                            <flux:select.option :value="$semester->id">{{ $semester->name }}</flux:select.option>
                            @endforeach
                        @endif
                    </flux:select>
                    <flux:error name="semester_id" />
                </flux:field>
            </div>

            <!-- Restriction Flags & Allowable Percentages -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4 border-t border-zinc-100 dark:border-zinc-800">
                <!-- Result Checking Restriction -->
                <div class="p-4 rounded-2xl bg-zinc-50 dark:bg-zinc-900/60 border border-zinc-200/80 dark:border-zinc-800 space-y-3">
                    <flux:switch wire:model.live="is_required_for_results" label="{{ __('Required for Result Checking') }}" description="{{ __('Students must pay this invoice before viewing their results.') }}" />
                    
                    @if($is_required_for_results)
                        <div class="pt-2">
                            <div
                                class="vue-percent-slider-app"
                                data-value="{{ $required_percent_for_results }}"
                                data-label="Result Checking"
                                data-description="Minimum payment threshold to unlock result checking."
                                data-name="required_percent_for_results"
                            >
                                <div class="space-y-2 p-3 bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800">
                                    <div class="flex justify-between text-xs font-semibold">
                                        <span>Result Checking Threshold:</span>
                                        <span class="font-mono text-blue-600 dark:text-blue-400 font-bold">{{ $required_percent_for_results }}%</span>
                                    </div>
                                    <input
                                        type="range"
                                        min="0"
                                        max="100"
                                        step="1"
                                        wire:model.live="required_percent_for_results"
                                        class="w-full h-2 bg-zinc-200 dark:bg-zinc-700 rounded-lg appearance-none cursor-pointer accent-blue-600"
                                    />
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Exam Card Restriction -->
                <div class="p-4 rounded-2xl bg-zinc-50 dark:bg-zinc-900/60 border border-zinc-200/80 dark:border-zinc-800 space-y-3">
                    <flux:switch wire:model.live="is_required_for_exams" label="{{ __('Required for Exam Card') }}" description="{{ __('Students must pay this invoice before downloading their exam card.') }}" />
                    
                    @if($is_required_for_exams)
                        <div class="pt-2">
                            <div
                                class="vue-percent-slider-app"
                                data-value="{{ $required_percent_for_exams }}"
                                data-label="Exam Card"
                                data-description="Minimum payment threshold to download exam card."
                                data-name="required_percent_for_exams"
                            >
                                <div class="space-y-2 p-3 bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800">
                                    <div class="flex justify-between text-xs font-semibold">
                                        <span>Exam Card Threshold:</span>
                                        <span class="font-mono text-blue-600 dark:text-blue-400 font-bold">{{ $required_percent_for_exams }}%</span>
                                    </div>
                                    <input
                                        type="range"
                                        min="0"
                                        max="100"
                                        step="1"
                                        wire:model.live="required_percent_for_exams"
                                        class="w-full h-2 bg-zinc-200 dark:bg-zinc-700 rounded-lg appearance-none cursor-pointer accent-blue-600"
                                    />
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Registration Restriction -->
                <div class="p-4 rounded-2xl bg-zinc-50 dark:bg-zinc-900/60 border border-zinc-200/80 dark:border-zinc-800 space-y-3">
                    <flux:switch wire:model.live="is_required_for_registration" label="{{ __('Required for Registration') }}" description="{{ __('Students must pay this invoice before registering for courses.') }}" />
                    
                    @if($is_required_for_registration)
                        <div class="pt-2">
                            <div
                                class="vue-percent-slider-app"
                                data-value="{{ $required_percent_for_registration }}"
                                data-label="Course Registration"
                                data-description="Minimum payment threshold to allow course registration."
                                data-name="required_percent_for_registration"
                            >
                                <div class="space-y-2 p-3 bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800">
                                    <div class="flex justify-between text-xs font-semibold">
                                        <span>Registration Threshold:</span>
                                        <span class="font-mono text-blue-600 dark:text-blue-400 font-bold">{{ $required_percent_for_registration }}%</span>
                                    </div>
                                    <input
                                        type="range"
                                        min="0"
                                        max="100"
                                        step="1"
                                        wire:model.live="required_percent_for_registration"
                                        class="w-full h-2 bg-zinc-200 dark:bg-zinc-700 rounded-lg appearance-none cursor-pointer accent-blue-600"
                                    />
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Course Form Restriction -->
                <div class="p-4 rounded-2xl bg-zinc-50 dark:bg-zinc-900/60 border border-zinc-200/80 dark:border-zinc-800 space-y-3">
                    <flux:switch wire:model.live="is_required_for_course_form" label="{{ __('Required for Course Form') }}" description="{{ __('Students must pay this invoice before viewing or printing course form.') }}" />
                    
                    @if($is_required_for_course_form)
                        <div class="pt-2">
                            <div
                                class="vue-percent-slider-app"
                                data-value="{{ $required_percent_for_course_form }}"
                                data-label="Course Form"
                                data-description="Minimum payment threshold to view or print course form."
                                data-name="required_percent_for_course_form"
                            >
                                <div class="space-y-2 p-3 bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800">
                                    <div class="flex justify-between text-xs font-semibold">
                                        <span>Course Form Threshold:</span>
                                        <span class="font-mono text-blue-600 dark:text-blue-400 font-bold">{{ $required_percent_for_course_form }}%</span>
                                    </div>
                                    <input
                                        type="range"
                                        min="0"
                                        max="100"
                                        step="1"
                                        wire:model.live="required_percent_for_course_form"
                                        class="w-full h-2 bg-zinc-200 dark:bg-zinc-700 rounded-lg appearance-none cursor-pointer accent-blue-600"
                                    />
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Placements Restriction -->
                <div class="p-4 rounded-2xl bg-zinc-50 dark:bg-zinc-900/60 border border-zinc-200/80 dark:border-zinc-800 space-y-3">
                    <flux:switch wire:model.live="is_required_for_placements" label="{{ __('Required for Placements') }}" description="{{ __('Students must pay this invoice before choosing place of posting, downloading letters, or uploading acceptance.') }}" />
                    
                    @if($is_required_for_placements)
                        <div class="pt-2">
                            <div
                                class="vue-percent-slider-app"
                                data-value="{{ $required_percent_for_placements }}"
                                data-label="Placements"
                                data-description="Minimum payment threshold to access placement services."
                                data-name="required_percent_for_placements"
                            >
                                <div class="space-y-2 p-3 bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800">
                                    <div class="flex justify-between text-xs font-semibold">
                                        <span>Placement Threshold:</span>
                                        <span class="font-mono text-blue-600 dark:text-blue-400 font-bold">{{ $required_percent_for_placements }}%</span>
                                    </div>
                                    <input
                                        type="range"
                                        min="0"
                                        max="100"
                                        step="1"
                                        wire:model.live="required_percent_for_placements"
                                        class="w-full h-2 bg-zinc-200 dark:bg-zinc-700 rounded-lg appearance-none cursor-pointer accent-blue-600"
                                    />
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Projects Restriction -->
                <div class="p-4 rounded-2xl bg-zinc-50 dark:bg-zinc-900/60 border border-zinc-200/80 dark:border-zinc-800 space-y-3">
                    <flux:switch wire:model.live="is_required_for_projects" label="{{ __('Required for Projects') }}" description="{{ __('Students must pay this invoice before registering for project sessions, submitting topics, or uploading chapters.') }}" />
                    
                    @if($is_required_for_projects)
                        <div class="pt-2">
                            <div
                                class="vue-percent-slider-app"
                                data-value="{{ $required_percent_for_projects }}"
                                data-label="Projects"
                                data-description="Minimum payment threshold to access final year project workspace."
                                data-name="required_percent_for_projects"
                            >
                                <div class="space-y-2 p-3 bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800">
                                    <div class="flex justify-between text-xs font-semibold">
                                        <span>Project Threshold:</span>
                                        <span class="font-mono text-blue-600 dark:text-blue-400 font-bold">{{ $required_percent_for_projects }}%</span>
                                    </div>
                                    <input
                                        type="range"
                                        min="0"
                                        max="100"
                                        step="1"
                                        wire:model.live="required_percent_for_projects"
                                        class="w-full h-2 bg-zinc-200 dark:bg-zinc-700 rounded-lg appearance-none cursor-pointer accent-blue-600"
                                    />
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Bank Account Selection -->
            @php
                $bankAccountInstId = $this->effectiveInstitutionId();
                $availableBankAccounts = $bankAccountInstId
                    ? InstitutionBankAccount::query()
                        ->where('institution_id', $bankAccountInstId)
                        ->where(function ($q) {
                            $q->where('is_active', true)
                                ->when($this->institution_bank_account_id, fn ($sq, $id) => $sq->orWhere('id', $id));
                        })
                        ->orderByDesc('is_default')
                        ->orderBy('bank_name')
                        ->get()
                    : collect();
                $selectedAccountPreview = $this->institution_bank_account_id
                    ? $availableBankAccounts->firstWhere('id', (int) $this->institution_bank_account_id)
                    : null;
            @endphp
            <div class="space-y-4 pt-4 border-t border-zinc-100 dark:border-zinc-800">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <flux:heading size="sm">{{ __('Bank Account for Payment') }}</flux:heading>
                        <flux:subheading class="text-xs">{{ __('Select a saved institution bank account to display on invoices and receipts.') }}</flux:subheading>
                    </div>
                    @can('bank_accounts.manage')
                        <flux:button size="xs" variant="ghost" icon="building-library" :href="route('cms.invoices.bank-accounts')" wire:navigate class="w-full sm:w-auto justify-center">
                            {{ __('Manage Bank Accounts') }}
                        </flux:button>
                    @endcan
                </div>

                <flux:field>
                    <flux:label>{{ __('Bank Account') }}</flux:label>
                    <flux:select
                        wire:key="bank-account-select-{{ $bankAccountInstId }}"
                        wire:model.live="institution_bank_account_id"
                        :placeholder="__('Select Bank Account (Optional)')"
                        :disabled="! $bankAccountInstId"
                    >
                        <flux:select.option value="">{{ __('No Bank Account Selected') }}</flux:select.option>
                        @foreach ($availableBankAccounts as $account)
                            <flux:select.option :value="$account->id">
                                {{ $account->display_label }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="institution_bank_account_id" />
                </flux:field>

                @if ($selectedAccountPreview)
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-900/50 p-3.5 text-sm">
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-zinc-500">{{ __('Bank Name') }}</div>
                            <div class="font-semibold text-zinc-900 dark:text-zinc-100 mt-0.5 break-words">{{ $selectedAccountPreview->bank_name }}</div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-zinc-500">{{ __('Account Name') }}</div>
                            <div class="font-semibold text-zinc-900 dark:text-zinc-100 mt-0.5 break-words">{{ $selectedAccountPreview->account_name }}</div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-zinc-500">{{ __('Account Number') }}</div>
                            <div class="font-mono font-bold text-zinc-900 dark:text-zinc-100 mt-0.5 break-all">{{ $selectedAccountPreview->account_number }}</div>
                        </div>
                    </div>
                @elseif ($bank_name || $account_name || $account_number)
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 rounded-lg border border-amber-200 dark:border-amber-900/60 bg-amber-50/50 dark:bg-amber-950/20 p-3.5 text-sm">
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">{{ __('Saved Bank Name') }}</div>
                            <div class="font-semibold text-zinc-900 dark:text-zinc-100 mt-0.5 break-words">{{ $bank_name ?: '—' }}</div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">{{ __('Saved Account Name') }}</div>
                            <div class="font-semibold text-zinc-900 dark:text-zinc-100 mt-0.5 break-words">{{ $account_name ?: '—' }}</div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">{{ __('Saved Account Number') }}</div>
                            <div class="font-mono font-bold text-zinc-900 dark:text-zinc-100 mt-0.5 break-all">{{ $account_number ?: '—' }}</div>
                        </div>
                    </div>
                @elseif ($bankAccountInstId && $availableBankAccounts->isEmpty())
                    <flux:callout variant="secondary" icon="information-circle">
                        <flux:callout.text>
                            {{ __('No bank accounts have been added for this institution yet.') }}
                            @can('bank_accounts.manage')
                                <a href="{{ route('cms.invoices.bank-accounts') }}" wire:navigate class="underline font-medium">
                                    {{ __('Add a bank account') }}
                                </a>
                            @endcan
                        </flux:callout.text>
                    </flux:callout>
                @endif
            </div>

            <!-- Targeting Hierarchy -->
            @php
                $effectiveInstitutionId = $this->effectiveInstitutionId();
                $departmentSelectDisabled = auth()->user()->hasRole('Super Admin') && ! $invoice && ! $effectiveInstitutionId;
                $departmentsForInstitution = $effectiveInstitutionId
                    ? Department::query()->where('institution_id', $effectiveInstitutionId)
                        ->when(!empty($this->scopedDepartmentIds), fn($q) => $q->whereIn('id', $this->scopedDepartmentIds))
                        ->orderBy('name')->get()
                    : collect();
            @endphp
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 pt-4 border-t border-zinc-100 dark:border-zinc-800">
                <flux:field>
                    <flux:label>Department</flux:label>
                    <flux:select wire:model.live="department_id" :placeholder="__('Select Department')" :disabled="$departmentSelectDisabled" required>
                        @foreach($departmentsForInstitution as $dept)
                        <flux:select.option :value="$dept->id">{{ $dept->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="department_id" />
                </flux:field>

                <flux:field>
                    <flux:label>Program (Optional)</flux:label>
                    <flux:select wire:model="program_id" :placeholder="__('All Programs')" :disabled="!$department_id">
                        @if ($department_id)
                        @foreach(\App\Models\Program::where('department_id', $department_id)->get() as $prog)
                        <flux:select.option :value="$prog->id">{{ $prog->name }}</flux:select.option>
                        @endforeach
                        @endif
                    </flux:select>
                    <flux:error name="program_id" />
                </flux:field>

                <flux:field>
                    <flux:label>Level (Optional)</flux:label>
                    <flux:select wire:model="level" :placeholder="__('All Levels')">
                        <flux:select.option value="">All Levels</flux:select.option>
                        <flux:select.option value="100">100 Level</flux:select.option>
                        <flux:select.option value="200">200 Level</flux:select.option>
                        <flux:select.option value="300">300 Level</flux:select.option>
                        <flux:select.option value="400">400 Level</flux:select.option>
                    </flux:select>
                    <flux:error name="level" />
                </flux:field>
            </div>
        </flux:card>

        <!-- Invoice Items -->
        <flux:card class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg">Invoice Items</flux:heading>
                <flux:button variant="subtle" icon="plus" size="sm" wire:click="addItem">Add Item</flux:button>
            </div>

            <div class="space-y-4">
                @foreach ($items as $index => $item)
                <div class="flex flex-col sm:flex-row sm:items-start gap-3 sm:gap-4 p-3 sm:p-0 rounded-xl sm:rounded-none border border-zinc-200/80 dark:border-zinc-800 sm:border-0 bg-zinc-50/50 dark:bg-zinc-900/40 sm:bg-transparent" wire:key="item-{{ $index }}">
                    <div class="w-full sm:flex-1 min-w-0">
                        <flux:input wire:model="items.{{ $index }}.item_name"
                            placeholder="Item Name (e.g. Tuition Fee)" />
                        <flux:error name="items.{{ $index }}.item_name" />
                    </div>
                    <div class="flex items-start gap-2 sm:contents">
                        <div class="flex-1 sm:flex-none sm:w-48 min-w-0">
                            <flux:input type="number" wire:model="items.{{ $index }}.amount" placeholder="Amount"
                                prefix="₦" />
                            <flux:error name="items.{{ $index }}.amount" />
                        </div>
                        <div class="pt-1 shrink-0">
                            <flux:button variant="danger" icon="trash" size="sm"
                                wire:click="removeItem({{ $index }})" :disabled="count($items) === 1" />
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </flux:card>

        <div class="flex flex-wrap items-center justify-end gap-3 sm:gap-4">
            <flux:button variant="ghost" href="{{ route('cms.invoices.index') }}">Cancel</flux:button>
            <flux:button variant="subtle" wire:click="save('draft')">{{ __('Save as Draft') }}</flux:button>
            <flux:button variant="primary" wire:click="save('published')">{{ __('Publish Invoice') }}</flux:button>
        </div>
    </form>
</div>