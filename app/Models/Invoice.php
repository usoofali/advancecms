<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Invoice extends Model
{
    use HasFactory;

    public const CATEGORY_GENERAL = 'general';

    public const CATEGORY_ADMISSION = 'admission';

    public const CATEGORY_EXAM = 'exam_fee';

    public const CATEGORY_RESULT = 'result_fee';

    public const CATEGORY_REGISTRATION = 'registration';

    public const CATEGORY_INDEXING = 'indexing';

    public const CATEGORY_PRACTICAL = 'practical';

    public const CATEGORY_PROJECT = 'project';

    public const CATEGORY_PLACEMENT = 'placement';

    public const CATEGORY_REFRESHMENT = 'refreshment';

    public const CATEGORY_NATIONAL = 'national';

    public const CATEGORY_INDUCTION = 'induction';

    public const CATEGORY_CERTIFICATE = 'certificate';

    public const CATEGORY_DEPARTMENTAL = 'departmental';

    protected $fillable = [
        'institution_id',
        'title',
        'academic_session_id',
        'semester_id',
        'category',
        'due_date',
        'target_type',
        'department_id',
        'program_id',
        'level',
        'status',
        'is_required_for_results',
        'is_required_for_exams',
        'is_required_for_registration',
        'is_required_for_course_form',
        'is_required_for_placements',
        'is_required_for_projects',
        'required_percent_for_results',
        'required_percent_for_exams',
        'required_percent_for_registration',
        'required_percent_for_course_form',
        'required_percent_for_placements',
        'required_percent_for_projects',
        'account_name',
        'account_number',
        'bank_name',
        'institution_bank_account_id',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Invoice $invoice): void {
            DB::transaction(function () use ($invoice): void {
                ApplicationForm::query()
                    ->where('invoice_id', $invoice->id)
                    ->update(['invoice_id' => null]);

                $invoice->studentInvoices()
                    ->chunkById(100, function ($studentInvoices): void {
                        foreach ($studentInvoices as $studentInvoice) {
                            $studentInvoice->delete();
                        }
                    });

                $invoice->items()->delete();
            });
        });
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(InstitutionBankAccount::class, 'institution_bank_account_id');
    }

    public function resolvedBankName(): ?string
    {
        $value = $this->bankAccount?->bank_name ?: $this->bank_name;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function resolvedAccountName(): ?string
    {
        $value = $this->bankAccount?->account_name ?: $this->account_name;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function resolvedAccountNumber(): ?string
    {
        $value = $this->bankAccount?->account_number ?: $this->account_number;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function hasBankDetails(): bool
    {
        return $this->resolvedBankName() !== null
            || $this->resolvedAccountName() !== null
            || $this->resolvedAccountNumber() !== null;
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function studentInvoices(): HasMany
    {
        return $this->hasMany(StudentInvoice::class);
    }

    protected function casts(): array
    {
        return [
            'due_date' => 'datetime',
            'is_required_for_results' => 'boolean',
            'is_required_for_exams' => 'boolean',
            'is_required_for_registration' => 'boolean',
            'is_required_for_course_form' => 'boolean',
            'is_required_for_placements' => 'boolean',
            'is_required_for_projects' => 'boolean',
            'required_percent_for_results' => 'integer',
            'required_percent_for_exams' => 'integer',
            'required_percent_for_registration' => 'integer',
            'required_percent_for_course_form' => 'integer',
            'required_percent_for_placements' => 'integer',
            'required_percent_for_projects' => 'integer',
        ];
    }

    public function getTotalAmountAttribute(): float|string
    {
        return $this->items()->sum('amount');
    }

    public function categoryLabel(): string
    {
        return match ($this->category) {
            self::CATEGORY_GENERAL => 'General Fee',
            self::CATEGORY_ADMISSION => 'Admission Fee',
            self::CATEGORY_EXAM => 'Examination Fee',
            self::CATEGORY_RESULT => 'Result Checking Fee',
            self::CATEGORY_REGISTRATION => 'Registration Fee',
            self::CATEGORY_INDEXING => 'Indexing Fee',
            self::CATEGORY_PRACTICAL => 'Practical Fee',
            self::CATEGORY_PROJECT => 'Project Fee',
            self::CATEGORY_PLACEMENT => 'Placement / SIWES Fee',
            self::CATEGORY_REFRESHMENT => 'Refreshment Fee',
            self::CATEGORY_NATIONAL => 'National Fee',
            self::CATEGORY_INDUCTION => 'Induction Fee',
            self::CATEGORY_CERTIFICATE => 'Certificate Fee',
            self::CATEGORY_DEPARTMENTAL => 'Departmental Fee',
            default => $this->category ? Str::headline($this->category) : 'General Fee',
        };
    }

    public function semesterLabel(): ?string
    {
        if (! $this->semester) {
            return null;
        }

        $name = trim((string) $this->semester->name);
        if ($name === '') {
            return null;
        }

        return str_contains(strtolower($name), 'semester')
            ? ucfirst($name)
            : ucfirst($name).' Semester';
    }
}
