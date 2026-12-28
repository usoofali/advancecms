<?php

use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\AttendanceRecord;
use App\Models\CaResult;
use App\Models\CaTest;
use App\Models\Course;
use App\Models\CourseAllocation;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\PlacementType;
use App\Models\Program;
use App\Models\ProjectSession;
use App\Models\Result;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\StudentPlacement;
use App\Models\StudentProject;
use App\Models\User;
use App\Services\BatchCourseRegistrationService;
use App\Services\ResultsFilterService;
use App\Services\StudentInvoiceService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);

    $this->institution = Institution::factory()->create();
    $this->department = Department::factory()->for($this->institution)->create();
    $this->program = Program::factory()->for($this->institution)->for($this->department)->create([
        'duration_years' => 3,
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
        'program_id' => $this->program->id,
        'course_code' => 'CHE101',
        'title' => 'Intro to Community Health',
        'credit_unit' => 3,
        'level' => 100,
        'semester' => 1,
        'status' => 'active',
    ]);

    $adminRole = Role::where('role_name', 'Institutional Admin')->firstOrFail();
    $this->admin = User::factory()->create(['institution_id' => $this->institution->id]);
    $this->admin->roles()->sync([$adminRole->role_id]);

    $this->activeStudent = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program->id,
        'first_name' => 'Active',
        'last_name' => 'Scholar',
        'matric_number' => 'CMS/CHE/2026/001',
        'admission_year' => '2026',
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $this->suspendedStudent = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program->id,
        'first_name' => 'Suspended',
        'last_name' => 'Hidden',
        'matric_number' => 'CMS/CHE/2026/002',
        'admission_year' => '2026',
        'entry_level' => 100,
        'status' => 'suspended',
    ]);

    $this->graduatedStudent = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program->id,
        'first_name' => 'Graduated',
        'last_name' => 'Alumni',
        'matric_number' => 'CMS/CHE/2023/003',
        'admission_year' => '2023',
        'entry_level' => 100,
        'status' => 'graduated',
    ]);
});

test('course registration and batch registration exclude suspended and non-active students', function (): void {
    $service = app(BatchCourseRegistrationService::class);
    $summary = $service->registerChunk(
        [$this->activeStudent->id, $this->suspendedStudent->id],
        $this->institution->id,
        $this->session->id,
        $this->semester->id
    );

    expect($summary['students_processed'])->toBe(1)
        ->and(CourseRegistration::where('student_id', $this->activeStudent->id)->exists())->toBeTrue()
        ->and(CourseRegistration::where('student_id', $this->suspendedStudent->id)->exists())->toBeFalse();

    Livewire::actingAs($this->admin)
        ->test('pages::cms.students.registration')
        ->assertSee($this->activeStudent->matric_number)
        ->assertDontSee($this->suspendedStudent->matric_number);

    Livewire::actingAs($this->admin)
        ->test('pages::cms.students.manage-registrations')
        ->set('session_id', $this->session->id)
        ->assertSee($this->activeStudent->matric_number)
        ->assertDontSee($this->suspendedStudent->matric_number);
});

