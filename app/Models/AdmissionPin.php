<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdmissionPin extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_USED = 'used';

    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'admission_pin_batch_id',
        'institution_id',
        'academic_session_id',
        'application_form_id',
        'program_id',
        'applicant_id',
        'serial_number',
        'pin_code',
        'status',
        'expires_at',
        'used_at',
        'printed_at',
        'print_count',
        'voided_at',
        'voided_by',
        'void_reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'printed_at' => 'datetime',
            'voided_at' => 'datetime',
            'print_count' => 'integer',
        ];
    }

    public static function normalizeCode(string $raw): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($raw)));
    }

    public function formattedPin(): string
    {
        $code = strtoupper($this->pin_code);

        if (strlen($code) > 12) {
            $prefix = substr($code, 0, strlen($code) - 12);
            $body = substr($code, -12);

            return $prefix.'-'.implode('-', str_split($body, 4));
        }

        return implode('-', str_split($code, 4));
    }

    public function maskedPin(): string
    {
        $code = strtoupper($this->pin_code);
        $tail = substr($code, -4);

        if (strlen($code) > 12) {
            $prefix = substr($code, 0, strlen($code) - 12);

            return "{$prefix}-****-****-{$tail}";
        }

        return "****-****-{$tail}";
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && now()->gt($this->expires_at);
    }

    public function effectiveStatus(): string
    {
        if ($this->status === self::STATUS_ACTIVE && $this->isExpired()) {
            return 'expired';
        }

        return $this->status;
    }

    public function isRedeemableFor(ApplicationForm $form): bool
    {
        if ($this->status !== self::STATUS_ACTIVE || $this->used_at !== null || $this->applicant_id !== null) {
            return false;
        }

        if ($this->isExpired()) {
            return false;
        }

        if ((int) $this->institution_id !== (int) $form->institution_id) {
            return false;
        }

        if ($this->academic_session_id !== null && (int) $this->academic_session_id !== (int) $form->academic_session_id) {
            return false;
        }

        if ($this->application_form_id !== null && (int) $this->application_form_id !== (int) $form->id) {
            return false;
        }

        return true;
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(AdmissionPinBatch::class, 'admission_pin_batch_id');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function applicationForm(): BelongsTo
    {
        return $this->belongsTo(ApplicationForm::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
