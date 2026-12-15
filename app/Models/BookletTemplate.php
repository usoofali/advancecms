<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class BookletTemplate extends Model
{
    use LogsActivity;

    public const PAPER_SIZES = [
        'a4_landscape' => 'A4 Landscape (Folded A5 Cover)',
        'a3_landscape' => 'A3 Landscape (Folded A4 Cover)',
        'a4_portrait_front' => 'A4 Portrait (Front Cover Only)',
    ];

    protected $fillable = [
        'institution_id',
        'program_id',
        'name',
        'badge_code',
        'accent_color',
        'paper_size',
        'header_title',
        'affiliation_text',
        'address_text',
        'primary_logo_path',
        'secondary_logo_path',
        'back_crest_path',
        'watermark_text',
        'instructions',
        'examiner_rows',
        'question_boxes',
        'department_field_source',
        'show_candidate_name',
        'serial_prefix',
        'serial_padding',
        'next_serial_number',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'instructions' => 'array',
            'examiner_rows' => 'integer',
            'question_boxes' => 'integer',
            'show_candidate_name' => 'boolean',
            'serial_padding' => 'integer',
            'next_serial_number' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Default candidate instructions matching institutional booklet standards.
     *
     * @return array<int, string>
     */
    public static function defaultInstructions(): array
    {
        return [
            'Ensure that the spaces as well as the lines provided above are completed as appropriate.',
            'You are to begin the answer to each question on a new page.',
            'You must not leave blank page(s) in between answer to question.',
            'Two lines should be left between answer that belong to sub-sections of the same question.',
            'The number of each question answered must be written at the top of each page.',
            'All rough work are to be done in this answer booklet but they must be crossed out neatly.',
            'Fasten any extra sheet(s) used to the end of this booklet.',
            'Fill below the number of the question answered in the order in which you have answered them.',
        ];
    }

    /**
     * Format a serial sequence using this template's prefix and zero-padding.
     */
    public function formatSerial(int $sequence): string
    {
        $padding = max(1, (int) ($this->serial_padding ?: 5));
        $number = str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT);

        return ($this->serial_prefix ?? '') !== ''
            ? $this->serial_prefix.$number
            : $number;
    }

    public function resolvedPrimaryLogoPath(?Institution $institution = null): ?string
    {
        return $this->primary_logo_path ?: ($institution ?? $this->institution)?->logo_path;
    }

    public function resolvedBackCrestPath(?Institution $institution = null): ?string
    {
        return $this->back_crest_path ?: $this->resolvedPrimaryLogoPath($institution);
    }

    public function getPrimaryLogoUrlAttribute(): ?string
    {
        $path = $this->resolvedPrimaryLogoPath();

        return $path ? Storage::url($path) : null;
    }

    public function getSecondaryLogoUrlAttribute(): ?string
    {
        return $this->secondary_logo_path ? Storage::url($this->secondary_logo_path) : null;
    }

    public function getBackCrestUrlAttribute(): ?string
    {
        $path = $this->resolvedBackCrestPath();

        return $path ? Storage::url($path) : null;
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(BookletBatch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookletItem::class);
    }

    public function getActivityModule(): string
    {
        return 'Booklets';
    }

    public function getActivityLogLabel(): string
    {
        return "{$this->name} ({$this->badge_code})";
    }
}
