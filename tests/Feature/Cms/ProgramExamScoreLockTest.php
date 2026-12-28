<?php

use App\Imports\LecturerResultsImport;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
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

    $this->institution = Institution::factory()->create();
    $this->department = Department::factory()->for($this->institution)->create();

    $this->lockedProgram = Program::factory()->for($this->institution)->for($this->department)->create([
        'name' => 'Locked Exam Program',
        'acronym' => 'LEP',
        'exam_scores_locked' => true,
    ]);

    $this->unlockedProgram = Program::factory()->for($this->institution)->for($this->department)->create([
        'name' => 'Unlocked Exam Program',
        'acronym' => 'UEP',
        'exam_scores_locked' => false,
    ]);

    $this->session = AcademicSession::factory()->create(['name' => '2026/2027', 'status' => 'active']);
    $this->semester = Semester::create([
        'academic_session_id' => $this->session->id,
        'name' => 'first',
        'status' => 'active',
    ]);

    $this->course = Course::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->lockedProgram->id,
        'course_code' => 'GST101',
        'title' => 'Use of English',
        'credit_unit' => 2,
        'level' => 100,
        'semester' => 1,
        'status' => 'active',
    ]);

    $adminRole = Role::where('role_name', 'Institutional Admin')->firstOrFail();
    $this->admin = User::factory()->create(['institution_id' => $this->institution->id]);
    $this->admin->roles()->sync([$adminRole->role_id]);
});

test('authorized staff can toggle exam score lock on programs index', function (): void {
    expect($this->unlockedProgram->exam_scores_locked)->toBeFalse();

    Livewire::actingAs($this->admin)
        ->test('pages::cms.programs.index')
        ->assertSee('Exam Score')
        ->assertSee('Editable')
        ->call('toggleExamScoreLock', $this->unlockedProgram->id)
        ->assertDispatched('notify');

    expect($this->unlockedProgram->fresh()->exam_scores_locked)->toBeTrue();

    Livewire::actingAs($this->admin)
        ->test('pages::cms.programs.index')
        ->call('toggleExamScoreLock', $this->unlockedProgram->id);

    expect($this->unlockedProgram->fresh()->exam_scores_locked)->toBeFalse();
});

test('result entry disables exam field and preserves existing exam score for locked program while allowing CA edits and unlocked program edits', function (): void {
    $lockedStudent = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->lockedProgram->id,
        'matric_number' => 'CMS/LEP/2026/001',
    ]);

    $unlockedStudent = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->unlockedProgram->id,
        'matric_number' => 'CMS/UEP/2026/001',
    ]);

    CourseRegistration::create([
        'institution_id' => $this->institution->id,
        'student_id' => $lockedStudent->id,
        'course_id' => $this->course->id,
        'academic_session_id' => $this->session->id,
        'semester_id' => $this->semester->id,
        'status' => 'registered',
    ]);

    CourseRegistration::create([
        'institution_id' => $this->institution->id,
        'student_id' => $unlockedStudent->id,
        'course_id' => $this->course->id,
        'academic_session_id' => $this->session->id,
        'semester_id' => $this->semester->id,
        'status' => 'registered',
    ]);

    // Pre-existing CBT exam score for locked student
    Result::create([
        'institution_id' => $this->institution->id,
        'student_id' => $lockedStudent->id,
        'course_id' => $this->course->id,
        'academic_session_id' => $this->session->id,
        'semester_id' => $this->semester->id,
        'ca_score' => 10,
        'exam_score' => 55,
        'total_score' => 65,
    ]);

    Livewire::actingAs($this->admin)
        ->test('pages::cms.results.entry')
        ->set('session_id', $this->session->id)
        ->set('semester_id', $this->semester->id)
        ->set('course_id', $this->course->id)
        ->assertSee('Exam scores are locked.')
        ->assertSeeHtml('disabled')
        // Attempt to change BOTH CA and Exam on locked student, and BOTH on unlocked student
        ->set("scores.{$lockedStudent->id}.ca", 25)
        ->set("scores.{$lockedStudent->id}.exam", 70)
        ->set("scores.{$unlockedStudent->id}.ca", 22)
        ->set("scores.{$unlockedStudent->id}.exam", 60)
        ->call('saveResults')
        ->assertHasNoErrors();

    $lockedResult = Result::where('student_id', $lockedStudent->id)->firstOrFail();
    $unlockedResult = Result::where('student_id', $unlockedStudent->id)->firstOrFail();

    // Locked student: CA updated to 25, Exam preserved at 55 (tampered 70 ignored)
    expect((float) $lockedResult->ca_score)->toBe(25.0)
        ->and((float) $lockedResult->exam_score)->toBe(55.0)
        ->and((float) $lockedResult->total_score)->toBe(80.0);

    // Unlocked student: both CA and Exam updated normally
    expect((float) $unlockedResult->ca_score)->toBe(22.0)
        ->and((float) $unlockedResult->exam_score)->toBe(60.0)
        ->and((float) $unlockedResult->total_score)->toBe(82.0);
});

test('CSV import preserves existing exam score for locked program while still importing CA score', function (): void {
    $lockedStudent = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->lockedProgram->id,
        'matric_number' => 'CMS/LEP/2026/002',
    ]);

    CourseRegistration::create([
        'institution_id' => $this->institution->id,
        'student_id' => $lockedStudent->id,
        'course_id' => $this->course->id,
        'academic_session_id' => $this->session->id,
        'semester_id' => $this->semester->id,
        'status' => 'registered',
    ]);

    Result::create([
        'institution_id' => $this->institution->id,
        'student_id' => $lockedStudent->id,
        'course_id' => $this->course->id,
        'academic_session_id' => $this->session->id,
        'semester_id' => $this->semester->id,
        'ca_score' => 12,
        'exam_score' => 48,
        'total_score' => 60,
    ]);

    $csvPath = tempnam(sys_get_temp_dir(), 'results_lock_').'.csv';
    file_put_contents($csvPath, "matric_number,student_name,ca_score,exam_score\nCMS/LEP/2026/002,Test Student,28,69\n");

    $import = new LecturerResultsImport(
        $this->institution->id,
        $this->session->id,
        $this->semester->id,
        $this->course->id
    );
    $import->import($csvPath);
    @unlink($csvPath);

    $result = Result::where('student_id', $lockedStudent->id)->firstOrFail();

    expect($import->imported)->toBe(1)
        ->and((float) $result->ca_score)->toBe(28.0)
        ->and((float) $result->exam_score)->toBe(48.0)
        ->and((float) $result->total_score)->toBe(76.0);
});
