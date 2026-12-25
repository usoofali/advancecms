<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\ProjectSession;
use App\Models\ProjectSessionStage;
use App\Models\ProjectSubmission;
use App\Models\ProjectTopic;
use App\Models\Role;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentProject;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);

    $this->institution = Institution::create(['name' => 'College of Health Sciences', 'acronym' => 'CHS']);
    $this->academicSession = AcademicSession::create([
        'name' => '2026/2027',
        'status' => 'active',
    ]);

    $this->department = Department::create([
        'institution_id' => $this->institution->id,
        'name' => 'Community Health',
        'code' => 'CHE',
    ]);

    $this->program2Yr = Program::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'name' => 'Diploma in Community Health',
        'acronym' => 'DCH',
        'duration_years' => 2,
    ]);

    $this->program3Yr = Program::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'name' => 'Higher Diploma in CHEW',
        'acronym' => 'HDCH',
        'duration_years' => 3,
    ]);

    $coordinatorRole = Role::where('role_name', 'Project Coordinator')->firstOrFail();
    $lecturerRole = Role::where('role_name', 'Lecturer')->firstOrFail();

    $this->adminUser = User::factory()->create(['institution_id' => $this->institution->id]);
    $this->adminUser->roles()->sync([$coordinatorRole->role_id]);

    $this->staff = Staff::create([
        'institution_id' => $this->institution->id,
        'role_id' => $lecturerRole->role_id,
        'first_name' => 'Dr. Paul',
        'last_name' => 'Supervisor',
        'email' => 'paul.supervisor@example.com',
        'staff_number' => 'STF/2026/001',
        'designation' => 'Senior Lecturer',
    ]);

    $this->supervisorUser = User::where('email', 'paul.supervisor@example.com')->first();

    $this->projectSession = ProjectSession::create([
        'institution_id' => $this->institution->id,
        'academic_session_id' => $this->academicSession->id,
        'title' => '2026/2027 Project Session',
        'coordinator_id' => $this->staff->id,
        'status' => 'Active',
    ]);

    $this->stage1 = ProjectSessionStage::create([
        'project_session_id' => $this->projectSession->id,
        'title' => 'Project Proposal',
        'stage_order' => 1,
    ]);

    $this->stage2 = ProjectSessionStage::create([
        'project_session_id' => $this->projectSession->id,
        'title' => 'Chapter One',
        'stage_order' => 2,
    ]);
});

it('verifies student project eligibility based on program duration and final year level', function () {
    // 2-year program: admission 2025 in 2026/2027 session = 200 Level -> ELIGIBLE
    $eligibleStudent = Student::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Eligible',
        'last_name' => 'Student',
        'email' => 'eligible.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    // 2-year program: admission 2026 in 2026/2027 session = 100 Level -> INELIGIBLE
    $ineligibleStudent = Student::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Ineligible',
        'last_name' => 'Student',
        'email' => 'ineligible.student@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
    ]);

    $checkEligible = StudentProject::checkEligibility($eligibleStudent, $this->academicSession);
    $checkIneligible = StudentProject::checkEligibility($ineligibleStudent, $this->academicSession);

    expect($checkEligible['eligible'])->toBeTrue()
        ->and($checkEligible['current_level'])->toBe(200);

    expect($checkIneligible['eligible'])->toBeFalse()
        ->and($checkIneligible['current_level'])->toBe(100);
});

it('allows student self-registration when eligible for active session', function () {
    $eligibleStudent = Student::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'SelfReg',
        'last_name' => 'Student',
        'email' => 'selfreg.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $studentUser = User::where('email', $eligibleStudent->email)->first();

    Livewire::actingAs($studentUser)
        ->test('student.projects.index')
        ->call('registerSelf');

    $this->assertDatabaseHas('student_projects', [
        'student_id' => $eligibleStudent->id,
        'project_session_id' => $this->projectSession->id,
        'overall_status' => 'Topic Pending',
    ]);
});

