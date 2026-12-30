<?php

use App\Models\AcademicSession;
use App\Models\CbtPinAccessControl;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Program;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentCbtProfile;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

test('unauthorized roles cannot access bulk exam cards pages while authorized roles can', function (): void {
    $institution = Institution::factory()->create(['acronym' => 'COH']);
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->for($institution)->for($department)->create();

    Student::$suppressEnrollmentNotification = true;

    try {
        $student = Student::factory()->create([
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'email' => 'student.exam@example.com',
            'status' => 'active',
        ]);
    } finally {
        Student::$suppressEnrollmentNotification = false;
    }

    $studentUser = User::where('email', $student->email)->firstOrFail();

    $lecturer = User::factory()->create(['institution_id' => $institution->id]);
    $lecturer->roles()->sync([Role::where('role_name', 'Lecturer')->firstOrFail()->role_id]);

    $examOfficer = User::factory()->create(['institution_id' => $institution->id]);
    $examOfficer->roles()->sync([Role::where('role_name', 'Exam Officer')->firstOrFail()->role_id]);

    $this->actingAs($studentUser)->get(route('cms.students.bulk-exam-cards'))->assertForbidden();
    $this->actingAs($studentUser)->get(route('cms.students.bulk-exam-cards.print'))->assertForbidden();

    $this->actingAs($lecturer)->get(route('cms.students.bulk-exam-cards'))->assertForbidden();
    $this->actingAs($lecturer)->get(route('cms.students.bulk-exam-cards.print'))->assertForbidden();

    $this->actingAs($examOfficer)->get(route('cms.students.bulk-exam-cards'))->assertOk();
    $this->actingAs($examOfficer)->get(route('cms.students.bulk-exam-cards.print'))->assertOk();
});

