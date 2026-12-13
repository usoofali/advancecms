<?php

use App\Mail\PaymentApproved;
use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
    Notification::fake();
    Mail::fake();
});

it('allows payment verifier to see eligible ungenerated invoices and generate one for the student', function (): void {
    $institution = Institution::factory()->create();
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $secondSemester = Semester::create(['academic_session_id' => $session->id, 'name' => 'second', 'status' => 'active']);
    $deptA = Department::factory()->for($institution)->create(['name' => 'Community Health']);
    $deptB = Department::factory()->for($institution)->create(['name' => 'Medical Lab']);

    $programA = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $deptA->id,
    ]);

    $student = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $programA->id,
        'first_name' => 'Rukayya',
        'last_name' => 'Usman',
        'gender' => 'female',
        'email' => 'rukayya.usman@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $verifier = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $eligibleInvoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'semester_id' => $secondSemester->id,
        'department_id' => $deptA->id,
        'program_id' => $programA->id,
        'title' => 'CHEW Departmental Fee',
        'category' => Invoice::CATEGORY_EXAM,
        'status' => 'published',
        'created_by' => $verifier->id,
    ]);
    InvoiceItem::create([
        'invoice_id' => $eligibleInvoice->id,
        'item_name' => 'Departmental Levy',
        'amount' => 25000,
    ]);

    $ineligibleInvoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $deptB->id,
        'title' => 'MLT Lab Fee',
        'status' => 'published',
        'created_by' => $verifier->id,
    ]);
    InvoiceItem::create([
        'invoice_id' => $ineligibleInvoice->id,
        'item_name' => 'Lab Levy',
        'amount' => 15000,
    ]);

    $this->actingAs($verifier);

    Livewire::test('pages::cms.students.show', ['student' => $student])
        ->assertSuccessful()
        ->assertSeeText('Available Ungenerated Invoices')
        ->assertSeeText('CHEW Departmental Fee')
        ->assertSeeText('Examination Fee')
        ->assertSeeText('Second Semester')
        ->assertSeeText('Generate Invoice')
        ->assertDontSeeText('MLT Lab Fee')
        ->call('generateStudentInvoice', $eligibleInvoice->id)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    Livewire::test('pages::cms.invoices.invoice-index')
        ->assertSuccessful()
        ->assertSeeText('CHEW Departmental Fee')
        ->assertSeeText('Examination Fee')
        ->assertSeeText('Second Semester');

    Livewire::test('pages::cms.invoices.student-invoices', ['invoice' => $eligibleInvoice])
        ->assertSuccessful()
        ->assertSeeText('Examination Fee')
        ->assertSeeText('Second Semester');

    $studentUser = User::where('email', $student->email)->firstOrFail();
    $this->actingAs($studentUser);

    Livewire::test('pages::cms.students.portal-invoices')
        ->assertSuccessful()
        ->assertSeeText('CHEW Departmental Fee')
        ->assertSeeText('Examination Fee')
        ->assertSeeText('Second Semester');

    $this->actingAs($verifier);

    $generated = StudentInvoice::query()
        ->where('student_id', $student->id)
        ->where('invoice_id', $eligibleInvoice->id)
        ->first();

    expect($generated)->not->toBeNull()
        ->and((float) $generated->total_amount)->toBe(25000.0)
        ->and((float) $generated->balance)->toBe(25000.0)
        ->and($generated->status)->toBe('pending');
});