it('allows admin to manage project sessions and stages', function () {
    Livewire::actingAs($this->adminUser)
        ->test('admin.projects.sessions')
        ->set('title', '2027/2028 Project Session')
        ->set('academic_session_id', $this->academicSession->id)
        ->set('status', 'Active')
        ->call('saveSession');

    $this->assertDatabaseHas('project_sessions', [
        'title' => '2027/2028 Project Session',
        'institution_id' => $this->institution->id,
    ]);
});

it('handles student topic submission and coordinator approval', function () {
    $student = Student::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Topic',
        'last_name' => 'Student',
        'email' => 'topic.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $studentUser = User::where('email', $student->email)->first();

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'current_stage_id' => $this->stage1->id,
        'overall_status' => 'Topic Pending',
    ]);

    // Student submits 2 topics
    Livewire::actingAs($studentUser)
        ->test('student.projects.index')
        ->set('topic_1', 'AI in Community Health Assessment')
        ->set('desc_1', 'Study on rural clinics')
        ->set('topic_2', 'Water Sanitation Practices')
        ->set('desc_2', 'Survey of clean water access')
        ->call('submitTopics');

    expect($project->topics()->count())->toBe(2);

    $topic1 = $project->topics()->where('topic_order', 1)->first();

    // Coordinator approves Topic 1
    Livewire::actingAs($this->adminUser)
        ->test('admin.projects.manage')
        ->call('openTopicReview', $topic1->id)
        ->set('topic_action', 'Approved')
        ->set('topic_feedback', 'Great study topic. Approved.')
        ->call('processTopicReview');

    $project->refresh();
    $topic1->refresh();

    expect($topic1->status)->toBe('Approved')
        ->and($project->approved_topic_id)->toBe($topic1->id)
        ->and($project->overall_status)->toBe('Topic Approved');
});

it('allows supervisor assignment and chapter review with progress calculation', function () {
    $student = Student::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Supervisee',
        'last_name' => 'Student',
        'email' => 'supervisee.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'current_stage_id' => $this->stage1->id,
        'overall_status' => 'Topic Approved',
    ]);

    // Assign supervisor
    Livewire::actingAs($this->adminUser)
        ->test('admin.projects.manage')
        ->call('openAssignSupervisor', [$project->id])
        ->set('assign_supervisor_id', $this->staff->id)
        ->call('assignSupervisor');

    $project->refresh();
    expect($project->supervisor_id)->toBe($this->staff->id);

    // Create stage submission
    $submission = ProjectSubmission::create([
        'student_project_id' => $project->id,
        'stage_id' => $this->stage1->id,
        'version_number' => 1,
        'file_path' => 'project_submissions/test.pdf',
        'file_original_name' => 'test.pdf',
        'status' => 'Submitted',
    ]);

    // Supervisor reviews and approves stage 1
    Livewire::actingAs($this->supervisorUser)
        ->test('lecturer.projects.my-supervisions')
        ->call('openReview', $submission->id)
        ->set('review_status', 'Approved')
        ->set('supervisor_feedback', 'Well articulated proposal.')
        ->call('submitReview');

    $submission->refresh();
    $project->refresh();

    expect($submission->status)->toBe('Approved')
        ->and($project->progress_percentage)->toBe(50); // 1 out of 2 stages approved = 50%
});

it('allows reassigning and changing an already assigned project supervisor', function () {
    $student = Student::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Reassign',
        'last_name' => 'Student',
        'email' => 'reassign.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $newStaff = Staff::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'staff_number' => 'STF9999',
        'first_name' => 'New',
        'last_name' => 'Supervisor',
        'email' => 'new.supervisor@example.com',
        'designation' => 'Lecturer',
    ]);

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'current_stage_id' => $this->stage1->id,
        'supervisor_id' => $this->staff->id,
        'overall_status' => 'Topic Approved',
    ]);

    // Reassign supervisor via admin manage portal
    Livewire::actingAs($this->adminUser)
        ->test('admin.projects.manage')
        ->call('openAssignSupervisor', [$project->id])
        ->assertSet('assign_supervisor_id', $this->staff->id)
        ->set('assign_supervisor_id', $newStaff->id)
        ->call('assignSupervisor');

    $project->refresh();
    expect($project->supervisor_id)->toBe($newStaff->id);

    $this->assertDatabaseHas('project_activities', [
        'student_project_id' => $project->id,
        'action' => 'Supervisor Reassigned',
    ]);
});

