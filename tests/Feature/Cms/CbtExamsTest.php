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

it('allows super admin without institution_id to view, filter, and create exams across institutions', function (): void {
    $instA = Institution::factory()->create(['acronym' => 'INSTA']);
    $instB = Institution::factory()->create(['acronym' => 'INSTB']);
    $deptA = Department::factory()->for($instA)->create();
    $deptB = Department::factory()->for($instB)->create();
    $progA = Program::factory()->create([
        'institution_id' => $instA->id,
        'department_id' => $deptA->id,
        'acronym' => 'PRGA',
    ]);
    $progB = Program::factory()->create([
        'institution_id' => $instB->id,
        'department_id' => $deptB->id,
        'acronym' => 'PRGB',
    ]);

    $session = AcademicSession::factory()->create(['name' => '2025/2026']);
    $semester = Semester::factory()->create([
        'academic_session_id' => $session->id,
        'name' => 'first',
    ]);

    $courseA = Course::factory()->create([
        'institution_id' => $instA->id,
        'department_id' => $deptA->id,
        'program_id' => $progA->id,
        'level' => 100,
        'semester' => 1,
        'course_code' => 'ALP101',
        'title' => 'Alpha Anatomy',
    ]);
    $courseB = Course::factory()->create([
        'institution_id' => $instB->id,
        'department_id' => $deptB->id,
        'program_id' => $progB->id,
        'level' => 400,
        'semester' => 1,
        'course_code' => 'BET401',
        'title' => 'Beta Pharmacology',
    ]);

    CbtExam::create([
        'uuid' => (string) Str::uuid(),
        'institution_id' => $instB->id,
        'course_id' => $courseB->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'title' => $courseB->title,
        'duration_minutes' => 60,
        'total_questions' => 40,
        'pass_mark' => 40.00,
        'status' => 'active',
    ]);

    $superAdmin = User::factory()
        ->withRole('Super Admin')
        ->create(['institution_id' => null]);

    $this->actingAs($superAdmin);

    $this->get(route('cms.cbt.exams'))->assertSuccessful();

    Livewire::test('pages::cms.cbt.exams')
        ->assertSee('Beta Pharmacology')
        ->assertSee('BET401')
        ->assertSee('400L')
        ->assertSee('BET401 - Beta Pharmacology (400L &middot; Sem 1)', false)
        ->set('academic_session_id', $session->id)
        ->set('exam_date', '2026-07-01')
        ->set('modal_institution_id', (string) $instA->id)
        ->set('filter_program_id', (string) $progA->id)
        ->set('filter_level', '100')
        ->set('course_id', $courseA->id)
        ->set('duration_minutes', 45)
        ->set('total_questions', 25)
        ->call('save')
        ->assertHasNoErrors();

    $createdExam = CbtExam::where('course_id', $courseA->id)->first();
    expect($createdExam)->not->toBeNull();
    expect($createdExam->institution_id)->toBe($instA->id);

    // Institution filter isolates table exams cleanly
    $filteredByA = Livewire::test('pages::cms.cbt.exams')
        ->set('filter_institution_id', (string) $instA->id);

    expect($filteredByA->viewData('exams')->pluck('course_id')->all())->toBe([$courseA->id]);

    $filteredByB = $filteredByA->set('filter_institution_id', (string) $instB->id);
    expect($filteredByB->viewData('exams')->pluck('course_id')->all())->toBe([$courseB->id]);

    $resetComponent = $filteredByB->call('resetFilters');
    expect($resetComponent->viewData('exams')->pluck('course_id')->all())
        ->toContain($courseA->id)
        ->toContain($courseB->id);
});

it('filters table and modal courses accurately including shared program_courses, higher levels, and pagination reset', function (): void {
    $institution = Institution::factory()->create();
    $department = Department::factory()->for($institution)->create();
    $primaryProgram = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Primary Program',
    ]);
    $sharedProgram = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'name' => 'Shared Program',
    ]);

    $session1 = AcademicSession::factory()->create(['name' => '2024/2025']);
    $sem1 = Semester::factory()->create(['academic_session_id' => $session1->id, 'name' => 'first']);
    $session2 = AcademicSession::factory()->create(['name' => '2025/2026']);
    $sem2 = Semester::factory()->create(['academic_session_id' => $session2->id, 'name' => 'first']);

    $sharedCourse = Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $primaryProgram->id,
        'level' => 200,
        'semester' => 1,
        'course_code' => 'SHC201',
        'title' => 'Shared Pathology',
    ]);
    $sharedCourse->programs()->attach($sharedProgram->id, [
        'level' => 400,
        'semester' => 1,
        'status' => 'active',
    ]);

    $otherCourse = Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $primaryProgram->id,
        'level' => 100,
        'semester' => 1,
        'course_code' => 'OTH101',
        'title' => 'Other Introductory',
    ]);

    CbtExam::create([
        'uuid' => (string) Str::uuid(),
        'institution_id' => $institution->id,
        'course_id' => $sharedCourse->id,
        'academic_session_id' => $session1->id,
        'semester_id' => $sem1->id,
        'title' => $sharedCourse->title,
        'duration_minutes' => 60,
        'total_questions' => 30,
        'pass_mark' => 40.00,
        'status' => 'draft',
    ]);

    CbtExam::create([
        'uuid' => (string) Str::uuid(),
        'institution_id' => $institution->id,
        'course_id' => $otherCourse->id,
        'academic_session_id' => $session2->id,
        'semester_id' => $sem2->id,
        'title' => $otherCourse->title,
        'duration_minutes' => 60,
        'total_questions' => 30,
        'pass_mark' => 40.00,
        'status' => 'active',
    ]);

    $admin = User::factory()
        ->withRole('Super Admin')
        ->create(['institution_id' => null]);

    $this->actingAs($admin);

    // Table filters: session, shared program pivot, 400 level pivot, status, search + page reset
    $tableTest = Livewire::test('pages::cms.cbt.exams')
        ->set('filter_table_program_id', (string) $sharedProgram->id)
        ->set('filter_table_level', '400');

    expect($tableTest->viewData('exams')->pluck('course_id')->all())->toBe([$sharedCourse->id]);

    $tableTest
        ->set('filter_table_program_id', '')
        ->set('filter_table_level', '')
        ->set('filter_session_id', (string) $session2->id)
        ->set('filter_status', 'active');

    expect($tableTest->viewData('exams')->pluck('course_id')->all())->toBe([$otherCourse->id]);

    $tableTest
        ->call('resetFilters')
        ->set('paginators.page', 2)
        ->set('search', 'SHC201')
        ->assertSet('paginators.page', 1);

    expect($tableTest->viewData('exams')->pluck('course_id')->all())->toBe([$sharedCourse->id]);

    // Modal course cascade filters include shared pivot courses and keep course_id when session changes
    $component = Livewire::test('pages::cms.cbt.exams')
        ->call('create')
        ->set('filter_program_id', (string) $sharedProgram->id)
        ->set('filter_level', '400');

    expect($component->viewData('availableCourses')->pluck('id')->all())->toBe([$sharedCourse->id]);

    $component->set('course_id', $sharedCourse->id)
        ->set('academic_session_id', $session2->id)
        ->assertSet('course_id', $sharedCourse->id);
});
