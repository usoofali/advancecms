<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use App\Services\PaymentAccessService;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('it correctly identifies required invoices for the student level', function () {
    $institution = Institution::factory()->create();
    $session = AcademicSession::factory()->create(['name' => '2025/2026']);
    $semester = Semester::factory()->create(['academic_session_id' => $session->id, 'name' => 'first']);

    $department = Department::factory()->create(['institution_id' => $institution->id]);
    $program = Program::factory()->create([
        'department_id' => $department->id,
        'institution_id' => $institution->id,
        'duration_years' => 3,
    ]);

    // Student in 300L (2023 intake, 2025/2026 session)
    $student = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'admission_year' => 2023,
        'entry_level' => 100,
    ]);

    // Required Invoice template for 200L in the same program
    $invoice200 = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'target_type' => 'program',
        'department_id' => $department->id,
        'program_id' => $program->id,
        'level' => '200',
        'is_required_for_results' => true,
        'status' => 'published',
    ]);

    // Required Invoice template for 300L (same program) - UNPAID
    $invoice300 = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'target_type' => 'program',
        'department_id' => $department->id,
        'program_id' => $program->id,
        'level' => '300',
        'is_required_for_results' => true,
        'status' => 'published',
    ]);

    $service = app(PaymentAccessService::class);
    $missing = $service->getMissingInvoicesForResults($student, $session, $semester);

    // CURRENT BEHAVIOR (BUGGY): It returns both because it ignores 'level' constraint if target_type is 'program'.
    // We want it to ONLY return the 300L one.

    expect($missing)->toHaveCount(1);
    expect($missing->first()->id)->toBe($invoice300->id);
    expect($missing->pluck('id'))->not->toContain($invoice200->id);
});

test('it correctly evaluates allowable payment percentage threshold for access restrictions', function () {
    $institution = Institution::factory()->create();
    $session = AcademicSession::factory()->create(['name' => '2025/2026']);
    $semester = Semester::factory()->create(['academic_session_id' => $session->id, 'name' => 'first']);

    $department = Department::factory()->create(['institution_id' => $institution->id]);
    $program = Program::factory()->create([
        'department_id' => $department->id,
        'institution_id' => $institution->id,
        'duration_years' => 3,
    ]);

    $student = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    // Invoice requiring 50% payment for exam card
    $invoiceExams = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'target_type' => 'dept',
        'department_id' => $department->id,
        'is_required_for_exams' => true,
        'required_percent_for_exams' => 50,
        'status' => 'published',
    ]);

    // Student invoice with 50% payment (5,000 paid out of 10,000)
    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoiceExams->id,
        'total_amount' => 10000,
        'amount_paid' => 5000,
        'balance' => 5000,
        'status' => 'partial',
    ]);

    $service = app(PaymentAccessService::class);
    $missingExams = $service->getMissingInvoicesForExamCard($student, $session, $semester);

    // 50% paid meets the 50% threshold, so not missing
    expect($missingExams)->toBeEmpty();

    // Now test with 40% paid on a 50% required invoice
    $invoiceResults = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'target_type' => 'dept',
        'department_id' => $department->id,
        'is_required_for_results' => true,
        'required_percent_for_results' => 50,
        'status' => 'published',
    ]);

    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoiceResults->id,
        'total_amount' => 10000,
        'amount_paid' => 4000,
        'balance' => 6000,
        'status' => 'partial',
    ]);

    $missingResults = $service->getMissingInvoicesForResults($student, $session, $semester);

    // 40% paid is less than 50% required, so invoice IS missing
    expect($missingResults)->toHaveCount(1);
    expect($missingResults->first()->id)->toBe($invoiceResults->id);
});

test('it correctly evaluates payment threshold for placements and projects access', function () {
    $institution = Institution::factory()->create();
    $session = AcademicSession::factory()->create(['name' => '2025/2026']);

    $department = Department::factory()->create(['institution_id' => $institution->id]);
    $program = Program::factory()->create([
        'department_id' => $department->id,
        'institution_id' => $institution->id,
        'duration_years' => 3,
    ]);

    $student = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'admission_year' => 2025,
        'entry_level' => 100,
    ]);

    // 1. Placement Invoice: requires 60% payment
    $invoicePlacement = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'target_type' => 'dept',
        'department_id' => $department->id,
        'is_required_for_placements' => true,
        'required_percent_for_placements' => 60,
        'status' => 'published',
    ]);

    // 2. Project Invoice: requires 50% payment
    $invoiceProject = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'target_type' => 'dept',
        'department_id' => $department->id,
        'is_required_for_projects' => true,
        'required_percent_for_projects' => 50,
        'status' => 'published',
    ]);

    $service = app(PaymentAccessService::class);

    // No student invoices recorded yet: both should be missing
    expect($service->getMissingInvoicesForPlacements($student, $session))->toHaveCount(1)
        ->and($service->getMissingInvoicesForProjects($student, $session))->toHaveCount(1);

    // Student pays 50% on placement invoice (50% < 60% required) -> still missing
    $studentInvPlacement = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoicePlacement->id,
        'total_amount' => 10000,
        'amount_paid' => 5000,
        'balance' => 5000,
        'status' => 'partial',
    ]);

    expect($service->getMissingInvoicesForPlacements($student, $session))->toHaveCount(1);

    // Student tops up placement payment to 60% (6,000 / 10,000) -> now access granted
    $studentInvPlacement->update([
        'amount_paid' => 6000,
        'balance' => 4000,
    ]);
    expect($service->getMissingInvoicesForPlacements($student, $session))->toBeEmpty();

    // Student pays 50% on project invoice (50% meets 50% required) -> access granted
    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoiceProject->id,
        'total_amount' => 20000,
        'amount_paid' => 10000,
        'balance' => 10000,
        'status' => 'partial',
    ]);

    expect($service->getMissingInvoicesForProjects($student, $session))->toBeEmpty();
});

