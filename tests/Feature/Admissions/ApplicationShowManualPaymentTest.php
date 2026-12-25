<?php

use App\Livewire\Pages\Admissions\ApplicantPortal;
use App\Mail\PaymentApproved;
use App\Mail\PaymentRejected;
use App\Models\AcademicSession;
use App\Models\Applicant;
use App\Models\ApplicationForm;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use App\Services\AdmissionService;
use App\Services\PaystackService;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Pest\Laravel\mock;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
    Notification::fake();
    Mail::fake();
});

function createManualPaymentScenario(): array
{
    $institution = Institution::factory()->create([
        'name' => 'Health Sciences College',
        'acronym' => 'HSC',
        'is_admission_open' => true,
        'admission_start_date' => now()->subDay(),
        'admission_end_date' => now()->addMonth(),
    ]);
    $session = AcademicSession::factory()->create(['name' => '2026/2027', 'status' => 'active']);
    $dept = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $dept->id,
        'name' => 'Pharmacy Technician',
        'acronym' => 'PHT',
        'status' => 'active',
    ]);

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'category' => Invoice::CATEGORY_REGISTRATION,
        'target_type' => 'program',
        'program_id' => $program->id,
        'title' => '2026/2027 Registration Fee',
        'status' => 'published',
    ]);
    InvoiceItem::create(['invoice_id' => $invoice->id, 'item_name' => 'Registration', 'amount' => 100000]);

    $form = ApplicationForm::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'name' => 'PHT Form',
        'amount' => 10000,
        'academic_session_id' => $session->id,
        'invoice_id' => $invoice->id,
        'category' => 'fresh',
        'is_active' => true,
    ]);

    $applicant = Applicant::create([
        'application_number' => 'APP-2026-PAY001',
        'full_name' => 'Zainab Umar',
        'email' => 'zainab.umar@example.com',
        'phone' => '08098765432',
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'application_form_id' => $form->id,
        'payment_status' => 'paid',
        'admission_status' => 'under_review',
    ]);

    app(AdmissionService::class)->admit($applicant);
    $applicant->refresh();
    $studentInvoice = $applicant->studentInvoices()->first();

    $accountant = User::factory()->for($institution)->withRole('Accountant')->create();
    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create();
    $officer = User::factory()->for($institution)->withRole('Admission Officer')->create();

    return compact('institution', 'session', 'program', 'invoice', 'form', 'applicant', 'studentInvoice', 'accountant', 'admin', 'officer');
}

it('records immediate manual payments on application.show, emails applicant, prints receipt, and enforces 50% enrollment gate', function (): void {
    $data = createManualPaymentScenario();

    $this->actingAs($data['accountant']);

    // Record 30% (< 50%): updates balance, issues receipt, emails applicant, does NOT unlock enrollment
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->assertSee('Record Payment')
        ->call('openRecordPaymentModal', $data['studentInvoice']->id)
        ->set('paymentAmount', 30000)
        ->set('paymentMethod', 'cash')
        ->set('paymentReference', 'BUR-2026-001')
        ->set('paymentOutcome', 'paid')
        ->call('saveApplicantPayment')
        ->assertHasNoErrors();

    $data['studentInvoice']->refresh();
    expect((float) $data['studentInvoice']->amount_paid)->toBe(30000.0)
        ->and((float) $data['studentInvoice']->balance)->toBe(70000.0)
        ->and($data['studentInvoice']->status)->toBe('partial')
        ->and(app(AdmissionService::class)->meetsEnrollmentThreshold($data['applicant']))->toBeFalse();

    $payment = Payment::where('reference', 'BUR-2026-001')->first();
    expect($payment)->not->toBeNull()
        ->and($payment->applicant_id)->toBe($data['applicant']->id)
        ->and($payment->payment_type)->toBe('manual')
        ->and($payment->status)->toBe('success');

    $receipt = Receipt::where('payment_id', $payment->id)->first();
    expect($receipt)->not->toBeNull();

    Mail::assertQueued(PaymentApproved::class, function (PaymentApproved $mail) use ($data): bool {
        return $mail->hasTo($data['applicant']->email)
            && str_contains($mail->render(), $data['applicant']->full_name);
    });

    // Visiting ApplicantPortal with < 50% paid must NOT prematurely auto-enroll the applicant
    Livewire::test(ApplicantPortal::class, ['application_number' => $data['applicant']->application_number]);
    expect($data['applicant']->fresh()->enrolled_at)->toBeNull();

    // Receipt print route renders cleanly for applicant-owned invoice (student is null)
    $this->get(route('cms.invoices.receipt.print', $receipt->receipt_number))
        ->assertSuccessful()
        ->assertSee('Zainab Umar')
        ->assertSee('APP-2026-PAY001')
        ->assertSee('ADMISSION APPLICANT');

    // Record another 20% (total 50%): reaches enrollment threshold
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openRecordPaymentModal', $data['studentInvoice']->id)
        ->set('paymentAmount', 20000)
        ->set('paymentMethod', 'bank_transfer')
        ->set('paymentReference', 'BUR-2026-002')
        ->set('paymentOutcome', 'paid')
        ->call('saveApplicantPayment')
        ->assertHasNoErrors();

    expect(app(AdmissionService::class)->meetsEnrollmentThreshold($data['applicant']->fresh()))->toBeTrue();
});

