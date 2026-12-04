<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Carbon\Carbon;
use Database\Factories\StaffAttendanceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    /** @use HasFactory<StaffAttendanceFactory> */
    use HasFactory, LogsActivity;

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const ENTRY_QR_SCAN = 'qr_scan';

    public const ENTRY_MANUAL_ADMIN = 'manual_admin';

    protected $fillable = [
        'institution_id',
        'staff_id',
        'user_id',
        'course_allocation_id',
        'combined_allocation_ids',
        'attendance_point_id',
        'date',
        'checked_in_at',
        'duration_hours',
        'checkin_latitude',
        'checkin_longitude',
        'distance_meters',
        'photo_base64',
        'photo_purged_at',
        'status',
        'entry_method',
        'verified_by',
        'verified_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'checked_in_at' => 'datetime',
            'verified_at' => 'datetime',
            'photo_purged_at' => 'datetime',
            'combined_allocation_ids' => 'array',
            'duration_hours' => 'decimal:2',
            'checkin_latitude' => 'float',
            'checkin_longitude' => 'float',
            'distance_meters' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function courseAllocation(): BelongsTo
    {
        return $this->belongsTo(CourseAllocation::class);
    }

    public function attendancePoint(): BelongsTo
    {
        return $this->belongsTo(StaffAttendancePoint::class, 'attendance_point_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Filter records to those eligible for payroll & contact payments.
     */
    public function scopePayable(Builder $query): Builder
    {
        return $query->whereIn($this->qualifyColumn('status'), [self::STATUS_SUBMITTED, self::STATUS_APPROVED]);
    }

    /**
     * Filter records to a specific month, year, and optional 1-based week of the month.
     */
    public function scopeInPeriod(Builder $query, int $month, int $year, ?int $week = null): Builder
    {
        $monthStart = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->endOfDay();

        if ($week !== null && $week >= 1 && $week <= 5) {
            $startDay = (($week - 1) * 7) + 1;
            $daysInMonth = $monthStart->daysInMonth;

            if ($startDay > $daysInMonth) {
                return $query->whereRaw('1 = 0');
            }

            $endDay = min($week * 7, $daysInMonth);
            $monthStart = Carbon::createFromDate($year, $month, $startDay)->startOfDay();
            $monthEnd = Carbon::createFromDate($year, $month, $endDay)->endOfDay();
        }

        return $query->whereBetween($this->qualifyColumn('date'), [$monthStart->toDateString(), $monthEnd->toDateString()]);
    }

    /**
     * Get the 1-based week of month (1..5) for this attendance date.
     */
    public function weekOfMonth(): int
    {
        if (! $this->date) {
            return 1;
        }

        return (int) ceil($this->date->day / 7);
    }

    /**
     * Get all allocation IDs covered by this check-in (primary plus any combined classes).
     *
     * @return array<int, int>
     */
    public function coveredAllocationIds(): array
    {
        $ids = collect([$this->course_allocation_id])
            ->merge($this->combined_allocation_ids ?? [])
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $ids;
    }

    public function getActivityModule(): string
    {
        return 'Staff Attendance';
    }

    public function getActivityLogLabel(): string
    {
        $code = $this->courseAllocation?->course?->course_code ?? "Allocation #{$this->course_allocation_id}";

        return "{$code} ({$this->date?->format('Y-m-d')})";
    }
}
