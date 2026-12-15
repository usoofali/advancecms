<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookletItem extends Model
{
    protected $fillable = [
        'booklet_batch_id',
        'booklet_template_id',
        'institution_id',
        'student_id',
        'academic_session_id',
        'semester_id',
        'course_id',
        'serial_sequence',
        'serial_number',
        'admission_number',
        'candidate_name',
        'department_name',
        'exam_code',
        'paper',
        'level_set',
        'course_title',
        'exam_date',
        'exam_time',
        'payment_percentage',
        'status',
        'void_reason',
        'voided_by_id',
        'voided_at',
        'printed_at',
        'reprint_count',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'serial_sequence' => 'integer',
            'payment_percentage' => 'decimal:2',
            'voided_at' => 'datetime',
            'printed_at' => 'datetime',
            'reprint_count' => 'integer',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BookletBatch::class, 'booklet_batch_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(BookletTemplate::class, 'booklet_template_id');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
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

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }
}