it('supports in-project communication chat messages and unread tracking', function () {
    $student = Student::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Chat',
        'last_name' => 'Student',
        'email' => 'chat.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $studentUser = User::where('email', $student->email)->first();

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'supervisor_id' => $this->staff->id,
        'current_stage_id' => $this->stage1->id,
        'overall_status' => 'In Progress',
    ]);

    // Student sends message
    Livewire::actingAs($studentUser)
        ->test('pages::cms.projects.show', ['project' => $project])
        ->set('chat_message', 'Hello Dr. Paul, I have uploaded the revised draft.')
        ->call('sendMessage');

    $this->assertDatabaseHas('project_messages', [
        'student_project_id' => $project->id,
        'sender_id' => $studentUser->id,
        'message' => 'Hello Dr. Paul, I have uploaded the revised draft.',
    ]);

    // Supervisor opens chat tab and unread messages are marked as read
    expect($project->unreadMessagesCountForUser($this->supervisorUser->id))->toBe(1);

    Livewire::actingAs($this->supervisorUser)
        ->test('pages::cms.projects.show', ['project' => $project])
        ->set('activeTab', 'chat');

    $project->refresh();
    expect($project->unreadMessagesCountForUser($this->supervisorUser->id))->toBe(0);
});

it('filters unregistered students by department using program relationship in manage dashboard', function () {
    $student = Student::create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Unregistered',
        'last_name' => 'Student',
        'email' => 'unregistered@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    Livewire::actingAs($this->adminUser)
        ->test('admin.projects.manage')
        ->set('activeTab', 'register')
        ->set('selectedSessionId', $this->projectSession->id)
        ->set('department_id', $this->department->id)
        ->assertSee('Unregistered Student');
});

it('filters unregistered students by calculated level in student eligibility and registration tab', function () {
    // Admission 2025 in 2026/2027 session = 200 Level
    Student::create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'LevelTwo',
        'last_name' => 'Candidate',
        'email' => 'level200@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    // Admission 2026 in 2026/2027 session = 100 Level
    Student::create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'LevelOne',
        'last_name' => 'Candidate',
        'email' => 'level100@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
    ]);

    Livewire::actingAs($this->adminUser)
        ->test('admin.projects.manage')
        ->set('activeTab', 'register')
        ->set('selectedSessionId', $this->projectSession->id)
        ->set('level_filter', '200')
        ->assertSee('LevelTwo Candidate')
        ->assertDontSee('LevelOne Candidate')
        ->set('level_filter', '100')
        ->assertSee('LevelOne Candidate')
        ->assertDontSee('LevelTwo Candidate');
});

it('allows coordinator to change approved topic and revoke topic approval in manage portal', function () {
    $student = Student::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Topic',
        'last_name' => 'Changer',
        'email' => 'topic.changer@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'overall_status' => 'Topic Pending',
    ]);

    $topic1 = ProjectTopic::create([
        'student_project_id' => $project->id,
        'topic_title' => 'Topic Option One',
        'description' => 'First option description',
        'topic_order' => 1,
        'status' => 'Submitted',
    ]);

    $topic2 = ProjectTopic::create([
        'student_project_id' => $project->id,
        'topic_title' => 'Topic Option Two',
        'description' => 'Second option description',
        'topic_order' => 2,
        'status' => 'Submitted',
    ]);

    // 1. Approve Topic 1
    Livewire::actingAs($this->adminUser)
        ->test('admin.projects.manage')
        ->call('openProjectTopicsReview', $project->id)
        ->set('selectedTopicIdToApprove', $topic1->id)
        ->set('topic_action', 'Approved')
        ->call('processProjectTopicsReview');

    $project->refresh();
    $topic1->refresh();
    $topic2->refresh();

    expect($project->approved_topic_id)->toBe($topic1->id)
        ->and($topic1->status)->toBe('Approved')
        ->and($topic2->status)->toBe('Rejected')
        ->and($project->overall_status)->toBe('Topic Approved');

    // 2. Change Approval to Topic 2
    Livewire::actingAs($this->adminUser)
        ->test('admin.projects.manage')
        ->call('openProjectTopicsReview', $project->id)
        ->set('selectedTopicIdToApprove', $topic2->id)
        ->set('topic_action', 'Approved')
        ->call('processProjectTopicsReview');

    $project->refresh();
    $topic1->refresh();
    $topic2->refresh();

    expect($project->approved_topic_id)->toBe($topic2->id)
        ->and($topic2->status)->toBe('Approved')
        ->and($topic1->status)->toBe('Rejected');

    // 3. Revoke Topic Approval
    Livewire::actingAs($this->adminUser)
        ->test('admin.projects.manage')
        ->call('revokeTopicApproval', $project->id);

    $project->refresh();
    $topic1->refresh();
    $topic2->refresh();

    expect($project->approved_topic_id)->toBeNull()
        ->and($project->overall_status)->toBe('Topic Pending')
        ->and($topic1->status)->toBe('Submitted')
        ->and($topic2->status)->toBe('Submitted');

    $this->assertDatabaseHas('project_activities', [
        'student_project_id' => $project->id,
        'action' => 'Topic Approval Revoked',
    ]);
});

