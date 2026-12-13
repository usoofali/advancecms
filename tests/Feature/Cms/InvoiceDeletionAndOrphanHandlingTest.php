<?php

use App\Models\AcademicSession;
use App\Models\ApplicationForm;
use App\Models\Department;
use App\Models\IdCardRequest;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
    Notification::fake();
});

it('cascades deletion of all child records when an invoice is deleted even without database foreign key enforcement', function (): void {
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
        'first_name' => 'Musa',
        'last_name' => 'Garba',
        'gender' => 'male',
        'email' => 'musa.garba@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'created_by' => $admin->id,
    ]);

    $item = InvoiceItem::create([
        'invoice_id' => $invoice->id,
        'item_name' => 'Tuition Fee',
        'amount' => 50000,
    ]);

    $applicationForm = ApplicationForm::create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'invoice_id' => $invoice->id,
        'name' => 'Admission Form',
        'amount' => 5000,
        'is_active' => true,
    ]);

    $studentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 50000,
        'amount_paid' => 50000,
        'balance' => 0,
        'status' => 'paid',
    ]);

    $payment = Payment::create([
        'institution_id' => $institution->id,
        'student_invoice_id' => $studentInvoice->id,
        'amount_paid' => 50000,
        'payment_method' => 'bank_transfer',
        'payment_type' => 'manual',
        'reference' => 'REF-CASCADE-1',
        'status' => 'success',
    ]);

    $receipt = Receipt::create([
        'institution_id' => $institution->id,
        'payment_id' => $payment->id,
        'receipt_number' => 'RCPT-CASCADE-1',
        'issued_at' => now(),
    ]);

    $idCardRequest = IdCardRequest::create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'user_id' => User::where('email', $student->email)->firstOrFail()->id,
        'type' => 'student',
        'reason' => 'New ID Card',
        'status' => 'pending',
        'student_invoice_id' => $studentInvoice->id,
    ]);

    // Remove FK cascades to verify Eloquent handles full cascade deletion by itself
    Schema::table('student_invoices', function (Blueprint $table): void {
        $table->dropForeign(['invoice_id']);
    });

    $invoice->delete();

    expect(Invoice::find($invoice->id))->toBeNull()
        ->and(InvoiceItem::find($item->id))->toBeNull()
        ->and(StudentInvoice::find($studentInvoice->id))->toBeNull()
        ->and(Payment::find($payment->id))->toBeNull()
        ->and(Receipt::find($receipt->id))->toBeNull()
        ->and($applicationForm->fresh()->invoice_id)->toBeNull()
        ->and($idCardRequest->fresh()->student_invoice_id)->toBeNull();
});

it('blocks deleting an issued invoice on invoice-index until student invoices are deleted and deletes cleanly once cleared', function (): void {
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
        'first_name' => 'Aisha',
        'last_name' => 'Sani',
        'gender' => 'female',
        'email' => 'aisha.sani@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'created_by' => $admin->id,
    ]);

    InvoiceItem::create([
        'invoice_id' => $invoice->id,
        'item_name' => 'Registration',
        'amount' => 15000,
    ]);

    $studentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 15000,
        'amount_paid' => 0,
        'balance' => 15000,
        'status' => 'pending',
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::cms.invoices.invoice-index')
        ->call('confirmDelete', $invoice->id)
        ->call('delete')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error');

    expect(Invoice::find($invoice->id))->not->toBeNull()
        ->and(StudentInvoice::find($studentInvoice->id))->not->toBeNull();

    Livewire::test('pages::cms.invoices.student-invoices', ['invoice' => $invoice])
        ->call('deleteAll')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(StudentInvoice::find($studentInvoice->id))->toBeNull();

    Livewire::test('pages::cms.invoices.invoice-index')
        ->call('confirmDelete', $invoice->id)
        ->call('delete')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(Invoice::find($invoice->id))->toBeNull()
        ->and(InvoiceItem::where('invoice_id', $invoice->id)->count())->toBe(0);
});

it('shows orphaned student invoices in portal-invoices with delete-only action and blocks other actions', function (): void {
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
        'first_name' => 'Halima',
        'last_name' => 'Ibrahim',
        'gender' => 'female',
        'email' => 'halima.ibrahim@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $studentUser = User::where('email', $student->email)->firstOrFail();

    $validInvoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'title' => 'Active Session Fee',
        'created_by' => $studentUser->id,
    ]);

    $deletedParentInvoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'title' => 'Deleted Parent Fee',
        'created_by' => $studentUser->id,
    ]);

    $validStudentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $validInvoice->id,
        'total_amount' => 20000,
        'amount_paid' => 0,
        'balance' => 20000,
        'status' => 'pending',
    ]);

    $orphanStudentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $deletedParentInvoice->id,
        'total_amount' => 10000,
        'amount_paid' => 0,
        'balance' => 10000,
        'status' => 'pending',
    ]);

    $orphanPayment = Payment::create([
        'institution_id' => $institution->id,
        'student_invoice_id' => $orphanStudentInvoice->id,
        'amount_paid' => 5000,
        'payment_method' => 'bank_transfer',
        'payment_type' => 'manual',
        'reference' => 'ORPHAN-PAY-1',
        'status' => 'pending',
    ]);

    // Simulate legacy DB orphan where parent invoice row disappeared without FK cascade
    Schema::table('student_invoices', function (Blueprint $table): void {
        $table->dropForeign(['invoice_id']);
    });
    DB::table('invoices')->where('id', $deletedParentInvoice->id)->delete();

    expect(StudentInvoice::find($orphanStudentInvoice->id))->not->toBeNull();

    $this->actingAs($studentUser);

    Livewire::test('pages::cms.students.portal-invoices')
        ->assertSuccessful()
        ->assertSeeText('Active Session Fee')
        ->assertSeeText('Orphaned Invoice (Parent Template Deleted)')
        ->assertSeeText('Delete Orphan Invoice')
        ->call('selectInvoice', $orphanStudentInvoice->id)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error')
        ->call('selectInvoicePaymentAmount', $orphanStudentInvoice->id)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error')
        ->call('viewReceipt', $orphanStudentInvoice->id)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error')
        ->call('confirmDeleteOrphanInvoice', $validStudentInvoice->id)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error')
        ->call('confirmDeleteOrphanInvoice', $orphanStudentInvoice->id)
        ->call('deleteOrphanInvoice')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(StudentInvoice::find($orphanStudentInvoice->id))->toBeNull()
        ->and(Payment::find($orphanPayment->id))->toBeNull()
        ->and(StudentInvoice::find($validStudentInvoice->id))->not->toBeNull();
});

