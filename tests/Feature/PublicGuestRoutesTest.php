<?php

use App\Livewire\Pages\Admissions\Apply;
use App\Models\AcademicSession;
use App\Models\Applicant;
use App\Models\ApplicationForm;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('renders /apply, supports institution filtering, and pre-selects program for program-scoped forms', function (): void {
    $instA = Institution::factory()->create([
        'name' => 'Alpha College',
        'acronym' => 'ALPHA',
        'is_admission_open' => true,
        'admission_start_date' => now()->subDay(),
        'admission_end_date' => now()->addMonth(),
    ]);
    $instB = Institution::factory()->create([
        'name' => 'Beta Polytechnic',
        'acronym' => 'BETA',
        'is_admission_open' => true,
        'admission_start_date' => now()->subDay(),
        'admission_end_date' => now()->addMonth(),
    ]);
    $session = AcademicSession::factory()->create(['name' => '2026/2027']);
    $programA = Program::factory()->create([
        'institution_id' => $instA->id,
        'name' => 'Community Health',
        'acronym' => 'CHEW',
    ]);

    $invoiceA = Invoice::factory()->create([
        'institution_id' => $instA->id,
        'academic_session_id' => $session->id,
        'category' => Invoice::CATEGORY_REGISTRATION,
        'title' => 'Alpha Reg Fee',
    ]);
    InvoiceItem::create([
        'invoice_id' => $invoiceA->id,
        'item_name' => 'Tuition',
        'amount' => 45000,
    ]);

    $invoiceB = Invoice::factory()->create([
        'institution_id' => $instB->id,
        'academic_session_id' => $session->id,
        'category' => Invoice::CATEGORY_REGISTRATION,
        'title' => 'Beta Reg Fee',
    ]);

    $formA = ApplicationForm::create([
        'institution_id' => $instA->id,
        'program_id' => $programA->id,
        'name' => 'CHEW Admission Form',
        'amount' => 10000,
        'academic_session_id' => $session->id,
        'invoice_id' => $invoiceA->id,
        'category' => 'fresh',
        'is_active' => true,
    ]);

    ApplicationForm::create([
        'institution_id' => $instB->id,
        'program_id' => null,
        'name' => 'Beta General Form',
        'amount' => 8000,
        'academic_session_id' => $session->id,
        'invoice_id' => $invoiceB->id,
        'category' => 'retrainee',
        'is_active' => true,
    ]);

    $this->get(route('apply'))
        ->assertSuccessful()
        ->assertSee('CHEW Admission Form')
        ->assertSee('Beta General Form')
        ->assertSee('Use Admission PIN');

    Livewire::test(Apply::class)
        ->call('setInstitutionFilter', $instA->id)
        ->assertSee('CHEW Admission Form')
        ->assertDontSee('Beta General Form')
        ->call('selectForm', $formA->id)
        ->assertSet('program_id', $programA->id)
        ->assertSet('isProgramLocked', true)
        ->assertSee('Community Health (CHEW)');
});

it('renders applicant portal and shows rejected state distinctly', function (): void {
    $institution = Institution::factory()->create([
        'is_admission_open' => true,
        'admission_start_date' => now()->subDay(),
        'admission_end_date' => now()->addMonth(),
    ]);
    $session = AcademicSession::factory()->create();
    $program = Program::factory()->create(['institution_id' => $institution->id]);
    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'category' => Invoice::CATEGORY_REGISTRATION,
    ]);
    $form = ApplicationForm::create([
        'institution_id' => $institution->id,
        'name' => 'Fresh Admission Form',
        'amount' => 10000,
        'academic_session_id' => $session->id,
        'invoice_id' => $invoice->id,
        'category' => 'fresh',
        'is_active' => true,
    ]);

    $applicant = Applicant::create([
        'application_number' => 'APP-2026-REJ123',
        'full_name' => 'Jane Rejected',
        'email' => 'jane.rejected@example.com',
        'phone' => '08012345678',
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'application_form_id' => $form->id,
        'payment_status' => 'paid',
        'admission_status' => 'rejected',
    ]);

    $this->get(route('applicant.portal', ['application_number' => $applicant->application_number]))
        ->assertSuccessful()
        ->assertSee('Jane Rejected')
        ->assertSee('Application Not Approved')
        ->assertDontSee('Application Submitted');
});

