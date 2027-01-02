<?php

namespace App\Models;

use Database\Factories\InstitutionBankAccountFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstitutionBankAccount extends Model
{
    /** @use HasFactory<InstitutionBankAccountFactory> */
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'label',
        'bank_name',
        'account_name',
        'account_number',
        'is_default',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'institution_bank_account_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function getDisplayLabelAttribute(): string
    {
        $prefix = $this->label ? "[{$this->label}] " : '';
        $defaultSuffix = $this->is_default ? ' (Default)' : '';

        return "{$prefix}{$this->bank_name} — {$this->account_number} ({$this->account_name}){$defaultSuffix}";
    }
}
