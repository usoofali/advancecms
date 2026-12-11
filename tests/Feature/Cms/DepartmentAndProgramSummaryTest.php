<?php

use App\Models\AcademicSession;
use App\Models\Applicant;
use App\Models\ApplicationForm;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Permission;
use App\Models\Program;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
    Notification::fake();
});

it('displays department summary metrics, leadership, programs, courses, and student breakdown', function (): void {
    $institution = Institution::factory()->create(['name' => 'Summit College', 'acronym' => 'SUM']);
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);

    $hodStaff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'first_name' => 'Amina',
        'last_name' => 'Musa',
        'email' => 'amina.musa@example.com',
    ]);

    $department = Department::factory()->for($institution)->create([
        'name' => 'Community Health',
        'faculty' => 'School of Allied Health',
        'hod_id' => $hodStaff->id,
        'max_session_units' => 28,
        'status' => 'active',
    ]);

    $secretary = User::factory()->for($institution)->withRole('Academic Secretary')->create(['name' => 'Chidi Obi']);
    $secretary->assignScopedRole('Academic Secretary', $department);

    $programActive = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Community Health Extension',
        'acronym' => 'CHEW',
        'duration_years' => 3,
        'award_type' => 'diploma',
        'status' => 'active',
    ]);

    $programInactive = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Junior Community Health',
        'acronym' => 'JCHEW',
        'duration_years' => 2,
        'award_type' => 'certificate',
        'status' => 'inactive',
    ]);

    Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $programActive->id,
        'course_code' => 'CHE101',
        'title' => 'Primary Health Foundations',
        'credit_unit' => 3,
        'level' => 100,
        'semester' => 1,
        'course_type' => 'core',
        'status' => 'active',
    ]);

    Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => null,
        'course_code' => 'GNS102',
        'title' => 'Communication Skills',
        'credit_unit' => 2,
        'level' => 100,
        'semester' => 2,
        'course_type' => 'elective',
        'status' => 'active',
    ]);

    Student::create([
        'institution_id' => $institution->id,
        'program_id' => $programActive->id,
        'first_name' => 'Zainab',
        'last_name' => 'Bello',
        'gender' => 'female',
        'email' => 'zainab@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    Student::create([
        'institution_id' => $institution->id,
        'program_id' => $programInactive->id,
        'first_name' => 'Tunde',
        'last_name' => 'Bakare',
        'gender' => 'male',
        'email' => 'tunde@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
        'status' => 'graduated',
    ]);

    $superAdmin = User::factory()->withRole('Super Admin')->create(['institution_id' => null]);

    $this->actingAs($superAdmin);

    $this->get(route('cms.departments.index'))
        ->assertSuccessful()
        ->assertSee(route('cms.departments.show', $department), false);

    $this->get(route('cms.departments.show', $department))
        ->assertSuccessful()
        ->assertSeeText('Community Health')
        ->assertSeeText('School of Allied Health')
        ->assertSeeText('Amina Musa')
        ->assertSeeText('Chidi Obi')
        ->assertSeeText('Community Health Extension')
        ->assertSeeText('Junior Community Health')
        ->assertSeeText('CHE101')
        ->assertSeeText('GNS102')
        ->assertSeeText('100 Level')
        ->assertSeeText($session->name);
});

