<?php

use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\CourseAllocation;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffAttendancePoint;
use App\Models\User;
use App\Services\PayrollCalculator;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

function validSampleSelfie(): string
{
    return 'data:image/jpeg;base64,'.base64_encode(str_repeat('A', 64));
}

function createQrLecturer(Institution $institution, string $email = 'lecturer@school.test', string $phone = '08012345678'): Staff
{
    $roleId = Role::where('role_name', 'Lecturer')->value('role_id');

    $staff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'role_id' => $roleId,
        'first_name' => 'Amina',
        'last_name' => 'Bello',
        'email' => $email,
        'phone' => $phone,
        'staff_number' => 'STF/2026/001',
        'status' => 'active',
        'attendance_allowance' => 2000,
    ]);

    $staff->user->update(['password' => Hash::make('secret-pass')]);

    return $staff->fresh('user');
}

it('enforces geolocation proximity on public QR check-in endpoints', function (): void {
    $institution = Institution::factory()->create();
    $point = StaffAttendancePoint::factory()->create([
        'institution_id' => $institution->id,
        'name' => 'Main Lecture Hall',
        'latitude' => 12.1702400,
        'longitude' => 6.6589300,
        'radius_meters' => 100,
        'is_active' => true,
    ]);

    $this->get(route('staff-attendance.scan', ['token' => $point->token]))
        ->assertSuccessful();

    $this->getJson("/api/public/staff-attendance/{$point->token}")
        ->assertSuccessful()
        ->assertJson([
            'name' => 'Main Lecture Hall',
            'is_active' => true,
            'radius_meters' => 100,
        ]);

    // Coordinates ~1km away -> outside geofence
    $this->postJson("/api/public/staff-attendance/{$point->token}/verify-location", [
        'latitude' => 12.1802400,
        'longitude' => 6.6589300,
    ])
        ->assertSuccessful()
        ->assertJson(['within_range' => false]);

    // Lookup from outside geofence is blocked (403)
    $this->postJson("/api/public/staff-attendance/{$point->token}/lookup", [
        'identifier' => 'lecturer@school.test',
        'latitude' => 12.1802400,
        'longitude' => 6.6589300,
    ])
        ->assertForbidden()
        ->assertJson(['within_range' => false]);

    // Coordinates ~10m away -> within geofence
    $this->postJson("/api/public/staff-attendance/{$point->token}/verify-location", [
        'latitude' => 12.1703000,
        'longitude' => 6.6589300,
    ])
        ->assertSuccessful()
        ->assertJson(['within_range' => true]);
});