it('allows coordinator to change and revoke topic approval in project workspace', function () {
    $role = Role::firstOrCreate(['role_name' => 'Super Admin']);
    $this->adminUser->roles()->syncWithoutDetaching([$role->role_id]);

    $student = Student::create([
        'institution_id' => $this->institution->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Workspace',
        'last_name' => 'Student',
        'email' => 'workspace.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'overall_status' => 'Topic Pending',
    ]);

    $topic1 = ProjectTopic::create([
        'student_project_id' => $project->id,
        'topic_title' => 'Workspace Topic 1',
        'topic_order' => 1,
        'status' => 'Submitted',
    ]);

    $topic2 = ProjectTopic::create([
        'student_project_id' => $project->id,
        'topic_title' => 'Workspace Topic 2',
        'topic_order' => 2,
        'status' => 'Submitted',
    ]);

    // Approve Topic 1 directly in workspace
    Livewire::actingAs($this->adminUser)
        ->test('pages::cms.projects.show', ['project' => $project])
        ->call('approveSpecificTopic', $topic1->id);

    $project->refresh();
    expect($project->approved_topic_id)->toBe($topic1->id)
        ->and($project->overall_status)->toBe('Topic Approved');

    // Switch to Topic 2 in workspace
    Livewire::actingAs($this->adminUser)
        ->test('pages::cms.projects.show', ['project' => $project])
        ->call('approveSpecificTopic', $topic2->id);

    $project->refresh();
    expect($project->approved_topic_id)->toBe($topic2->id);

    // Revoke topic approval in workspace
    Livewire::actingAs($this->adminUser)
        ->test('pages::cms.projects.show', ['project' => $project])
        ->call('revokeTopicApproval');

    $project->refresh();
    expect($project->approved_topic_id)->toBeNull()
        ->and($project->overall_status)->toBe('Topic Pending');
});

it('enforces strict RBAC separating Lecturer supervisors from Coordinator actions', function () {
    $student = Student::create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Rbac',
        'last_name' => 'Student',
        'email' => 'rbac.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'supervisor_id' => $this->staff->id,
        'overall_status' => StudentProject::STATUS_TOPIC_PENDING,
    ]);

    $topic = ProjectTopic::create([
        'student_project_id' => $project->id,
        'topic_title' => 'Lecturer Cannot Approve Me',
        'topic_order' => 1,
        'status' => 'Submitted',
    ]);

    // Lecturer does NOT have projects.view and cannot access Project Management
    expect($this->supervisorUser->can('projects.view'))->toBeFalse()
        ->and($this->supervisorUser->can('projects.supervise'))->toBeTrue();

    $this->actingAs($this->supervisorUser)
        ->get(route('cms.projects.index'))
        ->assertForbidden();

    // Even inside their own supervisee's workspace, Lecturer cannot approve topics or reassign supervisors
    Livewire::actingAs($this->supervisorUser)
        ->test('pages::cms.projects.show', ['project' => $project])
        ->call('approveSpecificTopic', $topic->id)
        ->assertForbidden();

    Livewire::actingAs($this->supervisorUser)
        ->test('pages::cms.projects.show', ['project' => $project])
        ->set('assign_supervisor_id', $this->staff->id)
        ->call('assignSupervisor')
        ->assertForbidden();

    expect($project->fresh()->approved_topic_id)->toBeNull();
});