test('bulk exam card generator filters active cleared registered students, sorts by batch and serial, and prints with dynamic filename', function (): void {
    $institution = Institution::factory()->create(['name' => 'College of Health', 'acronym' => 'COH']);
    $department = Department::factory()->for($institution)->create(['name' => 'Community Health']);
    $program = Program::factory()->for($institution)->for($department)->create([
        'name' => 'Diploma in Community Health',
        'acronym' => 'DCH',
        'duration_years' => 3,
    ]);

    $session = AcademicSession::factory()->create(['name' => '2025/2026', 'status' => 'active']);
    $semester = Semester::create([
        'academic_session_id' => $session->id,
        'name' => 'first',
    ]);

    $course = Course::create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $program->id,
        'course_code' => 'CHE101',
        'title' => 'Introduction to Community Health',
        'credit_unit' => 3,
        'level' => 100,
        'semester' => 1,
        'status' => 'active',
    ]);

    $admin = User::factory()->create(['institution_id' => $institution->id]);
    $admin->roles()->sync([Role::where('role_name', 'Institutional Admin')->firstOrFail()->role_id]);

    Student::$suppressEnrollmentNotification = true;

    try {
        $batchB10 = Student::factory()->create([
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'matric_number' => 'COH/DCH/2025/010/B',
            'admission_year' => '2025',
            'entry_level' => 100,
            'batch' => 'B',
            'status' => 'active',
            'email' => 'b10@example.com',
        ]);
        $batchB02 = Student::factory()->create([
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'matric_number' => 'COH/DCH/2025/002/B',
            'admission_year' => '2025',
            'entry_level' => 100,
            'batch' => 'B',
            'status' => 'active',
            'email' => 'b02@example.com',
        ]);
        $batchA01 = Student::factory()->create([
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'matric_number' => 'COH/DCH/2025/001',
            'admission_year' => '2025',
            'entry_level' => 100,
            'batch' => null,
            'status' => 'active',
            'email' => 'a01@example.com',
        ]);
        $unregistered = Student::factory()->create([
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'matric_number' => 'COH/DCH/2025/003',
            'admission_year' => '2025',
            'entry_level' => 100,
            'batch' => 'A',
            'status' => 'active',
            'email' => 'unreg@example.com',
        ]);
        $suspended = Student::factory()->create([
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'matric_number' => 'COH/DCH/2025/004',
            'admission_year' => '2025',
            'entry_level' => 100,
            'batch' => 'A',
            'status' => 'suspended',
            'email' => 'susp@example.com',
        ]);
    } finally {
        Student::$suppressEnrollmentNotification = false;
    }

    foreach ([$batchB10, $batchB02, $batchA01, $suspended] as $registeredStudent) {
        CourseRegistration::create([
            'student_id' => $registeredStudent->id,
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'semester_id' => $semester->id,
            'is_carryover' => false,
        ]);
    }

    // Unlock CBT PIN for this program
    CbtPinAccessControl::create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'program_id' => $program->id,
        'is_unlocked' => true,
        'unlocked_by' => $admin->id,
        'unlocked_at' => now(),
    ]);

    // 1. Admin preview page shows active students only (excludes suspended), marks unregistered as excluded
    Livewire::actingAs($admin)
        ->test('pages::cms.students.bulk-exam-cards')
        ->set('program_id', $program->id)
        ->set('level', '100')
        ->assertSee('COH/DCH/2025/001')
        ->assertSee('COH/DCH/2025/002/B')
        ->assertSee('COH/DCH/2025/010/B')
        ->assertSee('COH/DCH/2025/003')
        ->assertSee('No courses registered')
        ->assertDontSee('COH/DCH/2025/004');

    // 2. Print page renders only eligible active registered students sorted Batch A -> Batch B (serial 002 before 010)
    $response = $this->actingAs($admin)
        ->get(route('cms.students.bulk-exam-cards.print', [
            'session_id' => $session->id,
            'semester_id' => $semester->id,
            'institution_id' => $institution->id,
            'department_id' => $department->id,
            'program_id' => $program->id,
            'level' => '100',
        ]));

    $response
        ->assertOk()
        ->assertSee('data-print-title="Exam-Cards_COH_Community-Health_DCH_100L_2025-2026_First-Semester"', false)
        ->assertSeeInOrder([
            'COH/DCH/2025/001',
            'COH/DCH/2025/002/B',
            'COH/DCH/2025/010/B',
        ])
        ->assertDontSee('COH/DCH/2025/003')
        ->assertDontSee('COH/DCH/2025/004')
        ->assertSee('CHE101');

    // Auto-generated CBT PIN profiles exist for all 3 printed students
    expect(StudentCbtProfile::whereIn('student_id', [$batchA01->id, $batchB02->id, $batchB10->id])->count())->toBe(3);

    // 3. Batch-specific filter (Batch B only)
    $this->actingAs($admin)
        ->get(route('cms.students.bulk-exam-cards.print', [
            'session_id' => $session->id,
            'semester_id' => $semester->id,
            'program_id' => $program->id,
            'level' => '100',
            'batch' => 'B',
        ]))
        ->assertOk()
        ->assertSeeInOrder(['COH/DCH/2025/002/B', 'COH/DCH/2025/010/B'])
        ->assertDontSee('COH/DCH/2025/001');

    // 4. Unpaid exam-required invoice blocks student when only_cleared=1, allowed when only_cleared=0
    $invoice = Invoice::create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'department_id' => $department->id,
        'program_id' => $program->id,
        'level' => '100',
        'title' => '100L Exam Fee',
        'category' => 'registration',
        'status' => 'published',
        'is_required_for_exams' => true,
        'due_date' => now()->addMonth(),
        'created_by' => $admin->id,
    ]);
    InvoiceItem::create([
        'invoice_id' => $invoice->id,
        'item_name' => 'Exam Fee',
        'amount' => 10000,
    ]);

    $this->actingAs($admin)
        ->get(route('cms.students.bulk-exam-cards.print', [
            'session_id' => $session->id,
            'semester_id' => $semester->id,
            'program_id' => $program->id,
            'level' => '100',
            'only_cleared' => '1',
        ]))
        ->assertOk()
        ->assertSee('No Eligible Examination Cards Found');

    $this->actingAs($admin)
        ->get(route('cms.students.bulk-exam-cards.print', [
            'session_id' => $session->id,
            'semester_id' => $semester->id,
            'program_id' => $program->id,
            'level' => '100',
            'only_cleared' => '0',
        ]))
        ->assertOk()
        ->assertSeeInOrder(['COH/DCH/2025/001', 'COH/DCH/2025/002/B', 'COH/DCH/2025/010/B']);
});

