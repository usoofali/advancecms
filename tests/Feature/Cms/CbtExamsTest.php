<?php

use App\Models\AcademicSession;
use App\Models\CbtExam;
use App\Models\CbtOption;
use App\Models\Course;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('creates new examinations in draft status and prevents duplicate course session semester', function (): void {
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
        'level' => 100,
        'semester' => 1,
        'course_code' => 'MLT101',
        'title' => 'Intro to Medical Lab',
    ]);

    $admin = User::factory()
        ->for($institution)
        ->withRole('Super Admin')
        ->create();

    $this->actingAs($admin);

    // First creation succeeds and defaults to draft
    Livewire::test('pages::cms.cbt.exams')
        ->set('academic_session_id', $session->id)
        ->set('exam_date', '2026-06-15')
        ->set('course_id', $course->id)
        ->set('duration_minutes', 45)
        ->set('total_questions', 20)
        ->call('save')
        ->assertHasNoErrors();

    $exam = CbtExam::where('course_id', $course->id)
        ->where('academic_session_id', $session->id)
        ->where('semester_id', $semester->id)
        ->first();

    expect($exam)->not->toBeNull();
    expect($exam->status)->toBe('draft');

    // Second creation for same course + session + semester is blocked
    Livewire::test('pages::cms.cbt.exams')
        ->set('academic_session_id', $session->id)
        ->set('exam_date', '2026-06-20')
        ->set('course_id', $course->id)
        ->set('duration_minutes', 60)
        ->set('total_questions', 30)
        ->call('save')
        ->assertHasErrors(['course_id']);

    expect(CbtExam::where('course_id', $course->id)->count())->toBe(1);

    // Editing the existing exam is allowed
    Livewire::test('pages::cms.cbt.exams')
        ->call('edit', $exam->id)
        ->set('duration_minutes', 50)
        ->call('save')
        ->assertHasNoErrors();

    expect($exam->fresh()->duration_minutes)->toBe(50);
    expect($exam->fresh()->status)->toBe('draft');
});

it('requires all configured questions before publishing an examination', function (): void {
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
        'title' => $course->title,
        'duration_minutes' => 30,
        'total_questions' => 2,
        'pass_mark' => 40.00,
        'status' => 'draft',
    ]);

    $admin = User::factory()
        ->for($institution)
        ->withRole('Super Admin')
        ->create();

    $this->actingAs($admin);

    // Add only 1 of 2 questions -> publishing must stay blocked
    $exam->questions()->create([
        'uuid' => (string) Str::uuid(),
        'question_text' => 'Question 1',
        'type' => 'single',
        'marks' => 1,
    ]);

    Livewire::test('pages::cms.cbt.exams')
        ->call('toggleStatus', $exam->id);

    expect($exam->fresh()->status)->toBe('draft');

    // Add 2nd question -> publishing succeeds
    $exam->questions()->create([
        'uuid' => (string) Str::uuid(),
        'question_text' => 'Question 2',
        'type' => 'single',
        'marks' => 1,
    ]);

    Livewire::test('pages::cms.cbt.exams')
        ->call('toggleStatus', $exam->id);

    expect($exam->fresh()->status)->toBe('active');

    // Moving active exam back to draft works
    Livewire::test('pages::cms.cbt.exams')
        ->call('toggleStatus', $exam->id);

    expect($exam->fresh()->status)->toBe('draft');

    // Add a 3rd (excess) question -> publishing must also stay blocked
    $exam->questions()->create([
        'uuid' => (string) Str::uuid(),
        'question_text' => 'Question 3',
        'type' => 'single',
        'marks' => 1,
    ]);

    Livewire::test('pages::cms.cbt.exams')
        ->assertSee('Publish Exam (3/2 Qs)')
        ->call('toggleStatus', $exam->id)
        ->assertDispatched('notify');

    expect($exam->fresh()->status)->toBe('draft');
});

it('caps excess questions by keeping the first configured questions and removing the rest after confirmation', function (): void {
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
        'title' => $course->title,
        'duration_minutes' => 30,
        'total_questions' => 2,
        'pass_mark' => 40.00,
        'status' => 'active',
    ]);

    $createdIds = [];
    for ($i = 1; $i <= 5; $i++) {
        $q = $exam->questions()->create([
            'uuid' => (string) Str::uuid(),
            'question_text' => "Question {$i} text",
            'type' => 'single',
            'marks' => 1,
        ]);
        $q->options()->create([
            'uuid' => (string) Str::uuid(),
            'option_text' => "Option for Q{$i}",
            'is_correct' => true,
        ]);
        $createdIds[] = $q->id;
    }

    $admin = User::factory()
        ->for($institution)
        ->withRole('Super Admin')
        ->create();

    $this->actingAs($admin);

    Livewire::test('pages::cms.cbt.exams')
        ->call('confirmCapQuestions', $exam->id)
        ->assertSet('showCapModal', true)
        ->assertSet('cappingTotalAdded', 5)
        ->assertSet('cappingLimit', 2)
        ->assertSet('cappingExcessCount', 3)
        ->assertSee('Question 1 to Question')
        ->assertSee('Question 1 text')
        ->call('executeCapQuestions')
        ->assertSet('showCapModal', false);

    $remainingIds = $exam->questions()->orderBy('id')->pluck('id')->all();
    expect($remainingIds)->toBe([$createdIds[0], $createdIds[1]]);
    expect(CbtOption::whereIn('cbt_question_id', [$createdIds[2], $createdIds[3], $createdIds[4]])->count())->toBe(0);
});