it('renders applicant invoice and receipt print routes for guests', function (): void {
    $institution = Institution::factory()->create();
    $session = AcademicSession::factory()->create();
    $program = Program::factory()->create(['institution_id' => $institution->id]);

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'category' => Invoice::CATEGORY_REGISTRATION,
        'title' => 'Admission Clearance Fee',
    ]);
    InvoiceItem::create([
        'invoice_id' => $invoice->id,
        'item_name' => 'Acceptance Fee',
        'amount' => 25000,
    ]);

    $form = ApplicationForm::create([
        'institution_id' => $institution->id,
        'name' => 'Health Form',
        'amount' => 10000,
        'academic_session_id' => $session->id,
        'invoice_id' => $invoice->id,
        'category' => 'fresh',
        'is_active' => true,
    ]);

    $applicant = Applicant::create([
        'application_number' => 'APP-2026-PRT999',
        'full_name' => 'Grace Applicant',
        'email' => 'grace@example.com',
        'phone' => '08099887766',
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'application_form_id' => $form->id,
        'payment_status' => 'paid',
        'admission_status' => 'admitted',
    ]);

    $studentInvoice = StudentInvoice::create([
        'institution_id' => $institution->id,
        'invoice_id' => $invoice->id,
        'applicant_id' => $applicant->id,
        'total_amount' => 25000,
        'amount_paid' => 12500,
        'balance' => 12500,
        'status' => 'partial',
    ]);

    $payment = Payment::create([
        'institution_id' => $institution->id,
        'applicant_id' => $applicant->id,
        'amount_paid' => 10000,
        'payment_method' => 'paystack',
        'payment_type' => 'application_form',
        'reference' => 'PSK-REF-777',
        'status' => 'success',
    ]);

    $receipt = Receipt::create([
        'institution_id' => $institution->id,
        'payment_id' => $payment->id,
        'receipt_number' => 'REC-APP-777',
        'issued_at' => now(),
    ]);

    $this->get(route('applicant.invoice.print', $studentInvoice))
        ->assertSuccessful()
        ->assertSee('Official Student Invoice')
        ->assertSee('Grace Applicant')
        ->assertSee('APP-2026-PRT999')
        ->assertSee('12,500.00');

    $this->get(route('applicant.receipt.print', ['receipt' => $receipt->receipt_number]))
        ->assertSuccessful()
        ->assertSee('Application Payment Receipt')
        ->assertSee('REC-APP-777')
        ->assertSee('PSK-REF-777');
});

it('renders placement verification, id verification, and setup routes cleanly', function (): void {
    $institution = Institution::factory()->create(['name' => 'Test Academy']);
    $program = Program::factory()->create(['institution_id' => $institution->id, 'name' => 'Nursing Science']);
    $student = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'matric_number' => 'TA/NS/2026/001',
        'status' => 'active',
    ]);
    $staff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'staff_number' => 'STF-2026-01',
        'designation' => 'Senior Lecturer',
        'status' => 'active',
    ]);

    $this->get(route('placements.verify', ['number' => 'NON-EXISTENT-DOC']))
        ->assertSuccessful()
        ->assertSee('Invalid Document')
        ->assertSee('NON-EXISTENT-DOC');

    $this->get(route('id-cards.verify', ['idNumber' => $student->matric_number]))
        ->assertSuccessful()
        ->assertSee('Valid Identity')
        ->assertSee('TA/NS/2026/001')
        ->assertSee('Nursing Science');

    $this->get(route('id-cards.verify', ['idNumber' => $staff->staff_number]))
        ->assertSuccessful()
        ->assertSee('Valid Identity')
        ->assertSee('STF-2026-01')
        ->assertSee('Senior Lecturer');

    $this->get(route('id-cards.verify', ['idNumber' => 'UNKNOWN-ID-99']))
        ->assertSuccessful()
        ->assertSee('Invalid ID Card');

    // No Super Admin exists yet -> /setup renders wizard
    $this->get(route('setup'))
        ->assertSuccessful()
        ->assertSee('System Setup')
        ->assertSee('Environment Audit')
        ->assertSee('Initialize Database');

    // Once a Super Admin exists -> /setup redirects to login
    User::factory()->withRole('Super Admin')->create();
    $this->get(route('setup'))
        ->assertRedirect(route('login'));
});

it('renders admissions forms index page with /apply links and admission controls', function (): void {
    $institution = Institution::factory()->create(['name' => 'Unity College']);
    $admin = User::factory()
        ->for($institution)
        ->withRole('Institutional Admin')
        ->create();

    $this->actingAs($admin)
        ->get(route('cms.admissions.forms.index'))
        ->assertSuccessful()
        ->assertSee('Application Forms')
        ->assertSee('Preview /apply')
        ->assertSee('Admission Control');
});
