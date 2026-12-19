<?php

use App\Models\AcademicSession;
use App\Models\CbtExam;
use App\Models\CbtResultStaging;
use App\Models\Course;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Result;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

function createCbtResultTestContext(): array
{
    $institution = Institution::factory()->create();
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
    ]);
    $session = AcademicSession::factory()->create();
    $semester = Semester::factory()->create([
        'academic_session_id' => $session->id,
        'name' => 'first',
    ]);
    $course = Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $program->id,
        'semester' => 1,
    ]);

    $exam = CbtExam::create([
        'uuid' => (string) Str::uuid(),
        'institution_id' => $institution->id,
        'course_id' => $course->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'title' => 'Pathology CBT',
        'duration_minutes' => 45,
        'total_questions' => 20,
        'pass_mark' => 40.00,
        'status' => 'active',
    ]);

    $studentA = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
    ]);
    $studentB = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
    ]);

    $admin = User::factory()
        ->for($institution)
        ->withRole('Super Admin')
        ->create();

    return compact('institution', 'department', 'program', 'session', 'semester', 'course', 'exam', 'studentA', 'studentB', 'admin');
}

it('renders cbt results review page for authorized users', function (): void {
    $institution = Institution::factory()->create();
    $user = User::factory()
        ->for($institution)
        ->withRole('Super Admin')
        ->create();

    $this->actingAs($user);

    Livewire::test('pages::cms.cbt.results')
        ->assertStatus(200)
        ->assertSee(__('Results & Analytics'))
        ->assertSee(__('Program'))
        ->assertSee(__('Course Level'));
});

it('moderates pending and approved student scores and updates official results', function (): void {
    $ctx = createCbtResultTestContext();
    $this->actingAs($ctx['admin']);

    $staging = CbtResultStaging::create([
        'cbt_exam_id' => $ctx['exam']->id,
        'student_id' => $ctx['studentA']->id,
        'attempt_number' => 1,
        'attempt_type' => 'normal',
        'score_raw' => 10,
        'score_percent' => 50,
        'responses' => [],
        'submission_token' => (string) Str::uuid(),
        'status' => 'pending',
    ]);

    // 1. Moderate pending score (+4 marks -> 14 / 20 = 70%)
    Livewire::test('pages::cms.cbt.results')
        ->call('openModerateModal', $staging->id)
        ->assertSet('showModerateModal', true)
        ->set('moderateMode', 'adjust_raw')
        ->set('moderateValue', 4)
        ->set('moderateReason', 'Faulty question compensation')
        ->call('saveModeratedScore')
        ->assertHasNoErrors()
        ->assertSet('showModerateModal', false);

    expect((float) $staging->fresh()->score_raw)->toBe(14.0);
    expect((float) $staging->fresh()->score_percent)->toBe(70.0);

    // Approve it into official Result (14/20 * 70 = 49.00)
    Livewire::test('pages::cms.cbt.results')
        ->call('approve', $staging->id);

    $official = Result::where('student_id', $ctx['studentA']->id)
        ->where('course_id', $ctx['course']->id)
        ->first();

    expect($official)->not->toBeNull();
    expect((float) $official->exam_score)->toBe(49.0);

    // 2. Moderate an already-approved score down/up (set_raw to 16 / 20 -> 56.00)
    Livewire::test('pages::cms.cbt.results')
        ->call('openModerateModal', $staging->id)
        ->set('moderateMode', 'set_raw')
        ->set('moderateValue', 16)
        ->call('saveModeratedScore')
        ->assertHasNoErrors();

    expect((float) $staging->fresh()->score_raw)->toBe(16.0);
    expect((float) $official->fresh()->exam_score)->toBe(56.0);
});

it('batch moderates selected results and caps scores at exam total_questions', function (): void {
    $ctx = createCbtResultTestContext();
    $this->actingAs($ctx['admin']);

    $s1 = CbtResultStaging::create([
        'cbt_exam_id' => $ctx['exam']->id,
        'student_id' => $ctx['studentA']->id,
        'attempt_number' => 1,
        'attempt_type' => 'normal',
        'score_raw' => 12,
        'score_percent' => 60,
        'responses' => [],
        'submission_token' => (string) Str::uuid(),
        'status' => 'pending',
    ]);

    $s2 = CbtResultStaging::create([
        'cbt_exam_id' => $ctx['exam']->id,
        'student_id' => $ctx['studentB']->id,
        'attempt_number' => 1,
        'attempt_type' => 'normal',
        'score_raw' => 19,
        'score_percent' => 95,
        'responses' => [],
        'submission_token' => (string) Str::uuid(),
        'status' => 'pending',
    ]);

    Livewire::test('pages::cms.cbt.results')
        ->set('selectedResults', [$s1->id => true, $s2->id => true])
        ->call('openMassModerateModal', 'selected')
        ->assertSet('showMassModerateModal', true)
        ->assertSet('massModerateCount', 2)
        ->set('massModerateMode', 'raw_delta')
        ->set('massModerateDelta', 3)
        ->set('massModerateReason', 'Bonus 3 questions')
        ->call('executeMassModeration')
        ->assertHasNoErrors()
        ->assertSet('showMassModerateModal', false);

    expect((float) $s1->fresh()->score_raw)->toBe(15.0);
    expect((float) $s2->fresh()->score_raw)->toBe(20.0); // Clamped at max 20
    expect((float) $s2->fresh()->score_percent)->toBe(100.0);
});

