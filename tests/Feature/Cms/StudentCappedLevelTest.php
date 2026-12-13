<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
});

it('caps displayed level at program duration years without altering raw currentLevel calculation', function (
    int $durationYears,
    int $admissionYear,
    int $expectedRawLevel,
    int $expectedCappedLevel
): void {
    $institution = Institution::factory()->create();
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'duration_years' => $durationYears,
    ]);
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);

    $student = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Amina',
        'last_name' => 'Bello',
        'gender' => 'female',
        'email' => 'amina.bello@example.com',
        'admission_year' => $admissionYear,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    expect($student->currentLevel($session))->toBe($expectedRawLevel)
        ->and($student->cappedLevel($session))->toBe($expectedCappedLevel);
})->with([
    'two-year program beyond duration' => [2, 2022, 500, 200],
    'three-year program beyond duration' => [3, 2022, 500, 300],
    'three-year program within duration' => [3, 2025, 200, 200],
]);

it('caps level on student dashboard and student show page at program maximum level', function (
    int $durationYears,
    int $expectedCappedLevel
): void {
    $institution = Institution::factory()->create();
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'duration_years' => $durationYears,
    ]);
    AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);

    $studentUser = User::factory()->create([
        'institution_id' => $institution->id,
        'email' => 'capped.student@example.com',
    ]);
    $studentUser->roles()->sync([Role::where('role_name', 'Student')->value('role_id')]);

    $student = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Sadiq',
        'last_name' => 'Musa',
        'gender' => 'male',
        'email' => 'capped.student@example.com',
        'matric_number' => 'MAT/2022/001',
        'admission_year' => 2022,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $this->actingAs($studentUser)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee("Level {$expectedCappedLevel}")
        ->assertDontSee('Level 500')
        ->assertDontSee('Level 400');

    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $this->actingAs($admin)
        ->get(route('cms.students.show', $student))
        ->assertSuccessful()
        ->assertSee("{$expectedCappedLevel}L")
        ->assertDontSee('500L')
        ->assertDontSee('400L');
})->with([
    'two-year program caps at 200L' => [2, 200],
    'three-year program caps at 300L' => [3, 300],
]);
