<?php

use App\Models\AcademicSession;
use App\Models\CaResult;
use App\Models\CaTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Result;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
});

function createSuperAdminUser(): User
{
    $superAdmin = User::factory()->create(['institution_id' => null]);
    $superAdmin->roles()->sync([Role::where('role_name', 'Super Admin')->value('role_id')]);

    return $superAdmin;
}

it('allows super admin to view and filter ca tests across institutions and sessions', function (): void {
    $instA = Institution::factory()->create(['name' => 'College Alpha', 'acronym' => 'CAL']);
    $instB = Institution::factory()->create(['name' => 'College Beta', 'acronym' => 'CBT']);

    $session2025 = AcademicSession::create(['name' => '2025/2026', 'status' => 'closed']);
    $session2026 = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);

    $sem2025 = Semester::create(['academic_session_id' => $session2025->id, 'name' => 'first', 'status' => 'closed']);
    $sem2026 = Semester::create(['academic_session_id' => $session2026->id, 'name' => 'first', 'status' => 'active']);

    $deptA = Department::factory()->for($instA)->create();
    $progA = Program::factory()->create(['institution_id' => $instA->id, 'department_id' => $deptA->id]);
    $courseA = Course::factory()->create([
        'institution_id' => $instA->id,
        'department_id' => $deptA->id,
        'program_id' => $progA->id,
        'course_code' => 'CHE101',
        'semester' => 1,
        'level' => 100,
    ]);

    $deptB = Department::factory()->for($instB)->create();
    $progB = Program::factory()->create(['institution_id' => $instB->id, 'department_id' => $deptB->id]);
    $courseB = Course::factory()->create([
        'institution_id' => $instB->id,
        'department_id' => $deptB->id,
        'program_id' => $progB->id,
        'course_code' => 'MLT201',
        'semester' => 1,
        'level' => 200,
    ]);

    CaTest::create([
        'institution_id' => $instA->id,
        'academic_session_id' => $session2026->id,
        'semester_id' => $sem2026->id,
        'course_id' => $courseA->id,
        'title' => 'Alpha Mid-Term CA',
        'test_type' => 'graded',
        'max_attempts' => 1,
        'is_published' => true,
    ]);

    CaTest::create([
        'institution_id' => $instB->id,
        'academic_session_id' => $session2025->id,
        'semester_id' => $sem2025->id,
        'course_id' => $courseB->id,
        'title' => 'Beta Mid-Term CA',
        'test_type' => 'graded',
        'max_attempts' => 1,
        'is_published' => false,
    ]);

    $superAdmin = createSuperAdminUser();
    $this->actingAs($superAdmin);

    $this->get(route('cms.ca-tests.lecturer.index'))
        ->assertSuccessful()
        ->assertSee('Alpha Mid-Term CA')
        ->assertSee('Beta Mid-Term CA');

    Livewire::test('pages::cms.ca-tests.lecturer.index')
        ->assertSee('All Institutions')
        ->assertSee('CAL')
        ->assertSee('CBT')
        ->set('filter_institution_id', (string) $instA->id)
        ->assertSee('Alpha Mid-Term CA')
        ->assertDontSee('Beta Mid-Term CA')
        ->set('filter_institution_id', '')
        ->set('filter_session', (string) $session2025->id)
        ->set('search', 'Mid-Term')
        ->assertSee('Beta Mid-Term CA')
        ->assertDontSee('Alpha Mid-Term CA');
});

it('keeps institutional admin scoped to their own institution on ca tests index', function (): void {
    $instA = Institution::factory()->create(['acronym' => 'CAL']);
    $instB = Institution::factory()->create(['acronym' => 'CBT']);

    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $semester = Semester::create(['academic_session_id' => $session->id, 'name' => 'first', 'status' => 'active']);

    $deptA = Department::factory()->for($instA)->create();
    $progA = Program::factory()->create(['institution_id' => $instA->id, 'department_id' => $deptA->id]);
    $courseA = Course::factory()->create(['institution_id' => $instA->id, 'department_id' => $deptA->id, 'program_id' => $progA->id]);

    $deptB = Department::factory()->for($instB)->create();
    $progB = Program::factory()->create(['institution_id' => $instB->id, 'department_id' => $deptB->id]);
    $courseB = Course::factory()->create(['institution_id' => $instB->id, 'department_id' => $deptB->id, 'program_id' => $progB->id]);

    CaTest::create([
        'institution_id' => $instA->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'course_id' => $courseA->id,
        'title' => 'Alpha Only CA',
    ]);

    CaTest::create([
        'institution_id' => $instB->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'course_id' => $courseB->id,
        'title' => 'Beta Only CA',
    ]);

    $instAdminA = User::factory()->for($instA)->withRole('Institutional Admin')->create();
    $this->actingAs($instAdminA);

    Livewire::test('pages::cms.ca-tests.lecturer.index')
        ->assertDontSee('All Institutions')
        ->set('search', 'Only CA')
        ->assertSee('Alpha Only CA')
        ->assertDontSee('Beta Only CA');
});