it('deletes staged results and reverts official result when approved record is deleted', function (): void {
    $ctx = createCbtResultTestContext();
    $this->actingAs($ctx['admin']);

    $pending = CbtResultStaging::create([
        'cbt_exam_id' => $ctx['exam']->id,
        'student_id' => $ctx['studentA']->id,
        'attempt_number' => 1,
        'attempt_type' => 'normal',
        'score_raw' => 10,
        'score_percent' => 50,
        'responses' => [],
        'submission_token' => (string) Str::uuid(),
        'status' => 'pending',
    ]);

    // Delete pending result
    Livewire::test('pages::cms.cbt.results')
        ->call('confirmDeleteResult', $pending->id)
        ->assertSet('showDeleteModal', true)
        ->call('executeDeleteResult')
        ->assertSet('showDeleteModal', false);

    expect(CbtResultStaging::find($pending->id))->toBeNull();

    // Approved result with CA score -> deleting with revert resets exam_score to 0
    $approved = CbtResultStaging::create([
        'cbt_exam_id' => $ctx['exam']->id,
        'student_id' => $ctx['studentB']->id,
        'attempt_number' => 1,
        'attempt_type' => 'normal',
        'score_raw' => 10,
        'score_percent' => 50,
        'responses' => [],
        'submission_token' => (string) Str::uuid(),
        'status' => 'pending',
    ]);

    Result::create([
        'institution_id' => $ctx['institution']->id,
        'student_id' => $ctx['studentB']->id,
        'course_id' => $ctx['course']->id,
        'academic_session_id' => $ctx['session']->id,
        'semester_id' => $ctx['semester']->id,
        'ca_score' => 20,
        'exam_score' => 0,
        'total_score' => 20,
    ]);

    Livewire::test('pages::cms.cbt.results')
        ->call('approve', $approved->id);

    $official = Result::where('student_id', $ctx['studentB']->id)->first();
    expect((float) $official->exam_score)->toBe(35.0);
    expect((float) $official->total_score)->toBe(55.0);

    Livewire::test('pages::cms.cbt.results')
        ->set('filter_status', 'approved')
        ->call('confirmDeleteResult', $approved->id)
        ->set('alsoRevertOfficialResult', true)
        ->call('executeDeleteResult');

    expect(CbtResultStaging::find($approved->id))->toBeNull();
    expect((float) $official->fresh()->exam_score)->toBe(0.0);
    expect((float) $official->fresh()->total_score)->toBe(20.0);
});

it('forbids unauthorized users from moderating or deleting results', function (): void {
    $ctx = createCbtResultTestContext();
    $staging = CbtResultStaging::create([
        'cbt_exam_id' => $ctx['exam']->id,
        'student_id' => $ctx['studentA']->id,
        'attempt_number' => 1,
        'attempt_type' => 'normal',
        'score_raw' => 10,
        'score_percent' => 50,
        'responses' => [],
        'submission_token' => (string) Str::uuid(),
        'status' => 'pending',
    ]);

    $studentUser = User::factory()
        ->for($ctx['institution'])
        ->withRole('Student')
        ->create();

    $this->actingAs($studentUser);

    Livewire::test('pages::cms.cbt.results')
        ->assertForbidden();

    // Test a user with only cbt_results.view/review (Academic Secretary) cannot moderate or delete
    $viewer = User::factory()
        ->for($ctx['institution'])
        ->withRole('Academic Secretary')
        ->create();
    $viewer->assignScopedRole('Academic Secretary', $ctx['department']);

    $this->actingAs($viewer);

    Livewire::test('pages::cms.cbt.results')
        ->assertOk()
        ->call('openModerateModal', $staging->id)
        ->assertForbidden();

    Livewire::test('pages::cms.cbt.results')
        ->assertOk()
        ->call('confirmDeleteResult', $staging->id)
        ->assertForbidden();
});

it('filters cbt results by academic session and renders clean print report without filters or pass/fail remarks', function (): void {
    $ctx = createCbtResultTestContext();
    $this->actingAs($ctx['admin']);

    $otherSession = AcademicSession::factory()->create(['name' => '2024/2025']);
    $otherSemester = Semester::factory()->create([
        'academic_session_id' => $otherSession->id,
        'name' => 'first',
    ]);
    $otherExam = CbtExam::create([
        'uuid' => (string) Str::uuid(),
        'institution_id' => $ctx['institution']->id,
        'course_id' => $ctx['course']->id,
        'academic_session_id' => $otherSession->id,
        'semester_id' => $otherSemester->id,
        'title' => 'Old Session Exam',
        'duration_minutes' => 45,
        'total_questions' => 20,
        'pass_mark' => 40.00,
        'status' => 'active',
    ]);

    CbtResultStaging::create([
        'cbt_exam_id' => $ctx['exam']->id,
        'student_id' => $ctx['studentA']->id,
        'attempt_number' => 1,
        'attempt_type' => 'normal',
        'score_raw' => 14,
        'score_percent' => 70,
        'responses' => [],
        'submission_token' => (string) Str::uuid(),
        'status' => 'pending',
    ]);

    CbtResultStaging::create([
        'cbt_exam_id' => $otherExam->id,
        'student_id' => $ctx['studentB']->id,
        'attempt_number' => 1,
        'attempt_type' => 'normal',
        'score_raw' => 6,
        'score_percent' => 30,
        'responses' => [],
        'submission_token' => (string) Str::uuid(),
        'status' => 'pending',
    ]);

    Livewire::test('pages::cms.cbt.results')
        ->set('filter_session_id', (string) $ctx['session']->id)
        ->assertSee($ctx['studentA']->full_name)
        ->assertDontSee($ctx['studentB']->full_name)
        ->assertSee('no-print print:hidden', false)
        ->assertSee(__('Avg Raw Score:'))
        ->assertSee(__('Avg Weighted (70%):'))
        ->assertSee(__('Remark'))
        ->assertDontSee('>PASS<', false)
        ->assertDontSee('>FAIL<', false);
});