test('individual and bulk exam cards block non-active students (suspended, graduated, withdrawn)', function (): void {
    $institution = Institution::factory()->create(['acronym' => 'COH']);
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->for($institution)->for($department)->create(['duration_years' => 3]);
    $session = AcademicSession::factory()->create(['name' => '2025/2026', 'status' => 'active']);
    $semester = Semester::create(['academic_session_id' => $session->id, 'name' => 'first']);
    $course = Course::create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $program->id,
        'course_code' => 'CHE102',
        'title' => 'Health Ethics',
        'credit_unit' => 2,
        'level' => 100,
        'semester' => 1,
        'status' => 'active',
    ]);

    $admin = User::factory()->create(['institution_id' => $institution->id]);
    $admin->roles()->sync([Role::where('role_name', 'Institutional Admin')->firstOrFail()->role_id]);

    Student::$suppressEnrollmentNotification = true;

    try {
        $graduated = Student::factory()->create([
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'matric_number' => 'COH/DCH/2025/050',
            'admission_year' => '2025',
            'entry_level' => 100,
            'status' => 'graduated',
            'email' => 'grad@example.com',
        ]);
        $withdrawn = Student::factory()->create([
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'matric_number' => 'COH/DCH/2025/051',
            'admission_year' => '2025',
            'entry_level' => 100,
            'status' => 'withdrawn',
            'email' => 'withdrawn@example.com',
        ]);
    } finally {
        Student::$suppressEnrollmentNotification = false;
    }

    foreach ([$graduated, $withdrawn] as $st) {
        CourseRegistration::create([
            'student_id' => $st->id,
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'semester_id' => $semester->id,
            'is_carryover' => false,
        ]);
    }

    // Bulk print excludes graduated & withdrawn
    $this->actingAs($admin)
        ->get(route('cms.students.bulk-exam-cards.print', [
            'session_id' => $session->id,
            'semester_id' => $semester->id,
            'program_id' => $program->id,
            'level' => '100',
        ]))
        ->assertOk()
        ->assertSee('No Eligible Examination Cards Found')
        ->assertDontSee('COH/DCH/2025/050')
        ->assertDontSee('COH/DCH/2025/051');

    // Individual exam card blocks non-active student and does not generate a CBT profile
    $this->actingAs($admin)
        ->get(route('cms.students.exam-card', [
            'student' => $graduated->id,
            'session' => $session->id,
            'semester' => $semester->id,
        ]))
        ->assertOk()
        ->assertSee('Examination Card Unavailable')
        ->assertDontSee('Student Examination Card');

    expect(StudentCbtProfile::where('student_id', $graduated->id)->exists())->toBeFalse();
});

test('bulk exam cards shows batch filter only when academic session has batches and places institution before session', function (): void {
    $institution = Institution::factory()->create(['name' => 'Alpha College', 'acronym' => 'AC']);
    $superAdmin = User::factory()->create(['institution_id' => $institution->id]);
    $superAdmin->roles()->sync([Role::where('role_name', 'Super Admin')->firstOrFail()->role_id]);

    $sessionWithoutBatches = AcademicSession::factory()->create([
        'name' => '2024/2025',
        'status' => 'active',
        'has_batches' => false,
    ]);
    Semester::create(['academic_session_id' => $sessionWithoutBatches->id, 'name' => 'first']);

    $sessionWithBatches = AcademicSession::factory()->create([
        'name' => '2025/2026',
        'status' => 'closed',
        'has_batches' => true,
        'batches' => ['A', 'B'],
    ]);
    Semester::create(['academic_session_id' => $sessionWithBatches->id, 'name' => 'first']);

    Livewire::actingAs($superAdmin)
        ->test('pages::cms.students.bulk-exam-cards')
        ->assertSeeInOrder(['All Institutions', 'Academic Session'])
        ->assertDontSee('All Batches')
        ->set('session_id', $sessionWithBatches->id)
        ->assertSee('All Batches')
        ->set('batch', 'B')
        ->set('session_id', $sessionWithoutBatches->id)
        ->assertSet('batch', '')
        ->assertDontSee('All Batches');
});
