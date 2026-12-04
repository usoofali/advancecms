<?php

namespace Database\Factories;

use App\Models\Institution;
use App\Models\StaffAttendancePoint;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StaffAttendancePoint>
 */
class StaffAttendancePointFactory extends Factory
{
    public function definition(): array
    {
        return [
            'institution_id' => Institution::factory(),
            'department_id' => null,
            'name' => fake()->randomElement(['Main Lecture Hall', 'ICT Laboratory', 'Block A Auditorium']),
            'token' => Str::random(40),
            'latitude' => 12.1702400,
            'longitude' => 6.6589300,
            'radius_meters' => 100,
            'is_active' => true,
            'created_by' => null,
        ];
    }
}
