<?php

use App\Imports\BookletCandidatesImport;
use App\Models\AcademicSession;
use App\Models\BookletBatch;
use App\Models\BookletTemplate;
use App\Models\Course;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Program;
use App\Models\Semester;
use App\Services\BookletGenerationService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Layout('layouts.app')] #[Title('Examination Booklets')] class extends Component
{
    use WithFileUploads, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $filter_institution_id = '';

    #[Url]
    public string $filter_session_id = '';

    #[Url]
    public string $filter_template_id = '';

    #[Url]
    public string $template_id = '';

    public bool $showGeneratorModal = false;

    public bool $showEditModal = false;

    public bool $showDeleteModal = false;

    public ?int $editingBatchId = null;

    public string $edit_title = '';

    public string $edit_exam_code = '';

    public string $edit_paper = '';

    public string $edit_level_set = '';

    public string $edit_course_title = '';

    public string $edit_exam_date = '';

    public string $edit_exam_time = '';

    public bool $edit_sync_items = true;

    public ?int $deletingBatchId = null;

    // Generator state
    public string $gen_institution_id = '';

    public string $gen_template_id = '';

    public string $source_type = 'system'; // system | csv | blank

    public string $academic_session_id = '';

    public string $semester_id = '';

    public string $program_id = '';

    public string $level = '';

    public string $course_id = '';

    public string $invoice_id = '';

    public string $min_payment_percentage = '';

    public string $batch_title = '';

    public string $exam_code = '';

    public string $paper = '';

    public string $level_set = '';

    public string $course_title = '';

    public string $exam_date = '';

    public string $exam_time = '';

    public int $blank_quantity = 50;

    public $csvFile;

    /** @var array<int, string> */
    public array $csvFailures = [];

    /** @var array<int, array<string, mixed>> */
    public array $candidateRows = [];

    public bool $previewLoaded = false;

    public function mount(): void
    {
        Gate::authorize('booklets.view');
        $user = auth()->user();

        if (! $this->canSwitchInstitution() && $user->institution_id) {
            $this->gen_institution_id = (string) $user->institution_id;
        }

        if ($this->template_id !== '') {
            $tpl = BookletTemplate::find((int) $this->template_id);
            if ($tpl && ($this->canSwitchInstitution() || (int) $tpl->institution_id === (int) $user->institution_id)) {
                $this->gen_institution_id = (string) $tpl->institution_id;
                $this->gen_template_id = (string) $tpl->id;
                $this->openGenerator();
            }
        }
    }

    private function canSwitchInstitution(): bool
    {
        $user = auth()->user();

        return $user->hasRole('Super Admin') || ! $user->institution_id;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterInstitutionId(): void
    {
        $this->filter_template_id = '';
        $this->resetPage();
    }

    public function updatedFilterSessionId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterTemplateId(): void
    {
        $this->resetPage();
    }

    public function openGenerator(): void
    {
        Gate::authorize('booklets.generate');
        $user = auth()->user();

        if ($this->gen_institution_id === '') {
            $this->gen_institution_id = (string) ($this->filter_institution_id !== ''
                ? $this->filter_institution_id
                : ($user->institution_id ?: Institution::orderBy('name')->value('id') ?? ''));
        }

        if ($this->academic_session_id === '') {
            $activeSession = AcademicSession::where('status', 'active')->first();
            if ($activeSession) {
                $this->academic_session_id = (string) $activeSession->id;
                $activeSemester = Semester::where('academic_session_id', $activeSession->id)->first();
                if ($activeSemester) {
                    $this->semester_id = (string) $activeSemester->id;
                }
            }
        }

        $this->candidateRows = [];
        $this->csvFailures = [];
        $this->previewLoaded = false;
        $this->showGeneratorModal = true;
    }

    public function updatedGenInstitutionId(): void
    {
        $this->gen_template_id = '';
        $this->program_id = '';
        $this->course_id = '';
        $this->invoice_id = '';
        $this->candidateRows = [];
        $this->previewLoaded = false;
    }

    public function updatedAcademicSessionId(): void
    {
        $this->semester_id = '';
        $this->invoice_id = '';
        $this->candidateRows = [];
        $this->previewLoaded = false;
    }

    public function updatedSemesterId(): void
    {
        $this->invoice_id = '';
        $this->candidateRows = [];
        $this->previewLoaded = false;
    }

    public function updatedProgramId(mixed $value): void
    {
        $this->course_id = '';
        $this->invoice_id = '';
        $this->candidateRows = [];
        $this->previewLoaded = false;

        if ($value && $this->gen_template_id === '') {
            $matchingTpl = BookletTemplate::where('institution_id', (int) $this->gen_institution_id)
                ->where('program_id', (int) $value)
                ->where('is_active', true)
                ->first();
            if ($matchingTpl) {
                $this->gen_template_id = (string) $matchingTpl->id;
            }
        }
    }

    public function updatedLevel(): void
    {
        $this->course_id = '';
        $this->invoice_id = '';
        $this->candidateRows = [];
        $this->previewLoaded = false;
    }

    public function updatedCourseId(mixed $value): void
    {
        $this->invoice_id = '';
        $this->candidateRows = [];
        $this->previewLoaded = false;

        if ($value) {
            $course = Course::find((int) $value);
            if ($course) {
                $this->exam_code = $course->course_code;
                $this->course_title = $course->title;
                if ($this->batch_title === '') {
                    $this->batch_title = "{$course->course_code} Examination Booklets";
                }
            }
        }
    }

    public function updatedSourceType(): void
    {
        $this->candidateRows = [];
        $this->csvFailures = [];
        $this->previewLoaded = false;
    }

    public function loadSystemCandidates(BookletGenerationService $service): void
    {
        Gate::authorize('booklets.generate');

        $this->validate([
            'gen_institution_id' => 'required|exists:institutions,id',
            'gen_template_id' => 'required|exists:booklet_templates,id',
            'min_payment_percentage' => 'nullable|integer|min:0|max:100',
        ]);

        if (! $this->course_id && ! $this->program_id) {
            $this->addError('course_id', __('Please select a Course or Program to load candidates.'));

            return;
        }

        $template = BookletTemplate::findOrFail((int) $this->gen_template_id);
        $this->authorizeTemplateInstitution($template);

        $rows = $service->previewSystemCandidates(
            institutionId: (int) $this->gen_institution_id,
            template: $template,
            sessionId: $this->academic_session_id !== '' ? (int) $this->academic_session_id : null,
            semesterId: $this->semester_id !== '' ? (int) $this->semester_id : null,
            courseId: $this->course_id !== '' ? (int) $this->course_id : null,
            programId: $this->program_id !== '' ? (int) $this->program_id : null,
            level: $this->level !== '' ? (int) $this->level : null,
            invoiceId: $this->invoice_id !== '' ? (int) $this->invoice_id : null,
            minPaymentPercentage: $this->min_payment_percentage !== '' ? (int) $this->min_payment_percentage : null,
            defaults: [
                'exam_code' => $this->exam_code,
                'paper' => $this->paper,
                'level_set' => $this->level_set,
                'course_title' => $this->course_title,
                'exam_date' => $this->exam_date,
                'exam_time' => $this->exam_time,
            ]
        );

        $this->candidateRows = $rows->all();
        $this->previewLoaded = true;

        if ($this->batch_title === '') {
            $this->batch_title = ($this->exam_code ?: $template->badge_code).' Exam Booklets';
        }
    }

    public function parseCsvCandidates(): void
    {
        Gate::authorize('booklets.generate');

        $this->validate([
            'gen_institution_id' => 'required|exists:institutions,id',
            'gen_template_id' => 'required|exists:booklet_templates,id',
            'csvFile' => 'required|file|mimes:csv,txt,xlsx,xls|max:4096',
        ]);

        $template = BookletTemplate::findOrFail((int) $this->gen_template_id);
        $this->authorizeTemplateInstitution($template);

        $importer = new BookletCandidatesImport($this->gen_institution_id, $template, [
            'exam_code' => $this->exam_code ?: $template->badge_code,
            'paper' => $this->paper,
            'level_set' => $this->level_set,
            'course_title' => $this->course_title,
            'exam_date' => $this->exam_date,
            'exam_time' => $this->exam_time,
        ]);

        $importer->parse($this->csvFile->getRealPath());

        $this->csvFailures = $importer->failures;
        $this->candidateRows = $importer->rows;
        $this->previewLoaded = true;

        if ($this->batch_title === '' && ! empty($this->candidateRows)) {
            $this->batch_title = ($this->exam_code ?: $template->badge_code).' CSV Booklet Batch';
        }
    }

    public function exportSampleCsv(): StreamedResponse
    {
        Gate::authorize('booklets.view');

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['admission_number', 'name', 'department', 'exam_code', 'paper', 'level_set', 'course', 'date', 'time']);
            fputcsv($out, ['ADM/2026/001', 'Amina Bello', 'Computer Science', 'CSC 101', 'Paper I', '100L (2026/2027)', 'Introduction to Computing', '2026-07-15', '09:00 AM']);
            fputcsv($out, ['ADM/2026/002', 'Sadiq Musa', 'Computer Science', 'CSC 101', 'Paper I', '100L (2026/2027)', 'Introduction to Computing', '2026-07-15', '09:00 AM']);
            fclose($out);
        }, 'booklets-candidates-sample.csv', ['Content-Type' => 'text/csv']);
    }

    public function toggleAllCandidates(bool $checked): void
    {
        foreach ($this->candidateRows as $idx => $row) {
            $this->candidateRows[$idx]['selected'] = $checked;
        }
    }

    public function markFeeClearedOnly(): void
    {
        foreach ($this->candidateRows as $idx => $row) {
            $this->candidateRows[$idx]['selected'] = (bool) ($row['meets_invoice_rule'] ?? true) && ! ($row['already_issued'] ?? false);
        }
    }

    public function generateBatch(BookletGenerationService $service): void
    {
        Gate::authorize('booklets.generate');

        $this->validate([
            'gen_institution_id' => 'required|exists:institutions,id',
            'gen_template_id' => 'required|exists:booklet_templates,id',
            'batch_title' => 'required|string|max:160',
            'source_type' => 'required|in:system,csv,blank',
        ]);

        $template = BookletTemplate::findOrFail((int) $this->gen_template_id);
        $this->authorizeTemplateInstitution($template);

        $rowsToCreate = [];

        if ($this->source_type === 'blank') {
            $this->validate(['blank_quantity' => 'required|integer|min:1|max:1000']);
            for ($i = 0; $i < $this->blank_quantity; $i++) {
                $rowsToCreate[] = [
                    'admission_number' => null,
                    'candidate_name' => null,
                    'department_name' => $template->program?->name ?? '',
                    'exam_code' => $this->exam_code !== '' ? $this->exam_code : null,
                    'paper' => $this->paper !== '' ? $this->paper : null,
                    'level_set' => $this->level_set !== '' ? $this->level_set : null,
                    'course_title' => $this->course_title !== '' ? $this->course_title : null,
                    'exam_date' => $this->exam_date !== '' ? $this->exam_date : null,
                    'exam_time' => $this->exam_time !== '' ? $this->exam_time : null,
                ];
            }
        } else {
            $rowsToCreate = collect($this->candidateRows)
                ->filter(fn (array $row) => (bool) ($row['selected'] ?? false))
                ->map(function (array $row): array {
                    $row['exam_code'] = $this->exam_code !== '' ? $this->exam_code : ($row['exam_code'] ?? null);
                    $row['paper'] = $this->paper !== '' ? $this->paper : ($row['paper'] ?? null);
                    $row['level_set'] = $this->level_set !== '' ? $this->level_set : ($row['level_set'] ?? null);
                    $row['course_title'] = $this->course_title !== '' ? $this->course_title : ($row['course_title'] ?? null);
                    $row['exam_date'] = $this->exam_date !== '' ? $this->exam_date : ($row['exam_date'] ?? null);
                    $row['exam_time'] = $this->exam_time !== '' ? $this->exam_time : ($row['exam_time'] ?? null);

                    return $row;
                })
                ->values()
                ->all();

            if (empty($rowsToCreate)) {
                $this->addError('candidateRows', __('Please select at least one candidate to generate booklets.'));

                return;
            }
        }

        $batch = $service->createBatch($template, [
            'academic_session_id' => $this->academic_session_id !== '' ? (int) $this->academic_session_id : null,
            'semester_id' => $this->semester_id !== '' ? (int) $this->semester_id : null,
            'course_id' => $this->course_id !== '' ? (int) $this->course_id : null,
            'invoice_id' => $this->invoice_id !== '' ? (int) $this->invoice_id : null,
            'min_payment_percentage' => $this->min_payment_percentage !== '' ? (int) $this->min_payment_percentage : null,
            'title' => trim($this->batch_title),
            'source_type' => $this->source_type,
            'exam_code' => $this->exam_code ?: null,
            'paper' => $this->paper ?: null,
            'level_set' => $this->level_set ?: null,
            'exam_date' => $this->exam_date ?: null,
            'exam_time' => $this->exam_time ?: null,
        ], $rowsToCreate, auth()->id());

        $this->showGeneratorModal = false;
        $this->candidateRows = [];
        $this->previewLoaded = false;

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => __('Generated :count booklet(s): :start to :end.', [
                'count' => $batch->total_booklets,
                'start' => $template->formatSerial($batch->start_serial),
                'end' => $template->formatSerial($batch->end_serial),
            ]),
        ]);
    }

    public function editBatch(int $batchId): void
    {
        Gate::authorize('booklets.generate');
        $batch = BookletBatch::with(['course', 'items'])->findOrFail($batchId);
        $this->authorizeBatchAccess($batch);

        $this->resetValidation();
        $this->editingBatchId = $batch->id;
        $this->edit_title = (string) $batch->title;
        $this->edit_exam_code = (string) ($batch->exam_code ?? '');
        $this->edit_paper = (string) ($batch->paper ?? '');
        $this->edit_level_set = (string) ($batch->level_set ?? '');
        $this->edit_course_title = (string) ($batch->course?->title ?? $batch->items->first()?->course_title ?? '');
        $this->edit_exam_date = (string) ($batch->exam_date ?? '');
        $this->edit_exam_time = (string) ($batch->exam_time ?? '');
        $this->edit_sync_items = true;
        $this->showEditModal = true;
    }

    public function updateBatch(): void
    {
        Gate::authorize('booklets.generate');
        if (! $this->editingBatchId) {
            return;
        }

        $validated = $this->validate([
            'edit_title' => 'required|string|max:160',
            'edit_exam_code' => 'nullable|string|max:64',
            'edit_paper' => 'nullable|string|max:64',
            'edit_level_set' => 'nullable|string|max:64',
            'edit_course_title' => 'nullable|string|max:255',
            'edit_exam_date' => 'nullable|string|max:64',
            'edit_exam_time' => 'nullable|string|max:64',
            'edit_sync_items' => 'boolean',
        ]);

        $batch = BookletBatch::findOrFail($this->editingBatchId);
        $this->authorizeBatchAccess($batch);

        $batch->update([
            'title' => trim($validated['edit_title']),
            'exam_code' => trim((string) $validated['edit_exam_code']) ?: null,
            'paper' => trim((string) $validated['edit_paper']) ?: null,
            'level_set' => trim((string) $validated['edit_level_set']) ?: null,
            'exam_date' => trim((string) $validated['edit_exam_date']) ?: null,
            'exam_time' => trim((string) $validated['edit_exam_time']) ?: null,
        ]);

        if ($this->edit_sync_items) {
            $itemUpdates = [
                'exam_code' => trim((string) $validated['edit_exam_code']) ?: null,
                'paper' => trim((string) $validated['edit_paper']) ?: null,
                'exam_date' => trim((string) $validated['edit_exam_date']) ?: null,
                'exam_time' => trim((string) $validated['edit_exam_time']) ?: null,
            ];

            if (trim((string) $validated['edit_level_set']) !== '') {
                $itemUpdates['level_set'] = trim((string) $validated['edit_level_set']);
            }

            if (trim((string) $validated['edit_course_title']) !== '') {
                $itemUpdates['course_title'] = trim((string) $validated['edit_course_title']);
            }

            $batch->items()
                ->where('status', '!=', 'voided')
                ->update($itemUpdates);
        }

        $this->showEditModal = false;
        $this->editingBatchId = null;

        $this->dispatch('notify', ['type' => 'success', 'message' => __('Booklet batch updated successfully.')]);
    }

    public function confirmDelete(int $batchId): void
    {
        Gate::authorize('booklets.delete');
        $batch = BookletBatch::findOrFail($batchId);
        $this->authorizeBatchAccess($batch);
        $this->deletingBatchId = $batchId;
        $this->showDeleteModal = true;
    }

    public function executeDelete(): void
    {
        Gate::authorize('booklets.delete');
        if (! $this->deletingBatchId) {
            return;
        }

        $batch = BookletBatch::findOrFail($this->deletingBatchId);
        $this->authorizeBatchAccess($batch);
        $batch->delete();

        $this->showDeleteModal = false;
        $this->deletingBatchId = null;

        $this->dispatch('notify', ['type' => 'success', 'message' => __('Booklet batch deleted.')]);
    }

    private function authorizeTemplateInstitution(BookletTemplate $template): void
    {
        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $template->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized.');
        }
    }

    private function authorizeBatchAccess(BookletBatch $batch): void
    {
        $user = auth()->user();
        if (! $user->hasRole('Super Admin') && $user->institution_id && (int) $batch->institution_id !== (int) $user->institution_id) {
            abort(403, 'Unauthorized.');
        }
    }

    public function with(): array
    {
        $user = auth()->user();
        $canSwitchInstitution = $this->canSwitchInstitution();
        $tableInstId = $canSwitchInstitution
            ? ($this->filter_institution_id !== '' ? (int) $this->filter_institution_id : null)
            : (int) $user->institution_id;

        $genInstId = $canSwitchInstitution
            ? ($this->gen_institution_id !== '' ? (int) $this->gen_institution_id : null)
            : (int) $user->institution_id;

        $search = trim($this->search);

        $batches = BookletBatch::query()
            ->with(['institution', 'template', 'academicSession', 'semester', 'course', 'invoice', 'createdBy'])
            ->when($tableInstId, fn ($q) => $q->where('institution_id', $tableInstId))
            ->when($this->filter_session_id !== '', fn ($q) => $q->where('academic_session_id', (int) $this->filter_session_id))
            ->when($this->filter_template_id !== '', fn ($q) => $q->where('booklet_template_id', (int) $this->filter_template_id))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sq) use ($search): void {
                    $sq->where('title', 'like', "%{$search}%")
                        ->orWhere('exam_code', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(15);

        $selectedTemplate = $this->gen_template_id !== '' ? BookletTemplate::find((int) $this->gen_template_id) : null;
        $selectedCount = $this->source_type === 'blank'
            ? max(0, (int) $this->blank_quantity)
            : collect($this->candidateRows)->filter(fn ($r) => (bool) ($r['selected'] ?? false))->count();

        $selectedCourse = $this->course_id !== '' ? Course::with('program')->find((int) $this->course_id) : null;
        $selectedProgram = $this->program_id !== ''
            ? Program::find((int) $this->program_id)
            : $selectedCourse?->program;
        $effectiveLevel = $this->level !== ''
            ? (string) $this->level
            : ($selectedCourse?->level ? (string) $selectedCourse->level : '');

        $invoices = $genInstId
            ? Invoice::query()
                ->with('semester')
                ->where('institution_id', $genInstId)
                ->where('status', '!=', 'cancelled')
                ->when($this->academic_session_id !== '', fn ($q) => $q->where('academic_session_id', (int) $this->academic_session_id))
                ->when($this->semester_id !== '', function ($q): void {
                    $q->where(function ($sq): void {
                        $sq->whereNull('semester_id')
                            ->orWhere('semester_id', (int) $this->semester_id);
                    });
                })
                ->when($selectedProgram, function ($q) use ($selectedProgram): void {
                    $q->where(function ($dq) use ($selectedProgram): void {
                        $dq->whereNull('department_id')
                            ->orWhere('department_id', $selectedProgram->department_id);
                    })->where(function ($pq) use ($selectedProgram): void {
                        $pq->whereNull('program_id')
                            ->orWhere('program_id', $selectedProgram->id);
                    });
                })
                ->when($effectiveLevel !== '', function ($q) use ($effectiveLevel): void {
                    $q->where(function ($lq) use ($effectiveLevel): void {
                        $lq->whereNull('level')
                            ->orWhere('level', '')
                            ->orWhere('level', $effectiveLevel);
                    });
                })
                ->orderByDesc('id')
                ->get()
            : collect();

        return [
            'canSwitchInstitution' => $canSwitchInstitution,
            'institutions' => $canSwitchInstitution ? Institution::orderBy('name')->get() : collect(),
            'filterTemplates' => BookletTemplate::query()
                ->when($tableInstId, fn ($q) => $q->where('institution_id', $tableInstId))
                ->orderBy('name')
                ->get(),
            'genTemplates' => BookletTemplate::query()
                ->when($genInstId, fn ($q) => $q->where('institution_id', $genInstId))
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
            'sessions' => AcademicSession::orderByDesc('id')->get(),
            'semesters' => $this->academic_session_id !== ''
                ? Semester::where('academic_session_id', (int) $this->academic_session_id)->get()
                : collect(),
            'programs' => $genInstId
                ? Program::where('institution_id', $genInstId)->orderBy('name')->get()
                : collect(),
            'courses' => $genInstId
                ? Course::where('institution_id', $genInstId)
                    ->when($this->program_id !== '', fn ($q) => $q->where('program_id', (int) $this->program_id))
                    ->when($this->level !== '', fn ($q) => $q->where('level', (int) $this->level))
                    ->orderBy('course_code')
                    ->get()
                : collect(),
            'invoices' => $invoices,
            'batches' => $batches,
            'selectedTemplate' => $selectedTemplate,
            'selectedInvoice' => $this->invoice_id !== '' ? Invoice::with('semester')->find((int) $this->invoice_id) : null,
            'selectedCount' => $selectedCount,
        ];
    }
}; ?>