it('records pending manual payments on application.show, approves/rejects via payment-index, and preserves manual pending paystack payments', function (): void {
    $data = createManualPaymentScenario();

    $this->actingAs($data['accountant']);

    // Record pending manual payment via paystack method
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openRecordPaymentModal', $data['studentInvoice']->id)
        ->set('paymentAmount', 50000)
        ->set('paymentMethod', 'paystack')
        ->set('paymentReference', 'MAN-PSK-PEND-1')
        ->set('paymentOutcome', 'pending')
        ->call('saveApplicantPayment')
        ->assertHasNoErrors();

    $pendingPayment = Payment::where('reference', 'MAN-PSK-PEND-1')->first();
    expect($pendingPayment)->not->toBeNull()
        ->and($pendingPayment->status)->toBe('pending')
        ->and((float) $data['studentInvoice']->fresh()->amount_paid)->toBe(0.0);

    // ApplicantPortal::payAdmissionFee() must NOT delete manual pending paystack payment
    $paystackMock = mock(PaystackService::class);
    $paystackMock->shouldReceive('initializeAdmissionPayment')
        ->once()
        ->andReturn(['checkout_url' => 'https://checkout.paystack.test/abc']);

    Livewire::test(ApplicantPortal::class, ['application_number' => $data['applicant']->application_number])
        ->set('partial_payment_amount', 50000)
        ->call('payAdmissionFee');

    expect(Payment::find($pendingPayment->id))->not->toBeNull();

    // Approve pending payment on payment-index -> updates balance, creates receipt, emails applicant
    Livewire::test('pages::cms.invoices.payment-index')
        ->call('confirmApprove', $pendingPayment->id)
        ->call('approve')
        ->assertHasNoErrors();

    expect($pendingPayment->fresh()->status)->toBe('success')
        ->and((float) $data['studentInvoice']->fresh()->amount_paid)->toBe(50000.0)
        ->and($pendingPayment->fresh()->receipt)->not->toBeNull();

    Mail::assertQueued(PaymentApproved::class, function (PaymentApproved $mail) use ($data): bool {
        return $mail->hasTo($data['applicant']->email)
            && str_contains($mail->render(), $data['applicant']->full_name);
    });

    // Record another pending payment and reject it on payment-index -> emails applicant PaymentRejected
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openRecordPaymentModal', $data['studentInvoice']->id)
        ->set('paymentAmount', 10000)
        ->set('paymentMethod', 'bank_transfer')
        ->set('paymentReference', 'MAN-REJ-01')
        ->set('paymentOutcome', 'pending')
        ->call('saveApplicantPayment');

    $rejectPayment = Payment::where('reference', 'MAN-REJ-01')->first();

    Livewire::test('pages::cms.invoices.payment-index')
        ->call('confirmReject', $rejectPayment->id)
        ->call('reject');

    expect($rejectPayment->fresh()->status)->toBe('failed');
    Mail::assertQueued(PaymentRejected::class, function (PaymentRejected $mail) use ($data): bool {
        return $mail->hasTo($data['applicant']->email)
            && str_contains($mail->render(), $data['applicant']->full_name);
    });
});

it('rejects invalid payment amounts, duplicate references, cross-applicant invoices, and unauthorized users', function (): void {
    $data = createManualPaymentScenario();

    // Admission Officer lacks payments.verify -> cannot record manual payment
    $this->actingAs($data['officer']);
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->assertDontSee('Record Payment')
        ->call('openRecordPaymentModal', $data['studentInvoice']->id)
        ->assertForbidden();

    // Accountant validation checks
    $this->actingAs($data['accountant']);

    // Overpayment rejected
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openRecordPaymentModal', $data['studentInvoice']->id)
        ->set('paymentAmount', 150000)
        ->set('paymentMethod', 'cash')
        ->set('paymentOutcome', 'paid')
        ->call('saveApplicantPayment')
        ->assertHasErrors(['paymentAmount']);

    // Zero/negative amount rejected
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openRecordPaymentModal', $data['studentInvoice']->id)
        ->set('paymentAmount', 0)
        ->set('paymentMethod', 'cash')
        ->set('paymentOutcome', 'paid')
        ->call('saveApplicantPayment')
        ->assertHasErrors(['paymentAmount']);

    // Duplicate reference rejected
    Payment::create([
        'institution_id' => $data['institution']->id,
        'student_invoice_id' => $data['studentInvoice']->id,
        'applicant_id' => $data['applicant']->id,
        'amount_paid' => 5000,
        'payment_method' => 'cash',
        'payment_type' => 'manual',
        'reference' => 'DUP-REF-999',
        'status' => 'pending',
    ]);

    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openRecordPaymentModal', $data['studentInvoice']->id)
        ->set('paymentAmount', 10000)
        ->set('paymentMethod', 'cash')
        ->set('paymentReference', 'DUP-REF-999')
        ->set('paymentOutcome', 'paid')
        ->call('saveApplicantPayment')
        ->assertHasErrors(['paymentReference']);

    // Cross-applicant invoice ID rejected
    $otherApplicant = Applicant::create([
        'application_number' => 'APP-2026-OTH999',
        'full_name' => 'Other Applicant',
        'email' => 'other.applicant@example.com',
        'phone' => '08077778888',
        'institution_id' => $data['institution']->id,
        'program_id' => $data['program']->id,
        'application_form_id' => $data['form']->id,
        'payment_status' => 'paid',
        'admission_status' => 'admitted',
    ]);
    $otherInvoice = StudentInvoice::create([
        'institution_id' => $data['institution']->id,
        'invoice_id' => $data['invoice']->id,
        'applicant_id' => $otherApplicant->id,
        'total_amount' => 100000,
        'amount_paid' => 0,
        'balance' => 100000,
        'status' => 'pending',
    ]);

    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openRecordPaymentModal', $otherInvoice->id)
        ->assertSet('recordingStudentInvoiceId', null);
});
