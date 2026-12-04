<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Database\Factories\StaffAttendancePointFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffAttendancePoint extends Model
{
    /** @use HasFactory<StaffAttendancePointFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'institution_id',
        'department_id',
        'name',
        'token',
        'latitude',
        'longitude',
        'radius_meters',
        'is_active',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_meters' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function staffAttendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class, 'attendance_point_id');
    }

    /**
     * Compute Haversine ground distance in meters from the given coordinates to this QR station.
     */
    public function distanceInMeters(float $latitude, float $longitude): int
    {
        $earthRadiusMeters = 6371000.0;
        $latFrom = deg2rad((float) $this->latitude);
        $lonFrom = deg2rad((float) $this->longitude);
        $latTo = deg2rad($latitude);
        $lonTo = deg2rad($longitude);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(
            pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)
        ));

        return (int) round($angle * $earthRadiusMeters);
    }

    /**
     * Determine whether coordinates fall inside this QR station's geofence radius.
     */
    public function isWithinRadius(float $latitude, float $longitude): bool
    {
        return $this->distanceInMeters($latitude, $longitude) <= $this->radius_meters;
    }

    public function publicScanUrl(): string
    {
        return route('staff-attendance.scan', ['token' => $this->token]);
    }

    public function qrImageUrl(int $size = 320): string
    {
        return 'https://api.qrserver.com/v1/create-qr-code/?size='.$size.'x'.$size.'&data='.urlencode($this->publicScanUrl());
    }

    public function getActivityModule(): string
    {
        return 'Staff Attendance';
    }

    public function getActivityLogLabel(): string
    {
        return $this->name ?: "QR Point #{$this->id}";
    }
}
