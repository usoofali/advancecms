<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookletBatch extends Model
{
    use LogsActivity;

    protected $fillable = [
        'institution_id',
        'booklet_template_id',
        'academic_session_id',
        'semester_id',
        'course_id',
        'invoice_id',
        'min_payment_percentage',
        'title',
        'source_type',
        'exam_code',
        'paper',
        'level_set',
        'exam_date',
        'exam_time',
        'start_serial',
        'end_serial',
        'total_booklets',
        'created_by_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_payment_percentage' => 'integer',
            'start_serial' => 'integer',
            'end_serial' => 'integer',
            'total_booklets' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(BookletTemplate::class, 'booklet_template_id');
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookletItem::class)->orderBy('serial_sequence');
    }

    public function getActivityModule(): string
    {
        return 'Booklets';
    }

    public function getActivityLogLabel(): string
    {
        return (string) $this->title;
    }
}
