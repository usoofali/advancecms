<?php

namespace Database\Factories;

use App\Models\CourseAllocation;
use App\Models\Institution;
use App\Models\Staff;
use App\Models\StaffAttendance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffAttendance>
 */
class StaffAttendanceFactory extends Factory
{
    public function definition(): array
    {
        $date = fake()->date();

        return [
            'institution_id' => Institution::factory(),
            'staff_id' => Staff::factory(),
            'user_id' => null,
            'course_allocation_id' => CourseAllocation::factory(),
            'combined_allocation_ids' => null,
            'attendance_point_id' => null,
            'date' => $date,
            'checked_in_at' => now(),
            'duration_hours' => 1.00,
            'checkin_latitude' => 12.1702400,
            'checkin_longitude' => 6.6589300,
            'distance_meters' => 15,
            'photo_base64' => null,
            'photo_purged_at' => null,
            'status' => StaffAttendance::STATUS_SUBMITTED,
            'entry_method' => StaffAttendance::ENTRY_QR_SCAN,
            'verified_by' => null,
            'verified_at' => null,
            'notes' => null,
        ];
    }
}