it('displays program summary with courses, students, applicants, registrations, and supports result lock toggle', function (): void {
    $institution = Institution::factory()->create(['name' => 'Summit College', 'acronym' => 'SUM']);
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $semester = Semester::create(['academic_session_id' => $session->id, 'name' => 'first', 'status' => 'active']);

    $department = Department::factory()->for($institution)->create([
        'name' => 'Medical Laboratory',
        'max_session_units' => 26,
    ]);

    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Medical Lab Technician',
        'acronym' => 'MLT',
        'duration_years' => 3,
        'award_type' => 'diploma',
        'status' => 'active',
        'results_locked' => false,
    ]);

    $directCourse = Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $program->id,
        'course_code' => 'MLT101',
        'title' => 'Haematology Basics',
        'credit_unit' => 3,
        'level' => 100,
        'semester' => 1,
        'status' => 'active',
    ]);

    $pivotCourse = Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => null,
        'course_code' => 'BIO102',
        'title' => 'General Microbiology',
        'credit_unit' => 2,
        'level' => 100,
        'semester' => 2,
        'status' => 'active',
    ]);
    $program->courses()->attach($pivotCourse->id, ['level' => 100, 'semester' => 2, 'status' => 'active']);

    $student = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Sadiq',
        'last_name' => 'Usman',
        'gender' => 'male',
        'email' => 'sadiq@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    CourseRegistration::create([
        'student_id' => $student->id,
        'course_id' => $directCourse->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'status' => 'registered',
    ]);

    $applicationForm = ApplicationForm::create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'name' => 'MLT Admission Form',
        'amount' => 10000,
        'is_active' => true,
    ]);

    Applicant::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'application_form_id' => $applicationForm->id,
        'application_number' => 'APP-2026-001',
        'full_name' => 'Grace Okafor',
        'email' => 'grace.okafor@example.com',
        'phone' => '08000000001',
        'payment_status' => 'paid',
        'admission_status' => 'admitted',
    ]);

    $superAdmin = User::factory()->withRole('Super Admin')->create(['institution_id' => null]);

    $this->actingAs($superAdmin);

    $this->get(route('cms.programs.index'))
        ->assertSuccessful()
        ->assertSee(route('cms.programs.show', $program), false);

    $this->get(route('cms.programs.show', $program))
        ->assertSuccessful()
        ->assertSeeText('Medical Lab Technician')
        ->assertSeeText('MLT')
        ->assertSeeText('MLT101')
        ->assertSeeText('BIO102')
        ->assertSeeText('Sadiq')
        ->assertSeeText('1 admitted');

    Livewire::test('pages::cms.programs.show', ['program' => $program])
        ->call('toggleResultLock')
        ->assertDispatched('notify');

    expect($program->fresh()->results_locked)->toBeTrue();
});

it('enforces institution tenancy and scoped department access on department and program summaries', function (): void {
    $institutionA = Institution::factory()->create();
    $institutionB = Institution::factory()->create();

    $deptA1 = Department::factory()->for($institutionA)->create(['name' => 'Dept A1']);
    $deptA2 = Department::factory()->for($institutionA)->create(['name' => 'Dept A2']);
    $deptB = Department::factory()->for($institutionB)->create(['name' => 'Dept B']);

    $progA1 = Program::factory()->create(['institution_id' => $institutionA->id, 'department_id' => $deptA1->id]);
    $progA2 = Program::factory()->create(['institution_id' => $institutionA->id, 'department_id' => $deptA2->id]);
    $progB = Program::factory()->create(['institution_id' => $institutionB->id, 'department_id' => $deptB->id]);

    $instAdminA = User::factory()->for($institutionA)->withRole('Institutional Admin')->create();

    $this->actingAs($instAdminA);
    $this->get(route('cms.departments.show', $deptA1))->assertSuccessful();
    $this->get(route('cms.programs.show', $progA1))->assertSuccessful();
    $this->get(route('cms.departments.show', $deptB))->assertForbidden();
    $this->get(route('cms.programs.show', $progB))->assertForbidden();

    $scopedRole = Role::create([
        'role_name' => 'Department Viewer',
        'description' => 'Can view departments and programs scoped to assigned department',
    ]);
    $scopedRole->permissions()->attach(
        Permission::whereIn('permission_name', ['departments.view', 'programs.view'])->pluck('permission_id')
    );

    $deptViewerA1 = User::factory()->for($institutionA)->create();
    $deptViewerA1->roles()->attach($scopedRole->role_id);
    $deptViewerA1->assignScopedRole('Head of Department (HOD)', $deptA1);

    $this->actingAs($deptViewerA1);
    $this->get(route('cms.departments.show', $deptA1))->assertSuccessful();
    $this->get(route('cms.programs.show', $progA1))->assertSuccessful();
    $this->get(route('cms.departments.show', $deptA2))->assertForbidden();
    $this->get(route('cms.programs.show', $progA2))->assertForbidden();

    $plainHod = User::factory()->for($institutionA)->withRole('Head of Department (HOD)')->create();
    $plainHod->assignScopedRole('Head of Department (HOD)', $deptA1);

    $this->actingAs($plainHod);
    $this->get(route('cms.departments.show', $deptA1))->assertForbidden();
    $this->get(route('cms.programs.show', $progA1))->assertForbidden();
});