it('isolates my-supervisions when staff record is missing and blocks reviewing unassigned supervisees', function () {
    $student = Student::create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Scoped',
        'last_name' => 'Student',
        'email' => 'scoped.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'supervisor_id' => $this->staff->id,
        'overall_status' => StudentProject::STATUS_IN_PROGRESS,
    ]);

    $submission = ProjectSubmission::create([
        'student_project_id' => $project->id,
        'stage_id' => $this->stage2->id,
        'version_number' => 1,
        'file_path' => 'project_submissions/ch1.pdf',
        'file_original_name' => 'ch1.pdf',
        'status' => 'Submitted',
    ]);

    // A Lecturer user with NO Staff record must see zero supervisees (no leak)
    $lecturerRole = Role::where('role_name', 'Lecturer')->firstOrFail();
    $orphanLecturer = User::factory()->create([
        'institution_id' => $this->institution->id,
        'email' => 'orphan.lecturer@example.com',
    ]);
    $orphanLecturer->roles()->sync([$lecturerRole->role_id]);

    Livewire::actingAs($orphanLecturer)
        ->test('lecturer.projects.my-supervisions')
        ->assertDontSee('Scoped Student');

    // Another Lecturer (not assigned to this project) cannot review the submission
    $otherStaff = Staff::create([
        'institution_id' => $this->institution->id,
        'role_id' => $lecturerRole->role_id,
        'first_name' => 'Other',
        'last_name' => 'Lecturer',
        'email' => 'other.lecturer@example.com',
        'staff_number' => 'STF/2026/099',
        'designation' => 'Lecturer',
    ]);
    $otherUser = User::where('email', 'other.lecturer@example.com')->firstOrFail();

    Livewire::actingAs($otherUser)
        ->test('lecturer.projects.my-supervisions')
        ->call('openReview', $submission->id)
        ->assertForbidden();
});

