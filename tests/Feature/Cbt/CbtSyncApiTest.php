<?php

use App\Models\AcademicSession;
use App\Models\CbtExam;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use App\Services\Cbt\ExamPackagingService;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

it('requires authentication for the CBT programs endpoint', function (): void {
    $this->getJson('/api/v1/cbt/programs')->assertUnauthorized();
});

it('returns active programs scoped to the authenticated institution', function (): void {
    $institution = Institution::factory()->create();
    $otherInstitution = Institution::factory()->create();

    $department = Department::factory()->for($institution)->create();
    $otherDepartment = Department::factory()->for($otherInstitution)->create();

    $activeProgram = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Community Health',
        'acronym' => 'CHEW',
        'status' => 'active',
    ]);

    $nullAcronymProgram = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Health Information Management',
        'acronym' => null,
        'status' => 'active',
    ]);

    Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Archived Program',
        'acronym' => 'ARC',
        'status' => 'inactive',
    ]);

    Program::factory()->create([
        'institution_id' => $otherInstitution->id,
        'department_id' => $otherDepartment->id,
        'name' => 'Other Institution Program',
        'acronym' => 'OIP',
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'institution_id' => $institution->id,
    ]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/cbt/programs')
        ->assertSuccessful()
        ->assertJsonCount(2);

    expect($response->json())->toEqualCanonicalizing([
        [
            'id' => $activeProgram->id,
            'name' => 'Community Health',
            'acronym' => 'CHEW',
        ],
        [
            'id' => $nullAcronymProgram->id,
            'name' => 'Health Information Management',
            'acronym' => 'HIM',
        ],
    ]);
});

it('packages program metadata and student program_id in exam manifest', function (): void {
    $institution = Institution::factory()->create();
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Medical Laboratory Technician',
        'acronym' => 'MLT',
        'status' => 'active',
    ]);
    $studentProgram = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Pharmacy Technician',
        'acronym' => 'PT',
        'status' => 'active',
    ]);

    $session = AcademicSession::factory()->create(['status' => 'active']);
    $semester = Semester::factory()->create(['academic_session_id' => $session->id]);

    $course = Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $program->id,
        'course_code' => 'MLT201',
        'level' => 200,
    ]);

    $student = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $studentProgram->id,
        'entry_level' => '200',
    ]);

    CourseRegistration::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'level' => 200,
        'status' => 'registered',
        'is_carryover' => false,
    ]);

    $exam = CbtExam::create([
        'uuid' => (string) Str::uuid(),
        'institution_id' => $institution->id,
        'course_id' => $course->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'title' => 'Clinical Lab',
        'duration_minutes' => 45,
        'total_questions' => 10,
        'pass_mark' => 40.00,
        'status' => 'active',
    ]);

    $package = (new ExamPackagingService)->createPackage($exam);
    expect($package['success'])->toBeTrue();

    $zip = new ZipArchive;
    expect($zip->open($package['path']))->toBeTrue();
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    $zip->close();
    @unlink($package['path']);

    expect($manifest['exam']['dept'])->toBe($program->id);
    expect($manifest['exam']['program'])->toBe([
        'id' => $program->id,
        'name' => 'Medical Laboratory Technician',
        'acronym' => 'MLT',
    ]);
    expect($manifest['students'])->toHaveCount(1);
    expect($manifest['students'][0]['matric_no'])->toBe($student->matric_number);
    expect($manifest['students'][0]['program_id'])->toBe($studentProgram->id);
    expect($manifest['students'][0]['level'])->toBe('200');
});

it('falls back to pivot program when course program_id is null during packaging', function (): void {
    $institution = Institution::factory()->create();
    $department = Department::factory()->for($institution)->create();
    $pivotProgram = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Dental Surgery Technician',
        'acronym' => 'DST',
        'status' => 'active',
    ]);

    $session = AcademicSession::factory()->create(['status' => 'active']);
    $semester = Semester::factory()->create(['academic_session_id' => $session->id]);

    $course = Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => null,
        'course_code' => 'DST101',
        'level' => 100,
    ]);
    $course->programs()->attach($pivotProgram->id, [
        'level' => 100,
        'semester' => 1,
        'status' => 'active',
    ]);

    $exam = CbtExam::create([
        'uuid' => (string) Str::uuid(),
        'institution_id' => $institution->id,
        'course_id' => $course->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'title' => 'Intro Dental',
        'duration_minutes' => 30,
        'total_questions' => 5,
        'pass_mark' => 40.00,
        'status' => 'active',
    ]);

    $package = (new ExamPackagingService)->createPackage($exam);
    expect($package['success'])->toBeTrue();

    $zip = new ZipArchive;
    expect($zip->open($package['path']))->toBeTrue();
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    $zip->close();
    @unlink($package['path']);

    expect($manifest['exam']['dept'])->toBe($pivotProgram->id);
    expect($manifest['exam']['program'])->toBe([
        'id' => $pivotProgram->id,
        'name' => 'Dental Surgery Technician',
        'acronym' => 'DST',
    ]);
});

it('uses course level instead of entry_level 100 when packaging eligible students', function (): void {
    $institution = Institution::factory()->create();
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'status' => 'active',
    ]);
    $session = AcademicSession::factory()->create(['name' => '2025/2026', 'status' => 'active']);
    $semester = Semester::factory()->create(['academic_session_id' => $session->id]);

    $course = Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $program->id,
        'course_code' => 'MLT301',
        'level' => 300,
    ]);

    $student = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'admission_year' => 2023,
        'entry_level' => 100,
    ]);

    CourseRegistration::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'status' => 'registered',
        'is_carryover' => false,
    ]);

    $exam = CbtExam::create([
        'uuid' => (string) Str::uuid(),
        'institution_id' => $institution->id,
        'course_id' => $course->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'title' => 'Clinical Chemistry III',
        'duration_minutes' => 60,
        'total_questions' => 40,
        'pass_mark' => 40.00,
        'status' => 'active',
    ]);

    $package = (new ExamPackagingService)->createPackage($exam);
    expect($package['success'])->toBeTrue();

    $zip = new ZipArchive;
    expect($zip->open($package['path']))->toBeTrue();
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    $zip->close();
    @unlink($package['path']);

    expect($manifest['students'])->toHaveCount(1);
    expect($manifest['students'][0]['level'])->toBe('300');
});