it('records a pending payment without updating student invoice balance or issuing a receipt', function (): void {
    $institution = Institution::factory()->create();
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
    ]);

    $student = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Bashiru',
        'last_name' => 'Hassan',
        'gender' => 'male',
        'email' => 'bashiru.hassan@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $verifier = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'title' => 'First Semester Levy',
        'category' => Invoice::CATEGORY_REGISTRATION,
        'created_by' => $verifier->id,
    ]);

    $studentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 40000,
        'amount_paid' => 0,
        'balance' => 40000,
        'status' => 'pending',
    ]);

    $this->actingAs($verifier);

    Livewire::test('pages::cms.students.show', ['student' => $student])
        ->assertSeeText('Registration Fee')
        ->call('openRecordPaymentModal', $studentInvoice->id)
        ->assertSet('recordingStudentInvoiceId', $studentInvoice->id)
        ->assertSet('paymentAmount', 40000.0)
        ->set('paymentAmount', 15000)
        ->set('paymentMethod', 'bank_transfer')
        ->set('paymentReference', 'PEND-REF-001')
        ->set('paymentOutcome', 'pending')
        ->call('saveStudentPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    $payment = Payment::query()->where('student_invoice_id', $studentInvoice->id)->first();
    $studentInvoice->refresh();

    expect($payment)->not->toBeNull()
        ->and($payment->status)->toBe('pending')
        ->and((float) $payment->amount_paid)->toBe(15000.0)
        ->and($payment->reference)->toBe('PEND-REF-001')
        ->and(Receipt::query()->where('payment_id', $payment->id)->exists())->toBeFalse()
        ->and((float) $studentInvoice->amount_paid)->toBe(0.0)
        ->and((float) $studentInvoice->balance)->toBe(40000.0)
        ->and($studentInvoice->status)->toBe('pending');

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('records immediate paid partial and full payments, issues receipts, updates balances, and sends approval emails', function (): void {
    $institution = Institution::factory()->create();
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
    ]);

    $student = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Maryam',
        'last_name' => 'Ibrahim',
        'gender' => 'female',
        'email' => 'maryam.ibrahim@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $verifier = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'title' => 'School Tuition',
        'created_by' => $verifier->id,
    ]);

    $studentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 50000,
        'amount_paid' => 0,
        'balance' => 50000,
        'status' => 'pending',
    ]);

    $this->actingAs($verifier);

    // 1. Partial immediate payment
    Livewire::test('pages::cms.students.show', ['student' => $student])
        ->call('openRecordPaymentModal', $studentInvoice->id)
        ->set('paymentAmount', 30000)
        ->set('paymentMethod', 'pos')
        ->set('paymentReference', '')
        ->set('paymentOutcome', 'paid')
        ->call('saveStudentPayment')
        ->assertHasNoErrors()
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    $studentInvoice->refresh();
    $firstPayment = Payment::query()->where('student_invoice_id', $studentInvoice->id)->first();

    expect($firstPayment)->not->toBeNull()
        ->and($firstPayment->status)->toBe('success')
        ->and($firstPayment->payment_method)->toBe('pos')
        ->and($firstPayment->receipt)->not->toBeNull()
        ->and((float) $studentInvoice->amount_paid)->toBe(30000.0)
        ->and((float) $studentInvoice->balance)->toBe(20000.0)
        ->and($studentInvoice->status)->toBe('partial');

    // 2. Remaining balance immediate payment
    $component = Livewire::test('pages::cms.students.show', ['student' => $student])
        ->call('openRecordPaymentModal', $studentInvoice->id)
        ->assertSet('paymentAmount', 20000.0)
        ->set('paymentMethod', 'cash')
        ->set('paymentOutcome', 'paid')
        ->call('saveStudentPayment')
        ->assertHasNoErrors()
        ->assertSeeText('Payments (2)')
        ->assertSeeText($firstPayment->reference)
        ->assertSeeText('Receipt');

    expect($component->html())->toContain(route('cms.invoices.receipt.print', $firstPayment->receipt->receipt_number));

    $studentInvoice->refresh();

    expect((float) $studentInvoice->amount_paid)->toBe(50000.0)
        ->and((float) $studentInvoice->balance)->toBe(0.0)
        ->and($studentInvoice->status)->toBe('paid')
        ->and(Payment::query()->where('student_invoice_id', $studentInvoice->id)->count())->toBe(2)
        ->and(Receipt::query()->whereIn('payment_id', Payment::query()->where('student_invoice_id', $studentInvoice->id)->pluck('id'))->count())->toBe(2);

    Mail::assertQueued(PaymentApproved::class, 2);
});