it('identifies staff by phone/email/staff ID, validates password and selfie, prevents duplicate same-day course check-in, and records single contact', function (): void {
    $institution = Institution::factory()->create();
    $dept = Department::factory()->for($institution)->create();

    $oldSession = AcademicSession::factory()->create(['name' => '2024/2025', 'status' => 'closed']);
    $activeSession = AcademicSession::factory()->create(['name' => '2026/2027', 'status' => 'active']);
    $semester = Semester::factory()->create(['academic_session_id' => $activeSession->id, 'name' => 'first']);

    $course1 = Course::factory()->create(['institution_id' => $institution->id, 'department_id' => $dept->id, 'course_code' => 'CHE 101', 'credit_unit' => 2]);
    $course2 = Course::factory()->create(['institution_id' => $institution->id, 'department_id' => $dept->id, 'course_code' => 'CHE 102', 'credit_unit' => 3]);
    $oldCourse = Course::factory()->create(['institution_id' => $institution->id, 'department_id' => $dept->id, 'course_code' => 'OLD 001']);

    $staff = createQrLecturer($institution, 'amina@school.test', '08012345678');

    $alloc1 = CourseAllocation::create([
        'institution_id' => $institution->id,
        'user_id' => $staff->user->id,
        'course_id' => $course1->id,
        'academic_session_id' => $activeSession->id,
        'semester_id' => $semester->id,
    ]);
    $alloc2 = CourseAllocation::create([
        'institution_id' => $institution->id,
        'user_id' => $staff->user->id,
        'course_id' => $course2->id,
        'academic_session_id' => $activeSession->id,
        'semester_id' => $semester->id,
    ]);
    $oldAlloc = CourseAllocation::create([
        'institution_id' => $institution->id,
        'user_id' => $staff->user->id,
        'course_id' => $oldCourse->id,
        'academic_session_id' => $oldSession->id,
        'semester_id' => $semester->id,
    ]);

    $point = StaffAttendancePoint::factory()->create([
        'institution_id' => $institution->id,
        'latitude' => 12.1702400,
        'longitude' => 6.6589300,
        'radius_meters' => 150,
    ]);

    // Lookup via international phone format matches local 080... and shows only active-session courses
    $lookup = $this->postJson("/api/public/staff-attendance/{$point->token}/lookup", [
        'identifier' => '+2348012345678',
        'latitude' => 12.1702500,
        'longitude' => 6.6589300,
    ])->assertSuccessful();

    $returnedIds = collect($lookup->json('allocations'))->pluck('id')->all();
    expect($returnedIds)->toContain($alloc1->id, $alloc2->id)
        ->not->toContain($oldAlloc->id);

    // Lookup also works via Staff ID
    $this->postJson("/api/public/staff-attendance/{$point->token}/lookup", [
        'identifier' => 'STF/2026/001',
        'latitude' => 12.1702500,
        'longitude' => 6.6589300,
    ])->assertSuccessful();

    // Wrong password rejected
    $this->postJson("/api/public/staff-attendance/{$point->token}/check-in", [
        'staff_id' => $staff->id,
        'course_allocation_id' => $alloc1->id,
        'duration_hours' => 1,
        'password' => 'wrong-password',
        'photo_base64' => validSampleSelfie(),
        'latitude' => 12.1702500,
        'longitude' => 6.6589300,
    ])->assertUnprocessable();

    // Invalid duration (e.g. 3h) rejected — strictly 1 or 2 hours
    $this->postJson("/api/public/staff-attendance/{$point->token}/check-in", [
        'staff_id' => $staff->id,
        'course_allocation_id' => $alloc1->id,
        'duration_hours' => 3,
        'password' => 'secret-pass',
        'photo_base64' => validSampleSelfie(),
        'latitude' => 12.1702500,
        'longitude' => 6.6589300,
    ])->assertUnprocessable();

    // Valid combined check-in (alloc1 primary + alloc2 combined, 2 hours, valid password + compressed selfie)
    $this->postJson("/api/public/staff-attendance/{$point->token}/check-in", [
        'staff_id' => $staff->id,
        'course_allocation_id' => $alloc1->id,
        'combined_allocation_ids' => [$alloc2->id],
        'duration_hours' => 2,
        'password' => 'secret-pass',
        'photo_base64' => validSampleSelfie(),
        'latitude' => 12.1702500,
        'longitude' => 6.6589300,
    ])
        ->assertCreated()
        ->assertJsonPath('attendance.monthly_contacts', 1)
        ->assertJsonPath('attendance.duration_hours', 2);

    expect(StaffAttendance::count())->toBe(1);

    // Same-day duplicate on EITHER primary or combined course is blocked
    $this->postJson("/api/public/staff-attendance/{$point->token}/check-in", [
        'staff_id' => $staff->id,
        'course_allocation_id' => $alloc2->id,
        'duration_hours' => 1,
        'password' => 'secret-pass',
        'photo_base64' => validSampleSelfie(),
        'latitude' => 12.1702500,
        'longitude' => 6.6589300,
    ])->assertUnprocessable();
});