it('auto-satisfies stage 1 on topic approval, enforces strict sequential uploads, locks approved topics, and reaches Completed at 100%', function () {
    Storage::fake('public');

    $student = Student::create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Flow',
        'last_name' => 'Student',
        'email' => 'flow.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);
    $studentUser = User::where('email', $student->email)->firstOrFail();

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'current_stage_id' => $this->stage1->id,
        'overall_status' => StudentProject::STATUS_TOPIC_PENDING,
    ]);

    $topic = ProjectTopic::create([
        'student_project_id' => $project->id,
        'topic_title' => 'Approved Research Topic',
        'topic_order' => 1,
        'status' => 'Submitted',
    ]);

    // 1. Coordinator requests topic revision -> distinct 'Topic Revision Required' status
    $project->requestTopicModification('Clarify scope');
    expect($project->fresh()->overall_status)->toBe(StudentProject::STATUS_TOPIC_REVISION);

    // 2. Coordinator approves topic -> Stage 1 satisfied (50% of 2 stages), advances to Stage 2
    $project->approveTopic($topic->id);
    $project->refresh();
    expect($project->overall_status)->toBe(StudentProject::STATUS_TOPIC_APPROVED)
        ->and($project->progress_percentage)->toBe(50)
        ->and($project->current_stage_id)->toBe($this->stage2->id);

    // 3. Student cannot resubmit topics after approval (prevents split-brain)
    Livewire::actingAs($studentUser)
        ->test('student.projects.index')
        ->set('topic_1', 'Attempted Replacement Topic')
        ->call('submitTopics');

    expect($project->fresh()->overall_status)->toBe(StudentProject::STATUS_TOPIC_APPROVED)
        ->and($project->topics()->count())->toBe(1);

    // 4. Student cannot upload chapters before a supervisor is assigned
    Livewire::actingAs($studentUser)
        ->test('student.projects.index')
        ->set('selected_stage_id', $this->stage2->id)
        ->set('submission_file', UploadedFile::fake()->create('ch1.pdf', 100, 'application/pdf'))
        ->call('uploadChapterSubmission');

    expect($project->submissions()->count())->toBe(0);

    // 5. Assign supervisor, then student uploads Stage 2 -> allowed; duplicate pending upload blocked
    $project->update(['supervisor_id' => $this->staff->id]);

    Livewire::actingAs($studentUser)
        ->test('student.projects.index')
        ->set('selected_stage_id', $this->stage2->id)
        ->set('submission_file', UploadedFile::fake()->create('ch1-v1.pdf', 100, 'application/pdf'))
        ->call('uploadChapterSubmission');

    expect($project->submissions()->count())->toBe(1);

    // Duplicate upload while v1 is still Submitted is blocked
    Livewire::actingAs($studentUser)
        ->test('student.projects.index')
        ->set('selected_stage_id', $this->stage2->id)
        ->set('submission_file', UploadedFile::fake()->create('ch1-v2.pdf', 100, 'application/pdf'))
        ->call('uploadChapterSubmission');

    expect($project->submissions()->count())->toBe(1);

    // 6. Supervisor approves Stage 2 -> reaches 100% and Completed with completed_at set
    $sub = $project->submissions()->firstOrFail();

    Livewire::actingAs($this->supervisorUser)
        ->test('lecturer.projects.my-supervisions')
        ->call('openReview', $sub->id)
        ->set('review_status', 'Approved')
        ->call('submitReview');

    $project->refresh();
    expect($project->progress_percentage)->toBe(100)
        ->and($project->overall_status)->toBe(StudentProject::STATUS_COMPLETED)
        ->and($project->completed_at)->not->toBeNull();
});

it('reconciles split-brain topics, stale pending submissions, and stuck progress via artisan command', function () {
    $student = Student::create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program2Yr->id,
        'first_name' => 'Reconcile',
        'last_name' => 'Student',
        'email' => 'reconcile.student@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    $project = StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $this->projectSession->id,
        'student_id' => $student->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program2Yr->id,
        'supervisor_id' => $this->staff->id,
        'current_stage_id' => $this->stage1->id,
        'overall_status' => StudentProject::STATUS_TOPIC_PENDING,
        'progress_percentage' => 50,
    ]);

    $approvedTopic = ProjectTopic::create([
        'student_project_id' => $project->id,
        'topic_title' => 'Original Approved Topic',
        'topic_order' => 1,
        'status' => 'Approved',
    ]);
    $project->update(['approved_topic_id' => $approvedTopic->id]);

    // Simulate split-brain stale submitted topic + stale pending submission behind approved stage 2
    ProjectTopic::create([
        'student_project_id' => $project->id,
        'topic_title' => 'Stale Resubmitted Topic',
        'topic_order' => 1,
        'status' => 'Submitted',
    ]);

    $staleSub = ProjectSubmission::create([
        'student_project_id' => $project->id,
        'stage_id' => $this->stage2->id,
        'version_number' => 1,
        'file_path' => 'project_submissions/v1.pdf',
        'file_original_name' => 'v1.pdf',
        'status' => 'Submitted',
    ]);

    ProjectSubmission::create([
        'student_project_id' => $project->id,
        'stage_id' => $this->stage2->id,
        'version_number' => 2,
        'file_path' => 'project_submissions/v2.pdf',
        'file_original_name' => 'v2.pdf',
        'status' => 'Approved',
    ]);

    $this->artisan('projects:reconcile-statuses')->assertSuccessful();

    $project->refresh();
    $staleSub->refresh();

    expect($project->topics()->count())->toBe(1)
        ->and($staleSub->status)->toBe('Superseded')
        ->and($project->progress_percentage)->toBe(100)
        ->and($project->overall_status)->toBe(StudentProject::STATUS_COMPLETED)
        ->and($project->completed_at)->not->toBeNull();
});