it('handles orphaned student invoices safely on student profile and print-invoice routes', function (): void {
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
        'first_name' => 'Kabiru',
        'last_name' => 'Lawal',
        'gender' => 'male',
        'email' => 'kabiru.lawal@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $deletedParentInvoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'created_by' => $admin->id,
    ]);

    $orphanStudentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $deletedParentInvoice->id,
        'total_amount' => 12000,
        'amount_paid' => 0,
        'balance' => 12000,
        'status' => 'pending',
    ]);

    Schema::table('student_invoices', function (Blueprint $table): void {
        $table->dropForeign(['invoice_id']);
    });
    DB::table('invoices')->where('id', $deletedParentInvoice->id)->delete();

    $this->actingAs($admin);

    $this->get(route('cms.invoices.print', $orphanStudentInvoice))
        ->assertNotFound();

    Livewire::test('pages::cms.students.show', ['student' => $student])
        ->assertSuccessful()
        ->assertSeeText('Orphaned Invoice (Parent Deleted)')
        ->call('confirmDeleteOrphanInvoice', $orphanStudentInvoice->id)
        ->call('deleteOrphanInvoice')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(StudentInvoice::find($orphanStudentInvoice->id))->toBeNull();
});

it('displays generated student invoice count, paid amount, and due balance per invoice on invoice-index', function (): void {
    $institution = Institution::factory()->create();
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
    ]);

    $studentA = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Bilkisu',
        'last_name' => 'Umar',
        'gender' => 'female',
        'email' => 'bilkisu.umar@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $studentB = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Suleiman',
        'last_name' => 'Ali',
        'gender' => 'male',
        'email' => 'suleiman.ali@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'title' => 'School Fees 2026',
        'created_by' => $admin->id,
    ]);

    InvoiceItem::create([
        'invoice_id' => $invoice->id,
        'item_name' => 'Tuition',
        'amount' => 30000,
    ]);

    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $studentA->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 30000,
        'amount_paid' => 25000,
        'balance' => 5000,
        'status' => 'partial',
    ]);

    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $studentB->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 30000,
        'amount_paid' => 0,
        'balance' => 30000,
        'status' => 'pending',
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::cms.invoices.invoice-index')
        ->assertSuccessful()
        ->assertSeeText('School Fees 2026')
        ->assertSeeText('₦30,000.00')
        ->assertSeeText('Paid: ₦25,000.00')
        ->assertSeeText('Due: ₦35,000.00')
        ->assertSeeText('2 student invoices');
});

it('shows total invoiced, total amount paid, and total amount due across all valid student invoices in portal-invoices and student show', function (): void {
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
        'first_name' => 'Zaharaddeen',
        'last_name' => 'Bello',
        'gender' => 'male',
        'email' => 'zaharaddeen.bello@example.com',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $studentUser = User::where('email', $student->email)->firstOrFail();
    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create();

    $invoiceA = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'title' => 'Tuition Fee',
        'created_by' => $admin->id,
    ]);

    $invoiceB = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'title' => 'Lab Fee',
        'created_by' => $admin->id,
    ]);

    $invoiceCancelled = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'title' => 'Cancelled Levy',
        'created_by' => $admin->id,
    ]);

    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoiceA->id,
        'total_amount' => 40000,
        'amount_paid' => 25000,
        'balance' => 15000,
        'status' => 'partial',
    ]);

    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoiceB->id,
        'total_amount' => 10000,
        'amount_paid' => 0,
        'balance' => 10000,
        'status' => 'pending',
    ]);

    // Cancelled invoice should not inflate paid/due totals
    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $student->id,
        'invoice_id' => $invoiceCancelled->id,
        'total_amount' => 9000,
        'amount_paid' => 0,
        'balance' => 9000,
        'status' => 'cancelled',
    ]);

    $this->actingAs($studentUser);

    Livewire::test('pages::cms.students.portal-invoices')
        ->assertSuccessful()
        ->assertSeeText('Total Invoiced')
        ->assertSeeText('₦50,000.00')
        ->assertSeeText('Total Amount Paid')
        ->assertSeeText('₦25,000.00')
        ->assertSeeText('Total Amount Due')
        ->assertSeeText('2 invoices');

    $this->actingAs($admin);

    Livewire::test('pages::cms.students.show', ['student' => $student])
        ->assertSuccessful()
        ->assertSeeText('Total Billed')
        ->assertSeeText('₦50,000.00')
        ->assertSeeText('Total Amount Paid')
        ->assertSeeText('₦25,000.00')
        ->assertSeeText('Total Amount Due');
});
