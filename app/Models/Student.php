<?php

namespace App\Models;

use App\Notifications\EnrollmentNotification;
use App\Traits\LogsActivity;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;

class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory, LogsActivity;

    public static bool $suppressEnrollmentNotification = false;

    protected static function booted(): void
    {
        static::creating(function ($student) {
            if ($student->email) {
                $student->email = strtolower(trim($student->email));
            }

            if ($student->batch) {
                $student->batch = strtoupper(trim($student->batch));
            }

            if (! $student->matric_number) {
                $program = Program::find($student->program_id);
                $institution = Institution::find($student->institution_id);
                $instAcronym = $institution ? ($institution->acronym ?? 'CMS') : 'CMS';
                $progAcronym = $program ? ($program->acronym ?? 'STD') : 'STD';
                $year = $student->admission_year;
                $batch = $student->batch ?: null;

                $count = static::where('institution_id', $student->institution_id)
                    ->where('program_id', $student->program_id)
                    ->where('admission_year', $year)
                    ->when($batch && $batch !== 'A',
                        fn ($q) => $q->where('batch', $batch),
                        fn ($q) => $q->where(fn ($sq) => $sq->whereNull('batch')->orWhere('batch', 'A'))
                    )
                    ->count() + 1;

                do {
                    if ($batch && $batch !== 'A') {
                        $matric = strtoupper(sprintf('%s/%s/%s/%03d/%s', $instAcronym, $progAcronym, $year, $count, $batch));
                    } else {
                        $matric = strtoupper(sprintf('%s/%s/%s/%03d', $instAcronym, $progAcronym, $year, $count));
                    }
                    $count++;
                } while (static::where('matric_number', $matric)->exists());

                $student->matric_number = $matric;
            } else {
                $student->matric_number = strtoupper($student->matric_number);
            }
        });

        static::updating(function ($student) {
            if ($student->email) {
                $student->email = strtolower(trim($student->email));
            }
            if ($student->batch) {
                $student->batch = strtoupper(trim($student->batch));
            }
        });

        static::saved(function ($student) {
            if ($student->email) {
                $email = strtolower(trim($student->email));

                if ($student->wasChanged('email') && $student->getOriginal('email')) {
                    $oldEmail = strtolower(trim($student->getOriginal('email')));
                    if ($oldEmail !== $email) {
                        User::where('email', $oldEmail)->delete();
                    }
                }

                $user = User::where('email', $email)->first();

                if (! $user) {
                    $password = '12345678';
                    static $defaultPasswordHash = null;
                    $defaultPasswordHash ??= Hash::make($password);

                    $user = User::create([
                        'name' => "{$student->first_name} {$student->last_name}",
                        'email' => $email,
                        'institution_id' => $student->institution_id,
                        'password' => $defaultPasswordHash,
                    ]);

                    if (! static::$suppressEnrollmentNotification) {
                        $user->notify(new EnrollmentNotification($student, $password));
                    }
                } else {
                    $user->update([
                        'name' => "{$student->first_name} {$student->last_name}",
                        'email' => $email,
                        'institution_id' => $student->institution_id,
                    ]);
                }

                $studentRole = Role::where('role_name', 'Student')->first();
                if ($studentRole) {
                    $user->roles()->sync([$studentRole->role_id]);
                }
            }
        });

        static::deleting(function ($student) {
            if ($student->email) {
                $email = strtolower(trim($student->email));
                User::where('email', $email)->orWhere('email', $student->email)->delete();
            }
        });
    }

    protected $fillable = [
        'institution_id',
        'program_id',
        'matric_number',
        'first_name',
        'last_name',
        'gender',
        'date_of_birth',
        'email',
        'phone',
        'blood_group',
        'state',
        'lga',
        'sitting_1_exam_type',
        'sitting_1_exam_number',
        'sitting_1_exam_year',
        'sitting_2_exam_type',
        'sitting_2_exam_number',
        'sitting_2_exam_year',
        'subject_english',
        'subject_mathematics',
        'subject_biology',
        'subject_chemistry',
        'subject_physics',
        'admission_year',
        'batch',
        'entry_level',
        'status',
        'photo_path',
        'signature_path',
        'next_of_kin_name',
        'next_of_kin_relationship',
        'next_of_kin_phone',
        'next_of_kin_address',
    ];

    /**
     * Calculate profile completion percentage based on student-editable fields.
     */
    public function getCompletionPercentageAttribute(): int
    {
        $fields = [
            'phone',
            'blood_group',
            'state',
            'lga',
            'sitting_1_exam_type',
            'sitting_1_exam_number',
            'sitting_1_exam_year',
            'subject_english',
            'subject_mathematics',
            'subject_biology',
            'subject_chemistry',
            'subject_physics',
            'photo_path',
        ];

        $filled = 0;
        foreach ($fields as $field) {
            if (! empty($this->$field)) {
                $filled++;
            }
        }

        return (int) round(($filled / count($fields)) * 100);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? asset('storage/'.$this->photo_path) : null;
    }

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'email', 'email');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function department()
    {
        return $this->hasOneThrough(Department::class, Program::class, 'id', 'id', 'program_id', 'department_id');
    }

    public function courseRegistrations(): HasMany
    {
        return $this->hasMany(CourseRegistration::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    /**
     * Get the student's full name.
     */
    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    /**
     * Accessor for student's current level.
     */
    public function getLevelAttribute(): int
    {
        static $activeSession = null;
        $activeSession ??= AcademicSession::where('status', 'active')->first();

        if ($activeSession) {
            return $this->currentLevel($activeSession);
        }

        return (int) ($this->entry_level ?? 100);
    }

    /**
     * Extract the starting calendar year from an academic session name (e.g. 2025 from "2025/2026").
     */
    public static function sessionStartYear(AcademicSession $session): int
    {
        return (int) explode('/', (string) $session->name)[0];
    }

    /**
     * Extract the trailing single-letter batch suffix from a matriculation number (e.g. 'B' from 'INST/PROG/2025/001/B').
     */
    public static function extractBatchSuffixFromMatricNumber(?string $matricNumber): ?string
    {
        if (! $matricNumber) {
            return null;
        }

        $normalized = strtoupper(trim($matricNumber));

        if (preg_match('/\/([A-Z])$/', $normalized, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Determine whether the student had already entered the institution by the given session.
     */
    public function isEnrolledInSession(AcademicSession $session): bool
    {
        return ! empty($this->admission_year)
            && (int) $this->admission_year <= static::sessionStartYear($session);
    }

    /**
     * Resolve the student's academic level for a given session, or null if not yet enrolled.
     */
    public function levelInSession(AcademicSession $session): ?int
    {
        if (! $this->isEnrolledInSession($session)) {
            return null;
        }

        $yearsElapsed = static::sessionStartYear($session) - (int) $this->admission_year;

        return (int) ($this->entry_level ?? 100) + ($yearsElapsed * 100);
    }

    /**
     * Determine whether the student's calculated level in the session exceeds their program's duration.
     */
    public function exceedsProgramDurationInSession(AcademicSession $session): bool
    {
        $level = $this->levelInSession($session);
        if ($level === null) {
            return false;
        }

        $durationYears = $this->program?->duration_years;
        if (! $durationYears) {
            return false;
        }

        return $level > ((int) $durationYears * 100);
    }

    /**
     * Determine whether the student is eligible to register courses in the given session.
     */
    public function isEligibleForSessionRegistration(AcademicSession $session): bool
    {
        return $this->levelInSession($session) !== null
            && ! $this->exceedsProgramDurationInSession($session);
    }

    /**
     * Calculate the student's current level for a given academic session.
     * Session name format: "YYYY/YYYY" (e.g. "2024/2025").
     */
    public function currentLevel(AcademicSession $session): int
    {
        $sessionStartYear = static::sessionStartYear($session);
        $yearsElapsed = max(0, $sessionStartYear - (int) $this->admission_year);

        return $this->entry_level + ($yearsElapsed * 100);
    }

    /**
     * Calculate the student's level for a given academic session, capped at the program's duration.
     */
    public function cappedLevel(AcademicSession $session): int
    {
        $level = $this->currentLevel($session);
        $durationYears = (int) ($this->program?->duration_years ?? 0);

        if ($durationYears <= 0) {
            return $level;
        }

        return min($level, $durationYears * 100);
    }

    /**
     * Scope a query to only active students.
     */
    public function scopeActive($query)
    {
        return $query->where('students.status', 'active');
    }

    /**
     * Scope a query to active or graduated students (excluding suspended and withdrawn).
     */
    public function scopeActiveOrGraduated($query)
    {
        return $query->whereIn('students.status', ['active', 'graduated']);
    }

    /**
     * Scope a query to students enrolled by the given session and within program duration.
     */
    public function scopeEnrolledInSession($query, AcademicSession $session)
    {
        $sessionStartYear = static::sessionStartYear($session);

        return $query
            ->whereNotNull('admission_year')
            ->whereRaw('CAST(admission_year AS SIGNED) <= ?', [$sessionStartYear])
            ->where(function ($q) use ($sessionStartYear) {
                $q->whereDoesntHave('program', fn ($pq) => $pq->whereNotNull('duration_years'))
                    ->orWhereHas('program', fn ($pq) => $pq->whereRaw(
                        'students.entry_level + (CAST(? AS SIGNED) - CAST(students.admission_year AS SIGNED)) * 100 <= programs.duration_years * 100',
                        [$sessionStartYear]
                    ));
            });
    }

    /**
     * Scope a query to students who are at a specific level in a given session.
     */
    public function scopeAtLevel($query, int|string $level, AcademicSession $session)
    {
        $sessionStartYear = static::sessionStartYear($session);

        return $query
            ->whereNotNull('admission_year')
            ->whereRaw('CAST(admission_year AS SIGNED) <= ?', [$sessionStartYear])
            ->whereRaw('entry_level + (CAST(? AS SIGNED) - CAST(admission_year AS SIGNED)) * 100 = ?', [
                $sessionStartYear,
                (int) $level,
            ]);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * Calculate attendance percentage.
     * If courseId is null, returns overall percentage across all registered courses.
     */
    public function getAttendancePercentage(?int $courseId = null, ?int $sessionId = null, ?int $semesterId = null): int
    {
        $query = $this->attendanceRecords();

        if ($courseId || $sessionId || $semesterId) {
            $query->whereHas('attendance.courseAllocation', function ($q) use ($courseId, $sessionId, $semesterId) {
                if ($courseId) {
                    $q->where('course_id', $courseId);
                }
                if ($sessionId) {
                    $q->where('academic_session_id', $sessionId);
                }
                if ($semesterId) {
                    $q->where('semester_id', $semesterId);
                }
            });
        }

        $totalCount = (clone $query)->count();
        if ($totalCount === 0) {
            return 0;
        }

        $presentCount = $query->where('is_present', '=', true)->count();

        return (int) round(($presentCount / $totalCount) * 100);
    }

    public function studentInvoices(): HasMany
    {
        return $this->hasMany(StudentInvoice::class);
    }

    public function caBlocks(): HasMany
    {
        return $this->hasMany(CaBlock::class);
    }

    public function cbtProfiles(): HasMany
    {
        return $this->hasMany(StudentCbtProfile::class);
    }

    public function cbtResults(): HasMany
    {
        return $this->hasMany(CbtResultStaging::class);
    }

    public function studentPlacements(): HasMany
    {
        return $this->hasMany(StudentPlacement::class);
    }

    public function getActivityModule(): string
    {
        return 'Students';
    }

    public function getActivityLogLabel(): string
    {
        $name = trim("{$this->first_name} {$this->surname}");

        return $name ?: ($this->registration_number ?? $this->matric_number ?? "Student #{$this->id}");
    }
}