test('placements and academic projects hide suspended students', function (): void {
    $org = Organization::create([
        'institution_id' => $this->institution->id,
        'name' => 'General Hospital',
        'type' => 'hospital',
        'address' => 'Main Road',
        'active_status' => true,
    ]);
    $placementType = PlacementType::create([
        'name' => 'Clinical',
        'is_active' => true,
    ]);

    StudentPlacement::create([
        'student_id' => $this->activeStudent->id,
        'organization_id' => $org->id,
        'placement_type_id' => $placementType->id,
        'academic_session' => $this->session->name,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addMonths(3)->toDateString(),
        'status' => 'active',
        'approval_status' => 'approved',
    ]);
    StudentPlacement::create([
        'student_id' => $this->suspendedStudent->id,
        'organization_id' => $org->id,
        'placement_type_id' => $placementType->id,
        'academic_session' => $this->session->name,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addMonths(3)->toDateString(),
        'status' => 'active',
        'approval_status' => 'approved',
    ]);

    Livewire::actingAs($this->admin)
        ->test('admin.placements.manage')
        ->assertSee($this->activeStudent->matric_number)
        ->assertDontSee($this->suspendedStudent->matric_number);

    $projectSession = ProjectSession::create([
        'institution_id' => $this->institution->id,
        'academic_session_id' => $this->session->id,
        'title' => '2026/2027 Projects',
        'status' => 'Active',
    ]);

    StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $projectSession->id,
        'student_id' => $this->activeStudent->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program->id,
        'overall_status' => StudentProject::STATUS_TOPIC_PENDING,
    ]);
    StudentProject::create([
        'institution_id' => $this->institution->id,
        'project_session_id' => $projectSession->id,
        'student_id' => $this->suspendedStudent->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program->id,
        'overall_status' => StudentProject::STATUS_TOPIC_PENDING,
    ]);

    Livewire::actingAs($this->admin)
        ->test('admin.projects.manage')
        ->set('selectedSessionId', $projectSession->id)
        ->assertSee($this->activeStudent->matric_number)
        ->assertDontSee($this->suspendedStudent->matric_number);
});

test('result entry shows active only while view results shows active and graduated but hides suspended', function (): void {
    foreach ([$this->activeStudent, $this->suspendedStudent, $this->graduatedStudent] as $stu) {
        CourseRegistration::create([
            'institution_id' => $this->institution->id,
            'student_id' => $stu->id,
            'course_id' => $this->course->id,
            'academic_session_id' => $this->session->id,
            'semester_id' => $this->semester->id,
            'status' => 'registered',
        ]);

        Result::create([
            'institution_id' => $this->institution->id,
            'student_id' => $stu->id,
            'course_id' => $this->course->id,
            'academic_session_id' => $this->session->id,
            'semester_id' => $this->semester->id,
            'ca_score' => 20,
            'exam_score' => 50,
            'total_score' => 70,
        ]);
    }

    // Result Entry: ONLY active student
    Livewire::actingAs($this->admin)
        ->test('pages::cms.results.entry')
        ->set('session_id', $this->session->id)
        ->set('semester_id', $this->semester->id)
        ->set('course_id', $this->course->id)
        ->assertSee($this->activeStudent->matric_number)
        ->assertDontSee($this->suspendedStudent->matric_number)
        ->assertDontSee($this->graduatedStudent->matric_number);

    // View Results (ResultsFilterService): active AND graduated visible, suspended hidden
    $visibleStudentIds = ResultsFilterService::newFilteredQuery([
        'institution_id' => $this->institution->id,
        'session_id' => $this->session->id,
        'semester_id' => $this->semester->id,
        'course_id' => $this->course->id,
    ])->pluck('student_id')->all();

    expect($visibleStudentIds)
        ->toContain($this->activeStudent->id)
        ->toContain($this->graduatedStudent->id)
        ->not->toContain($this->suspendedStudent->id);
});