it('disconnects PayrollCalculator from student Attendance and computes metrics from StaffAttendance', function (): void {
    $institution = Institution::factory()->create();
    $dept = Department::factory()->for($institution)->create();
    $course = Course::factory()->create(['institution_id' => $institution->id, 'department_id' => $dept->id, 'credit_unit' => 3]);
    $staff = createQrLecturer($institution);

    $allocation = CourseAllocation::factory()->create([
        'institution_id' => $institution->id,
        'user_id' => $staff->user->id,
        'course_id' => $course->id,
    ]);

    // Student class roll-call records must NOT credit lecturer contacts
    Attendance::factory()->count(3)->create([
        'institution_id' => $institution->id,
        'course_allocation_id' => $allocation->id,
        'date' => '2026-12-03',
        'status' => 'submitted',
        'is_combined_child' => false,
    ]);

    $calculator = app(PayrollCalculator::class);
    $zeroMetrics = $calculator->computeContactMetrics($staff, $institution->id, 12, 2026);
    expect($zeroMetrics['contacts_count'])->toBe(0);

    // 1 submitted (2h) + 1 approved (1h) + 1 rejected (2h, excluded) => 2 contacts, 3.0 hours, 6 credit units, 9 weighted hour units
    StaffAttendance::factory()->create([
        'institution_id' => $institution->id,
        'staff_id' => $staff->id,
        'user_id' => $staff->user->id,
        'course_allocation_id' => $allocation->id,
        'date' => '2026-12-02',
        'duration_hours' => 2,
        'status' => StaffAttendance::STATUS_SUBMITTED,
    ]);
    StaffAttendance::factory()->create([
        'institution_id' => $institution->id,
        'staff_id' => $staff->id,
        'user_id' => $staff->user->id,
        'course_allocation_id' => $allocation->id,
        'date' => '2026-12-03',
        'duration_hours' => 1,
        'status' => StaffAttendance::STATUS_APPROVED,
    ]);
    StaffAttendance::factory()->create([
        'institution_id' => $institution->id,
        'staff_id' => $staff->id,
        'user_id' => $staff->user->id,
        'course_allocation_id' => $allocation->id,
        'date' => '2026-12-04',
        'duration_hours' => 2,
        'status' => StaffAttendance::STATUS_REJECTED,
    ]);

    $metrics = $calculator->computeContactMetrics($staff, $institution->id, 12, 2026);
    expect($metrics['contacts_count'])->toBe(2)
        ->and($metrics['hours_total'])->toEqual(3.0)
        ->and($metrics['credit_units_total'])->toEqual(6.0)
        ->and($metrics['weighted_hour_units'])->toEqual(9.0);
});

it('supports weekly/monthly management, selfie purge command, and personal lecturer history', function (): void {
    $institution = Institution::factory()->create();
    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create();
    $staff = createQrLecturer($institution);
    $allocation = CourseAllocation::factory()->create([
        'institution_id' => $institution->id,
        'user_id' => $staff->user->id,
    ]);

    $week1Record = StaffAttendance::factory()->create([
        'institution_id' => $institution->id,
        'staff_id' => $staff->id,
        'user_id' => $staff->user->id,
        'course_allocation_id' => $allocation->id,
        'date' => '2026-12-02', // Week 1
        'duration_hours' => 1,
        'photo_base64' => validSampleSelfie(),
        'status' => StaffAttendance::STATUS_SUBMITTED,
    ]);

    $lastMonthRecord = StaffAttendance::factory()->create([
        'institution_id' => $institution->id,
        'staff_id' => $staff->id,
        'user_id' => $staff->user->id,
        'course_allocation_id' => $allocation->id,
        'date' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
        'duration_hours' => 2,
        'photo_base64' => validSampleSelfie(),
        'status' => StaffAttendance::STATUS_APPROVED,
    ]);

    // Admin management + week filtering
    $this->actingAs($admin);
    $statsWeek1 = Livewire::test('pages::cms.attendance.staff-manage')
        ->set('month', '12')
        ->set('year', '2026')
        ->set('week', '1')
        ->instance()
        ->stats;

    expect($statsWeek1['contacts'])->toBe(1);

    // Purge photos command clears old photo_base64 without deleting the record
    $this->artisan('staff-attendance:purge-photos --months=1')->assertSuccessful();

    expect($lastMonthRecord->fresh()->photo_base64)->toBeNull()
        ->and($lastMonthRecord->fresh()->photo_purged_at)->not->toBeNull();

    // Lecturer history view & authorization
    $this->actingAs($staff->user);
    Livewire::test('pages::cms.attendance.staff-manage')->assertForbidden();
    Livewire::test('pages::cms.attendance.staff-history')->assertSuccessful();

    // Super Admin without a linked Staff row renders cleanly without querying staff_attendances
    $superAdmin = User::factory()->withRole('Super Admin')->create();
    $this->actingAs($superAdmin);
    Livewire::test('pages::cms.attendance.staff-history')->assertSuccessful();

    // Dashboard sidebar renders Lecturer Payment Rates link and manages lecturer rates cleanly
    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee('Lecturer Payment Rates');

    $this->actingAs($admin);
    Livewire::test('pages::cms.attendance.manage-payments')
        ->call('openEditRateModal', $staff->id)
        ->set('new_rate', 3500)
        ->call('updateRate')
        ->assertHasNoErrors();

    expect($staff->fresh()->attendance_allowance)->toEqual(3500.0);
});