test('previous session unpaid exam-required invoice blocks current session exam card until paid and pre-admission sessions do not', function () {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
    Notification::fake();

    $institution = Institution::factory()->create();
    $preAdmissionSession = AcademicSession::create(['name' => '2024/2025', 'status' => 'closed']);
    $previousSession = AcademicSession::create(['name' => '2025/2026', 'status' => 'closed']);
    $currentSession = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);

    $prevSemester = Semester::create(['academic_session_id' => $previousSession->id, 'name' => 'first', 'status' => 'closed']);
    $currentSemester = Semester::create(['academic_session_id' => $currentSession->id, 'name' => 'first', 'status' => 'active']);

    $department = Department::factory()->create(['institution_id' => $institution->id]);
    $program = Program::factory()->create([
        'department_id' => $department->id,
        'institution_id' => $institution->id,
        'duration_years' => 3,
    ]);

    $student = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Sani',
        'last_name' => 'Bello',
        'gender' => 'male',
        'email' => 'sani.bello@example.com',
        'admission_year' => 2025,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    // Pre-admission session (2024/2025) exam invoice should NOT affect 2025-intake student
    $preAdmissionInvoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $preAdmissionSession->id,
        'department_id' => $department->id,
        'level' => '100',
        'title' => '2024/2025 Exam Fee',
        'is_required_for_exams' => true,
        'required_percent_for_exams' => 100,
        'status' => 'published',
    ]);
    InvoiceItem::create([
        'invoice_id' => $preAdmissionInvoice->id,
        'item_name' => 'Old Exam Fee',
        'amount' => 5000,
    ]);

    // Previous session (2025/2026, student was 100L) unpaid exam invoice
    $previousInvoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $previousSession->id,
        'semester_id' => $prevSemester->id,
        'department_id' => $department->id,
        'level' => '100',
        'title' => '2025/2026 Exam Fee',
        'category' => Invoice::CATEGORY_EXAM,
        'is_required_for_exams' => true,
        'required_percent_for_exams' => 100,
        'status' => 'published',
    ]);
    InvoiceItem::create([
        'invoice_id' => $previousInvoice->id,
        'item_name' => 'Previous Session Exam Fee',
        'amount' => 15000,
    ]);

    // Current session (2026/2027, student is 200L) paid in full
    $currentInvoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $currentSession->id,
        'semester_id' => $currentSemester->id,
        'department_id' => $department->id,
        'level' => '200',
        'title' => '2026/2027 Exam Fee',
        'is_required_for_exams' => true,
        'required_percent_for_exams' => 100,
        'status' => 'published',
    ]);
    InvoiceItem::create([
        'invoice_id' => $currentInvoice->id,
        'item_name' => 'Current Session Exam Fee',
        'amount' => 20000,
    ]);

    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $currentInvoice->id,
        'total_amount' => 20000,
        'amount_paid' => 20000,
        'balance' => 0,
        'status' => 'paid',
    ]);

    $service = app(PaymentAccessService::class);
    $missing = $service->getMissingInvoicesForExamCard($student, $currentSession, $currentSemester);

    expect($missing)->toHaveCount(1)
        ->and($missing->first()->id)->toBe($previousInvoice->id);

    $studentUser = User::where('email', $student->email)->firstOrFail();
    $this->actingAs($studentUser);

    // Exam card is locked showing the unpaid previous session invoice
    Livewire::test('pages::cms.students.exam-card')
        ->set('session_id', $currentSession->id)
        ->set('semester_id', $currentSemester->id)
        ->assertSeeText('Examination Fee Payment Required')
        ->assertSeeText('2025/2026 Exam Fee')
        ->assertSeeText('Examination Fee')
        ->assertSeeText('First Semester')
        ->assertSeeText('2025/2026')
        ->assertDontSeeText('2024/2025 Exam Fee');

    // Paying the previous session invoice unlocks the current session exam card cleanly without slanted stamp text
    $prevStudentInvoice = StudentInvoice::where('student_id', $student->id)
        ->where('invoice_id', $previousInvoice->id)
        ->firstOrFail();

    $prevStudentInvoice->update([
        'amount_paid' => 15000,
        'balance' => 0,
        'status' => 'paid',
    ]);

    expect($service->getMissingInvoicesForExamCard($student, $currentSession, $currentSemester))->toBeEmpty();

    Livewire::test('pages::cms.students.exam-card')
        ->set('session_id', $currentSession->id)
        ->set('semester_id', $currentSemester->id)
        ->assertSeeText('Student Examination Card')
        ->assertSeeText('Examination Officer Signature, Stamp & Date')
        ->assertDontSeeText('EXAMINATION OFFICER OFFICIAL STAMP');
});