<div class="p-4 sm:p-6 space-y-6">
    <div class="flex flex-col gap-4">
        <div class="space-y-1">
            <flux:heading size="xl">{{ __('Examination Booklets') }}</flux:heading>
            <flux:subheading>{{ __('Batch-generate serialized, color-coded booklet covers from course registrations, CSV files, or reserve stock.') }}</flux:subheading>
        </div>
        <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2">
            <flux:button variant="ghost" icon="clipboard-document-list" :href="route('cms.booklets.attendance')" wire:navigate class="w-full sm:w-auto justify-center">
                {{ __('Attendance Sheets') }}
            </flux:button>
            <flux:button variant="ghost" icon="qr-code" :href="route('cms.booklets.serials')" wire:navigate class="w-full sm:w-auto justify-center">
                {{ __('Serial Registry') }}
            </flux:button>
            @can('booklets.manage_templates')
                <flux:button variant="subtle" icon="swatch" :href="route('cms.booklets.templates')" wire:navigate class="col-span-2 sm:col-span-1 w-full sm:w-auto justify-center">
                    {{ __('Templates') }}
                </flux:button>
            @endcan
            @can('booklets.generate')
                <flux:button variant="primary" icon="plus" wire:click="openGenerator" class="col-span-2 sm:col-span-1 w-full sm:w-auto justify-center">
                    {{ __('Generate Booklet Batch') }}
                </flux:button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :label="__('Search')"
            placeholder="{{ __('Search batch title or exam code...') }}" />

        @if ($canSwitchInstitution)
            <flux:select wire:model.live="filter_institution_id" :label="__('Institution')">
                <option value="">{{ __('All Institutions') }}</option>
                @foreach ($institutions as $inst)
                    <option value="{{ $inst->id }}">{{ $inst->acronym ?: $inst->name }}</option>
                @endforeach
            </flux:select>
        @endif

        <flux:select wire:model.live="filter_session_id" :label="__('Session')">
            <option value="">{{ __('All Sessions') }}</option>
            @foreach ($sessions as $session)
                <option value="{{ $session->id }}">{{ $session->name }}</option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="filter_template_id" :label="__('Template')">
            <option value="">{{ __('All Templates') }}</option>
            @foreach ($filterTemplates as $tpl)
                <option value="{{ $tpl->id }}">{{ $tpl->badge_code }} - {{ $tpl->name }}</option>
            @endforeach
        </flux:select>
    </div>

    <div class="overflow-x-auto">
    <flux:table :paginate="$batches">
        <flux:table.columns>
            <flux:table.column>{{ __('Batch / Course') }}</flux:table.column>
            <flux:table.column class="hidden md:table-cell">{{ __('Template') }}</flux:table.column>
            <flux:table.column class="hidden lg:table-cell">{{ __('Source / Term') }}</flux:table.column>
            <flux:table.column class="hidden sm:table-cell">{{ __('Serial Range') }}</flux:table.column>
            <flux:table.column class="hidden sm:table-cell">{{ __('Qty') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($batches as $batch)
                <flux:table.row :key="$batch->id">
                    <flux:table.cell>
                        <div class="flex flex-col min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-zinc-900 dark:text-white">{{ $batch->title }}</span>
                                @if ($canSwitchInstitution && $batch->institution)
                                    <flux:badge size="sm" color="zinc">{{ $batch->institution->acronym ?: $batch->institution->name }}</flux:badge>
                                @endif
                            </div>
                            <span class="text-xs text-zinc-500">
                                {{ $batch->course ? $batch->course->course_code . ' - ' . $batch->course->title : ($batch->exam_code ?: __('Custom / Stock')) }}
                            </span>
                            @if ($batch->invoice)
                                <span class="text-[11px] text-emerald-700 dark:text-emerald-400 font-medium mt-0.5">
                                    {{ __('Invoice:') }} {{ $batch->invoice->title }} ({{ $batch->invoice->categoryLabel() }}){{ $batch->min_payment_percentage !== null ? ' • ≥' . $batch->min_payment_percentage . '%' : '' }}
                                </span>
                            @endif
                            {{-- Compact mobile metadata --}}
                            <div class="mt-1.5 flex flex-wrap items-center gap-1.5 sm:hidden text-[11px]">
                                @if ($batch->template)
                                    <span class="px-1.5 py-0.5 rounded font-black text-white" style="background-color: {{ $batch->template->accent_color }};">
                                        {{ $batch->template->badge_code }}
                                    </span>
                                @endif
                                <span class="font-mono text-zinc-700 dark:text-zinc-300">
                                    {{ $batch->template?->formatSerial($batch->start_serial) ?? $batch->start_serial }}–{{ $batch->template?->formatSerial($batch->end_serial) ?? $batch->end_serial }}
                                </span>
                                <flux:badge color="indigo" size="sm">{{ number_format($batch->total_booklets) }}</flux:badge>
                            </div>
                        </div>
                    </flux:table.cell>

                    <flux:table.cell class="hidden md:table-cell">
                        @if ($batch->template)
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded text-xs font-black text-white" style="background-color: {{ $batch->template->accent_color }};">
                                    {{ $batch->template->badge_code }}
                                </span>
                                <span class="text-xs text-zinc-600 dark:text-zinc-300">{{ $batch->template->name }}</span>
                            </div>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell class="hidden lg:table-cell">
                        <div class="flex flex-col text-xs">
                            <span class="uppercase font-semibold text-zinc-700 dark:text-zinc-300">{{ $batch->source_type }}</span>
                            @if ($batch->academicSession)
                                <span class="text-zinc-500">{{ $batch->academicSession->name }} {{ $batch->semester ? '('.ucfirst($batch->semester->name).')' : '' }}</span>
                            @endif
                        </div>
                    </flux:table.cell>

                    <flux:table.cell class="hidden sm:table-cell">
                        <span class="font-mono text-xs font-semibold text-zinc-800 dark:text-zinc-200">
                            {{ $batch->template?->formatSerial($batch->start_serial) ?? $batch->start_serial }}
                            &rarr;
                            {{ $batch->template?->formatSerial($batch->end_serial) ?? $batch->end_serial }}
                        </span>
                    </flux:table.cell>

                    <flux:table.cell class="hidden sm:table-cell">
                        <flux:badge color="indigo" size="sm">{{ number_format($batch->total_booklets) }}</flux:badge>
                    </flux:table.cell>

                    <flux:table.cell>
                        <flux:dropdown>
                            <flux:button variant="ghost" size="sm" icon="ellipsis-vertical" />
                            <flux:menu>
                                <flux:menu.item icon="printer" :href="route('cms.booklets.print', $batch)" target="_blank">
                                    {{ __('Print Booklet Covers') }}
                                </flux:menu.item>
                                @can('booklets.generate')
                                    <flux:menu.item icon="pencil-square" wire:click="editBatch({{ $batch->id }})">
                                        {{ __('Edit Batch') }}
                                    </flux:menu.item>
                                @endcan
                                @if ($batch->course_id && $batch->academic_session_id && $batch->semester_id)
                                    <flux:menu.item icon="clipboard-document-list"
                                        :href="route('cms.booklets.print-attendance', ['institution_id' => $batch->institution_id, 'session_id' => $batch->academic_session_id, 'semester_id' => $batch->semester_id, 'course_id' => $batch->course_id, 'batch_id' => $batch->id, 'exam_date' => $batch->exam_date, 'exam_time' => $batch->exam_time])"
                                        target="_blank">
                                        {{ __('Print Attendance Sheet') }}
                                    </flux:menu.item>
                                @endif
                                @can('booklets.delete')
                                    <flux:menu.separator />
                                    <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $batch->id }})">
                                        {{ __('Delete Batch') }}
                                    </flux:menu.item>
                                @endcan
                            </flux:menu>
                        </flux:dropdown>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center py-16 text-zinc-500">
                        <flux:icon icon="book-open" class="size-10 mx-auto mb-3 opacity-25" />
                        <p class="font-medium text-zinc-800 dark:text-zinc-200">{{ __('No Booklet Batches Generated Yet') }}</p>
                        <p class="text-xs mt-1">{{ __('Create a booklet template first, then generate a serialized batch.') }}</p>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
    </div>

    {{-- Batch Generator Modal --}}
    <flux:modal wire:model="showGeneratorModal" class="w-full max-w-5xl">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Generate Examination Booklet Batch') }}</flux:heading>
                <flux:subheading>{{ __('Select a template, load registered students or CSV records, and assign sequential serial numbers.') }}</flux:subheading>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                @if ($canSwitchInstitution)
                    <flux:select wire:model.live="gen_institution_id" :label="__('Institution')">
                        <option value="">{{ __('-- Select Institution --') }}</option>
                        @foreach ($institutions as $inst)
                            <option value="{{ $inst->id }}">{{ $inst->name }}</option>
                        @endforeach
                    </flux:select>
                @endif

                <flux:select wire:model.live="gen_template_id" :label="__('Color Booklet Template')" required>
                    <option value="">{{ __('-- Choose Template --') }}</option>
                    @foreach ($genTemplates as $tpl)
                        <option value="{{ $tpl->id }}">
                            [{{ $tpl->badge_code }}] {{ $tpl->name }} (Next: {{ $tpl->formatSerial($tpl->next_serial_number) }})
                        </option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="source_type" :label="__('Candidate Source')">
                    <option value="system">{{ __('Registered Students / Program') }}</option>
                    <option value="csv">{{ __('CSV / Excel Upload') }}</option>
                    <option value="blank">{{ __('Blank Reserve Stock') }}</option>
                </flux:select>
            </div>

            {{-- Cover Metadata --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 p-4 rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800">
                <flux:input wire:model="batch_title" :label="__('Batch Title')" placeholder="e.g. CHE 101 First Semester" class="sm:col-span-2" required />
                <flux:input wire:model="exam_code" :label="__('Examination Code')" placeholder="e.g. CHE 101" />
                <flux:input wire:model="paper" :label="__('Paper')" placeholder="e.g. Paper I" />
                <flux:input wire:model="course_title" :label="__('Course Title Override')" placeholder="Auto from selected course" class="sm:col-span-2" />
                <flux:input wire:model="level_set" :label="__('Level (Set) Override')" placeholder="Auto per student" />
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <flux:input wire:model="exam_date" :label="__('Exam Date')" placeholder="DD/MM/YYYY" />
                    <flux:input wire:model="exam_time" :label="__('Time')" placeholder="09:00 AM" />
                </div>
            </div>

            @if ($source_type === 'system')
                <div class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-6 gap-3 items-end">
                        <div class="sm:col-span-3 lg:col-span-2">
                            <flux:select wire:model.live="academic_session_id" :label="__('Session')">
                                <option value="">{{ __('All Sessions') }}</option>
                                @foreach ($sessions as $s)
                                    <option value="{{ $s->id }}">{{ $s->name }}</option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="sm:col-span-3 lg:col-span-2">
                            <flux:select wire:model.live="semester_id" :label="__('Semester')" :disabled="$academic_session_id === ''">
                                <option value="">{{ __('All Semesters') }}</option>
                                @foreach ($semesters as $sem)
                                    <option value="{{ $sem->id }}">{{ ucfirst($sem->name) }}</option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="sm:col-span-3 lg:col-span-2">
                            <flux:select wire:model.live="program_id" :label="__('Program')">
                                <option value="">{{ __('All Programs') }}</option>
                                @foreach ($programs as $prog)
                                    <option value="{{ $prog->id }}">{{ $prog->acronym ? $prog->acronym . ' - ' : '' }}{{ $prog->name }}</option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="sm:col-span-3 lg:col-span-2">
                            <flux:select wire:model.live="level" :label="__('Level')">
                                <option value="">{{ __('All Levels') }}</option>
                                @foreach ([100, 200, 300, 400] as $lvl)
                                    <option value="{{ $lvl }}">{{ $lvl }}L</option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="sm:col-span-6 lg:col-span-4">
                            <flux:select wire:model.live="course_id" :label="__('Registered Course')">
                                <option value="">{{ __('-- Select Course (Optional if Program chosen) --') }}</option>
                                @foreach ($courses as $course)
                                    <option value="{{ $course->id }}">{{ $course->course_code }} - {{ $course->title }}</option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="sm:col-span-4 lg:col-span-4">
                            <flux:select wire:model="invoice_id" :label="__('Fee Check (Optional)')">
                                <option value="">{{ __('No Fee Filter') }}</option>
                                @foreach ($invoices as $inv)
                                    <option value="{{ $inv->id }}">
                                        {{ $inv->title }} ({{ $inv->categoryLabel() }}@if ($inv->semesterLabel()) &bull; {{ $inv->semesterLabel() }}@endif)
                                    </option>
                                @endforeach
                            </flux:select>
                        </div>

                        <div class="sm:col-span-2 lg:col-span-2">
                            <flux:input type="number" wire:model="min_payment_percentage" :label="__('Min % Paid')" placeholder="100" min="0" max="100" />
                        </div>
                    </div>

                    <flux:error name="course_id" />

                    <div>
                        <flux:button type="button" variant="subtle" icon="users" wire:click="loadSystemCandidates" class="w-full sm:w-auto justify-center">
                            {{ __('Load Candidate Checklist') }}
                        </flux:button>
                    </div>
                </div>
            @elseif ($source_type === 'csv')
                <div class="space-y-3 p-4 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <flux:heading size="sm">{{ __('Upload Candidate List (CSV or Excel)') }}</flux:heading>
                            <flux:text size="xs" class="text-zinc-500">
                                {{ __('Columns: admission_number, name, department, exam_code, paper, level_set, course, date, time') }}
                            </flux:text>
                        </div>
                        <flux:button type="button" size="xs" variant="ghost" icon="arrow-down-tray" wire:click="exportSampleCsv">
                            {{ __('Download Sample CSV') }}
                        </flux:button>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                        <input type="file" wire:model="csvFile" accept=".csv,.txt,.xlsx,.xls"
                            class="block w-full text-sm text-zinc-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-zinc-100 file:font-semibold" />
                        <flux:button type="button" variant="subtle" icon="arrow-up-tray" wire:click="parseCsvCandidates">
                            {{ __('Parse File') }}
                        </flux:button>
                    </div>
                    <flux:error name="csvFile" />

                    @if (! empty($csvFailures))
                        <flux:callout variant="warning">
                            <ul class="list-disc pl-4 text-xs space-y-1">
                                @foreach ($csvFailures as $failMsg)
                                    <li>{{ $failMsg }}</li>
                                @endforeach
                            </ul>
                        </flux:callout>
                    @endif
                </div>
            @else
                <div class="max-w-xs">
                    <flux:input type="number" wire:model.live="blank_quantity" :label="__('Number of Reserve Booklets')" min="1" max="1000" />
                </div>
            @endif

            {{-- Candidate Checklist Preview --}}
            @if ($previewLoaded && $source_type !== 'blank')
                <div class="space-y-3 border-t border-zinc-200 dark:border-zinc-800 pt-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div class="text-sm font-semibold text-zinc-800 dark:text-zinc-200">
                            {{ __('Candidates Loaded: :total | Selected: :selected', ['total' => count($candidateRows), 'selected' => $selectedCount]) }}
                            @if ($selectedInvoice)
                                <span class="block sm:inline sm:ml-2 text-xs font-medium text-emerald-700 dark:text-emerald-400">
                                    &bull; {{ __('Invoice:') }} {{ $selectedInvoice->title }} ({{ $selectedInvoice->categoryLabel() }}){{ $min_payment_percentage !== '' ? ' • ≥' . $min_payment_percentage . '%' : '' }}
                                </span>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <flux:button type="button" size="xs" variant="ghost" wire:click="toggleAllCandidates(true)">{{ __('Mark All') }}</flux:button>
                            <flux:button type="button" size="xs" variant="ghost" wire:click="toggleAllCandidates(false)">{{ __('Unmark All') }}</flux:button>
                            @if ($invoice_id !== '')
                                <flux:button type="button" size="xs" variant="subtle" wire:click="markFeeClearedOnly">{{ __('Mark Fee-Cleared Only') }}</flux:button>
                            @endif
                        </div>
                    </div>
                    <flux:error name="candidateRows" />

                    <div class="max-h-64 overflow-y-auto overflow-x-auto border border-zinc-200 dark:border-zinc-800 rounded-xl">
                        <table class="min-w-full text-xs divide-y divide-zinc-200 dark:divide-zinc-800">
                            <thead class="bg-zinc-50 dark:bg-zinc-900 sticky top-0">
                                <tr>
                                    <th class="p-2 text-left w-10">{{ __('Print') }}</th>
                                    <th class="p-2 text-left">{{ __('Adm. No.') }}</th>
                                    <th class="p-2 text-left">{{ __('Candidate') }}</th>
                                    <th class="p-2 text-left hidden sm:table-cell">{{ __('Department / Program') }}</th>
                                    <th class="p-2 text-left">{{ __('Status / Fee') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @forelse ($candidateRows as $idx => $row)
                                    <tr wire:key="{{ $row['key'] }}" class="{{ ! ($row['selected'] ?? false) ? 'opacity-65 bg-zinc-50/50 dark:bg-zinc-900/30' : '' }}">
                                        <td class="p-2">
                                            <input type="checkbox" wire:model.live="candidateRows.{{ $idx }}.selected"
                                                class="rounded border-zinc-300 text-indigo-600 focus:ring-indigo-500" />
                                        </td>
                                        <td class="p-2 font-mono font-semibold whitespace-nowrap">{{ $row['admission_number'] }}</td>
                                        <td class="p-2">
                                            <div>{{ $row['candidate_name'] ?: '—' }}</div>
                                            <div class="text-[11px] text-zinc-500 sm:hidden">{{ $row['department_name'] ?: '—' }}</div>
                                        </td>
                                        <td class="p-2 hidden sm:table-cell">{{ $row['department_name'] ?: '—' }}</td>
                                        <td class="p-2 space-x-1">
                                            @if ($row['already_issued'] ?? false)
                                                <flux:badge size="sm" color="amber">{{ __('Already Issued: :serial', ['serial' => $row['existing_serial']]) }}</flux:badge>
                                            @endif
                                            @if (isset($row['payment_percentage']))
                                                <flux:badge size="sm" :color="($row['meets_invoice_rule'] ?? true) ? 'emerald' : 'rose'">
                                                    {{ number_format((float) $row['payment_percentage'], 0) }}% {{ __('Paid') }}
                                                </flux:badge>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="p-6 text-center text-zinc-500">{{ __('No matching candidates found.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($selectedTemplate && $selectedCount > 0)
                @php
                    $previewStart = $selectedTemplate->next_serial_number;
                    $previewEnd = $previewStart + $selectedCount - 1;
                @endphp
                <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 p-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <span class="font-semibold text-emerald-800 dark:text-emerald-300">
                        {{ __('Serial Allocation Preview: :count booklet(s)', ['count' => $selectedCount]) }}
                    </span>
                    <span class="font-mono font-black text-emerald-900 dark:text-emerald-200">
                        {{ $selectedTemplate->formatSerial($previewStart) }} &rarr; {{ $selectedTemplate->formatSerial($previewEnd) }}
                    </span>
                </div>
            @endif

            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="button" variant="primary" icon="printer" wire:click="generateBatch" class="w-full sm:w-auto justify-center">
                    {{ __('Generate Booklet Batch') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Edit Batch Modal --}}
    <flux:modal wire:model="showEditModal" class="w-full max-w-2xl">
        <form wire:submit="updateBatch" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Edit Booklet Batch') }}</flux:heading>
                <flux:subheading>{{ __('Update batch title and examination details without changing assigned serial numbers.') }}</flux:subheading>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:input wire:model="edit_title" :label="__('Batch Title')" class="sm:col-span-2" required />
                <flux:input wire:model="edit_exam_code" :label="__('Examination Code')" placeholder="e.g. CHE 101" />
                <flux:input wire:model="edit_paper" :label="__('Paper')" placeholder="e.g. Paper I" />
                <flux:input wire:model="edit_course_title" :label="__('Course Title')" class="sm:col-span-2" />
                <flux:input wire:model="edit_level_set" :label="__('Level (Set)')" placeholder="e.g. 200L" />
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <flux:input wire:model="edit_exam_date" :label="__('Exam Date')" placeholder="DD/MM/YYYY" />
                    <flux:input wire:model="edit_exam_time" :label="__('Time')" placeholder="09:00 AM" />
                </div>
            </div>

            <flux:checkbox wire:model="edit_sync_items" :label="__('Apply updated examination fields to all non-voided booklets in this batch')" />

            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" class="w-full sm:w-auto justify-center">{{ __('Save Changes') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Delete Batch Modal --}}
    <flux:modal wire:model="showDeleteModal" class="w-full max-w-sm">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Delete Booklet Batch') }}</flux:heading>
                <flux:subheading>{{ __('Are you sure you want to delete this batch and its serial records?') }}</flux:subheading>
            </div>
            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full sm:w-auto justify-center">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="executeDelete" class="w-full sm:w-auto justify-center">{{ __('Delete Batch') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