test('finances, attendance, and online CA tests exclude suspended students', function (): void {
    // 1. Finances
    $invoice = Invoice::create([
        'institution_id' => $this->institution->id,
        'academic_session_id' => $this->session->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program->id,
        'level' => '100',
        'title' => '100L Tuition',
        'category' => 'registration',
        'status' => 'published',
        'due_date' => now()->addMonth(),
        'created_by' => $this->admin->id,
    ]);
    InvoiceItem::create(['invoice_id' => $invoice->id, 'item_name' => 'Tuition', 'amount' => 50000]);

    $invoiceService = app(StudentInvoiceService::class);
    expect($invoiceService->isEligible($this->activeStudent, $invoice))->toBeTrue()
        ->and($invoiceService->isEligible($this->suspendedStudent, $invoice))->toBeFalse()
        ->and($invoiceService->forceGenerate($invoice, '100'))->toBe(1);

    // Even if a suspended student already had an older StudentInvoice + Payment, it is hidden in lists
    $activeInv = StudentInvoice::where('student_id', $this->activeStudent->id)->firstOrFail();
    $suspendedInv = StudentInvoice::create([
        'institution_id' => $this->institution->id,
        'student_id' => $this->suspendedStudent->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 50000,
        'amount_paid' => 0,
        'balance' => 50000,
        'status' => 'pending',
    ]);

    Payment::create([
        'institution_id' => $this->institution->id,
        'student_invoice_id' => $activeInv->id,
        'amount_paid' => 50000,
        'payment_method' => 'cash',
        'reference' => 'REF-ACTIVE-001',
        'status' => 'pending',
    ]);
    Payment::create([
        'institution_id' => $this->institution->id,
        'student_invoice_id' => $suspendedInv->id,
        'amount_paid' => 50000,
        'payment_method' => 'cash',
        'reference' => 'REF-SUSPENDED-002',
        'status' => 'pending',
    ]);

    Livewire::actingAs($this->admin)
        ->test('pages::cms.invoices.student-invoices', ['invoice' => $invoice])
        ->assertSee($this->activeStudent->matric_number)
        ->assertDontSee($this->suspendedStudent->matric_number);

    Livewire::actingAs($this->admin)
        ->test('pages::cms.invoices.payment-index')
        ->assertSee('REF-ACTIVE-001')
        ->assertDontSee('REF-SUSPENDED-002');

    // 2. Attendance
    foreach ([$this->activeStudent, $this->suspendedStudent] as $stu) {
        CourseRegistration::create([
            'institution_id' => $this->institution->id,
            'student_id' => $stu->id,
            'course_id' => $this->course->id,
            'academic_session_id' => $this->session->id,
            'semester_id' => $this->semester->id,
            'status' => 'registered',
        ]);
    }

    $allocation = CourseAllocation::create([
        'institution_id' => $this->institution->id,
        'course_id' => $this->course->id,
        'user_id' => $this->admin->id,
        'academic_session_id' => $this->session->id,
        'semester_id' => $this->semester->id,
    ]);

    $attendance = Attendance::create([
        'institution_id' => $this->institution->id,
        'course_allocation_id' => $allocation->id,
        'date' => today(),
        'total_present' => 2,
        'total_absent' => 0,
        'status' => 'submitted',
    ]);

    AttendanceRecord::create(['attendance_id' => $attendance->id, 'student_id' => $this->activeStudent->id, 'is_present' => true]);
    AttendanceRecord::create(['attendance_id' => $attendance->id, 'student_id' => $this->suspendedStudent->id, 'is_present' => true]);

    Livewire::actingAs($this->admin)
        ->test('pages::cms.attendance.manage')
        ->call('showStudentList', $attendance->id)
        ->assertSee($this->activeStudent->matric_number)
        ->assertDontSee($this->suspendedStudent->matric_number);

    // 3. Online CA Tests (Access & Results)
    $caTest = CaTest::create([
        'institution_id' => $this->institution->id,
        'course_id' => $this->course->id,
        'academic_session_id' => $this->session->id,
        'semester_id' => $this->semester->id,
        'created_by' => $this->admin->id,
        'title' => 'CA Test 1',
        'duration_minutes' => 30,
        'total_marks' => 15,
        'status' => 'published',
    ]);

    CaResult::create([
        'ca_test_id' => $caTest->id,
        'student_id' => $this->activeStudent->id,
        'raw_score' => 12,
        'normalized_score' => 12,
    ]);
    CaResult::create([
        'ca_test_id' => $caTest->id,
        'student_id' => $this->suspendedStudent->id,
        'raw_score' => 14,
        'normalized_score' => 14,
    ]);

    Livewire::actingAs($this->admin)
        ->test('pages::cms.ca-tests.lecturer.access')
        ->set('test_id', $caTest->id)
        ->assertSee($this->activeStudent->matric_number)
        ->assertDontSee($this->suspendedStudent->matric_number);

    Livewire::actingAs($this->admin)
        ->test('pages::cms.ca-tests.lecturer.results')
        ->set('session_id', $this->session->id)
        ->set('semester_id', $this->semester->id)
        ->set('course_id', $this->course->id)
        ->set('test_id', $caTest->id)
        ->assertSee($this->activeStudent->matric_number)
        ->assertDontSee($this->suspendedStudent->matric_number);
});