it('rejects overpayments, non-positive amounts, duplicate references, and orphan or cancelled invoices', function (): void {
    $institution = Institution::factory()->create();
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
    ]);

    $student = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Yusuf',
        'last_name' => 'Lawal',
        'gender' => 'male',
        'email' => 'yusuf.lawal@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $otherStudent = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Other',
        'last_name' => 'Student',
        'gender' => 'male',
        'email' => 'other.student@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $verifier = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'created_by' => $verifier->id,
    ]);

    $deletedParentInvoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'created_by' => $verifier->id,
    ]);

    $studentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 10000,
        'amount_paid' => 0,
        'balance' => 10000,
        'status' => 'pending',
    ]);

    $cancelledInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 10000,
        'amount_paid' => 0,
        'balance' => 10000,
        'status' => 'cancelled',
    ]);

    $otherStudentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $otherStudent->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 10000,
        'amount_paid' => 0,
        'balance' => 10000,
        'status' => 'pending',
    ]);

    $orphanInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $deletedParentInvoice->id,
        'total_amount' => 10000,
        'amount_paid' => 0,
        'balance' => 10000,
        'status' => 'pending',
    ]);

    Schema::table('student_invoices', function (Blueprint $table): void {
        $table->dropForeign(['invoice_id']);
    });
    DB::table('invoices')->where('id', $deletedParentInvoice->id)->delete();

    Payment::create([
        'institution_id' => $institution->id,
        'student_invoice_id' => $studentInvoice->id,
        'amount_paid' => 1000,
        'payment_method' => 'cash',
        'payment_type' => 'manual',
        'reference' => 'EXISTING-REF-1',
        'status' => 'pending',
    ]);

    $this->actingAs($verifier);

    // Overpayment and non-positive amount fail validation
    Livewire::test('pages::cms.students.show', ['student' => $student])
        ->call('openRecordPaymentModal', $studentInvoice->id)
        ->set('paymentAmount', 10001)
        ->set('paymentOutcome', 'paid')
        ->call('saveStudentPayment')
        ->assertHasErrors(['paymentAmount'])
        ->set('paymentAmount', 0)
        ->call('saveStudentPayment')
        ->assertHasErrors(['paymentAmount'])
        ->set('paymentAmount', 5000)
        ->set('paymentReference', 'EXISTING-REF-1')
        ->call('saveStudentPayment')
        ->assertHasErrors(['paymentReference']);

    // Cancelled, orphan, and other student's invoices cannot accept payments
    Livewire::test('pages::cms.students.show', ['student' => $student])
        ->call('openRecordPaymentModal', $cancelledInvoice->id)
        ->assertSet('recordingStudentInvoiceId', null)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error')
        ->call('openRecordPaymentModal', $orphanInvoice->id)
        ->assertSet('recordingStudentInvoiceId', null)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error')
        ->call('openRecordPaymentModal', $otherStudentInvoice->id)
        ->assertSet('recordingStudentInvoiceId', null)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error');
});

it('forbids users without payments.verify permission from generating invoices or recording payments on student show', function (): void {
    $institution = Institution::factory()->create();
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
    ]);

    $student = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Amira',
        'last_name' => 'Lawal',
        'gender' => 'female',
        'email' => 'amira.lawal@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $viewerRole = Role::create([
        'role_name' => 'Student Profile Viewer',
        'description' => 'Can view student profiles without payment verification permission',
    ]);
    $viewerRole->permissions()->attach(
        Permission::whereIn('permission_name', ['students.view', 'students.view_dept'])->pluck('permission_id')
    );

    $viewer = User::factory()->for($institution)->create();
    $viewer->roles()->attach($viewerRole->role_id);

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'title' => 'Locked Template',
        'status' => 'published',
        'created_by' => $viewer->id,
    ]);
    InvoiceItem::create([
        'invoice_id' => $invoice->id,
        'item_name' => 'Fee',
        'amount' => 10000,
    ]);

    $studentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 10000,
        'amount_paid' => 0,
        'balance' => 10000,
        'status' => 'pending',
    ]);

    $this->actingAs($viewer);

    Livewire::test('pages::cms.students.show', ['student' => $student])
        ->assertSuccessful()
        ->assertDontSeeText('Generate Invoice')
        ->assertDontSeeText('Record Payment')
        ->call('generateStudentInvoice', $invoice->id)
        ->assertForbidden();

    Livewire::test('pages::cms.students.show', ['student' => $student])
        ->call('openRecordPaymentModal', $studentInvoice->id)
        ->assertForbidden();
});