it('allows super admin to filter and manage ca test results across institutions and sync scores', function (): void {
    $instA = Institution::factory()->create(['name' => 'College Alpha', 'acronym' => 'CAL']);
    $instB = Institution::factory()->create(['name' => 'College Beta', 'acronym' => 'CBT']);

    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $semester = Semester::create(['academic_session_id' => $session->id, 'name' => 'first', 'status' => 'active']);

    $deptA = Department::factory()->for($instA)->create();
    $progA = Program::factory()->create(['institution_id' => $instA->id, 'department_id' => $deptA->id]);
    $courseA = Course::factory()->create(['institution_id' => $instA->id, 'department_id' => $deptA->id, 'program_id' => $progA->id, 'course_code' => 'ALP101']);

    $deptB = Department::factory()->for($instB)->create();
    $progB = Program::factory()->create(['institution_id' => $instB->id, 'department_id' => $deptB->id]);
    $courseB = Course::factory()->create(['institution_id' => $instB->id, 'department_id' => $deptB->id, 'program_id' => $progB->id, 'course_code' => 'BET101']);

    $testA = CaTest::create([
        'institution_id' => $instA->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'course_id' => $courseA->id,
        'title' => 'Alpha Assessment 1',
        'test_type' => 'graded',
    ]);

    $testB = CaTest::create([
        'institution_id' => $instB->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'course_id' => $courseB->id,
        'title' => 'Beta Assessment 1',
        'test_type' => 'graded',
    ]);

    $studentUserB = User::factory()->create(['institution_id' => $instB->id, 'name' => 'Zainab Ibrahim']);
    $studentB = Student::create([
        'institution_id' => $instB->id,
        'program_id' => $progB->id,
        'first_name' => 'Zainab',
        'last_name' => 'Ibrahim',
        'gender' => 'female',
        'email' => $studentUserB->email,
        'matric_number' => 'BET/2026/010',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    CaResult::create([
        'ca_test_id' => $testB->id,
        'student_id' => $studentB->id,
        'total_score' => 18,
        'normalized_score' => 24,
        'attempt_count' => 1,
    ]);

    $superAdmin = createSuperAdminUser();
    $this->actingAs($superAdmin);

    Livewire::test('pages::cms.ca-tests.lecturer.results')
        ->assertSee('All Institutions')
        ->set('institution_id', (string) $instB->id)
        ->set('session_id', (string) $session->id)
        ->assertSee('Beta Assessment 1')
        ->assertDontSee('Alpha Assessment 1')
        ->set('course_id', $courseB->id)
        ->set('test_id', $testB->id)
        ->assertSee('Zainab Ibrahim')
        ->assertSee('BET/2026/010')
        ->assertSee('24.00 / 30')
        ->call('syncResults');

    expect(Result::where('student_id', $studentB->id)->where('course_id', $courseB->id)->first())
        ->not->toBeNull()
        ->institution_id->toBe($instB->id)
        ->ca_score->toBe('24.00');
});

it('allows super admin to create a ca test for any institution and manage questions, access, and leaderboards', function (): void {
    $instB = Institution::factory()->create(['name' => 'College Beta', 'acronym' => 'CBT']);
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $semester = Semester::create(['academic_session_id' => $session->id, 'name' => 'first', 'status' => 'active']);
    $deptB = Department::factory()->for($instB)->create();
    $progB = Program::factory()->create(['institution_id' => $instB->id, 'department_id' => $deptB->id]);
    $courseB = Course::factory()->create([
        'institution_id' => $instB->id,
        'department_id' => $deptB->id,
        'program_id' => $progB->id,
        'course_code' => 'NSC101',
        'semester' => 1,
        'level' => 100,
    ]);

    $superAdmin = createSuperAdminUser();
    $this->actingAs($superAdmin);

    Livewire::test('pages::cms.ca-tests.lecturer.create')
        ->assertSee('All Institutions')
        ->set('institution_id', (string) $instB->id)
        ->set('academic_session_id', (string) $session->id)
        ->set('course_id', (string) $courseB->id)
        ->set('title', 'Super Created CA Test')
        ->set('test_type', 'graded')
        ->call('save')
        ->assertHasNoErrors();

    $createdTest = CaTest::where('title', 'Super Created CA Test')->first();
    expect($createdTest)->not->toBeNull()
        ->and((int) $createdTest->institution_id)->toBe($instB->id)
        ->and((int) $createdTest->semester_id)->toBe($semester->id);

    Livewire::test('pages::cms.ca-tests.lecturer.questions')
        ->set('institution_id', (string) $instB->id)
        ->assertSee('Super Created CA Test')
        ->set('test_id', $createdTest->id)
        ->assertSee('Questions for Super Created CA Test');

    Livewire::test('pages::cms.ca-tests.lecturer.access')
        ->set('institution_id', (string) $instB->id)
        ->assertSee('Super Created CA Test')
        ->set('test_id', $createdTest->id)
        ->assertSee('Registered Students for Super Created CA Test');

    Livewire::test('pages::cms.ca-tests.lecturer.leaderboard')
        ->assertSee('All Institutions')
        ->set('institution_id', (string) $instB->id)
        ->set('tab', 'academic')
        ->assertSee('NSC101');
});
