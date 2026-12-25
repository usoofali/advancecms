<?php

use App\Models\AcademicSession;
use App\Models\AdmissionPin;
use App\Models\AdmissionPinBatch;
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
use App\Services\AdmissionPinService;
use App\Services\AdmissionService;
use App\Services\StudentPaymentService;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
    Notification::fake();
    Mail::fake();
});

function createDeletionFixtures(): array
{
    $institution = Institution::factory()->create([
        'name' => 'Health College',
        'acronym' => 'HC',
        'is_admission_open' => true,
        'admission_start_date' => now()->subDay(),
        'admission_end_date' => now()->addMonth(),
    ]);
    $session = AcademicSession::factory()->create(['name' => '2026/2027', 'status' => 'active']);
    $dept = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $dept->id,
        'name' => 'Community Health',
        'acronym' => 'CHEW',
        'status' => 'active',
    ]);
    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'category' => Invoice::CATEGORY_REGISTRATION,
        'target_type' => 'program',
        'program_id' => $program->id,
        'title' => '100L Registration Fee',
        'status' => 'published',
    ]);
    InvoiceItem::create(['invoice_id' => $invoice->id, 'item_name' => 'Tuition', 'amount' => 100000]);

    $form = ApplicationForm::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'name' => 'CHEW Form',
        'amount' => 10000,
        'academic_session_id' => $session->id,
        'invoice_id' => $invoice->id,
        'category' => 'fresh',
        'is_active' => true,
    ]);

    $officer = User::factory()->for($institution)->withRole('Admission Officer')->create();
    $accountant = User::factory()->for($institution)->withRole('Accountant')->create();

    return compact('institution', 'session', 'program', 'invoice', 'form', 'officer', 'accountant');
}

it('allows deleting unpaid pending and rejected applications', function (): void {
    $data = createDeletionFixtures();

    $unpaidPending = Applicant::create([
        'application_number' => 'APP-2026-DEL01',
        'full_name' => 'Unpaid Abandoned',
        'email' => 'unpaid@example.com',
        'phone' => '08011111111',
        'institution_id' => $data['institution']->id,
        'program_id' => $data['program']->id,
        'application_form_id' => $data['form']->id,
        'payment_status' => 'pending',
        'admission_status' => 'pending',
    ]);

    $rejected = Applicant::create([
        'application_number' => 'APP-2026-DEL02',
        'full_name' => 'Rejected Candidate',
        'email' => 'rejected@example.com',
        'phone' => '08022222222',
        'institution_id' => $data['institution']->id,
        'program_id' => $data['program']->id,
        'application_form_id' => $data['form']->id,
        'payment_status' => 'paid',
        'admission_status' => 'rejected',
    ]);

    $this->actingAs($data['officer']);

    Livewire::test('pages::cms.admissions.application-index')
        ->call('confirmDeleteApplicant', $unpaidPending->id)
        ->call('deleteApplicant')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(Applicant::find($unpaidPending->id))->toBeNull();

    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $rejected])
        ->call('deleteApplicant')
        ->assertRedirect(route('cms.admissions.index'));

    expect(Applicant::find($rejected->id))->toBeNull();
});

it('safely deletes an enrolled application while preserving the student invoice, payments, receipt, and used PIN status', function (): void {
    $data = createDeletionFixtures();
    $pinService = app(AdmissionPinService::class);
    $admissionService = app(AdmissionService::class);

    $batch = $pinService->generateBatch($data['institution'], 1, 'Delete Test Batch', createdBy: $data['officer']);
    $pin = $batch->pins()->first();

    $redeemed = $pinService->redeemForNewApplication($pin->formattedPin(), $data['form'], $data['program'], [
        'full_name' => 'Enrolled Student',
        'email' => 'enrolled.student@example.com',
        'phone' => '08033333333',
    ]);
    $applicant = $redeemed['applicant'];
    $applicant->update(['admission_status' => 'under_review']);

    $admissionService->admit($applicant);
    $applicant->refresh();
    $studentInvoice = $applicant->studentInvoices()->first();

    $payment = app(StudentPaymentService::class)->recordPayment(
        studentInvoice: $studentInvoice,
        amount: 60000,
        paymentMethod: 'cash',
        reference: 'REG-KEEP-001',
        markAsPaid: true,
    );
    $receipt = $payment->receipt;

    $student = $admissionService->enrollApplicant($applicant->fresh());
    $applicant->refresh();

    $this->actingAs($data['officer']);

    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $applicant])
        ->call('deleteApplicant')
        ->assertRedirect(route('cms.admissions.index'));

    // Applicant deleted, but Student + StudentInvoice + Payment + Receipt are 100% preserved
    expect(Applicant::find($applicant->id))->toBeNull()
        ->and(Student::find($student->id))->not->toBeNull()
        ->and(StudentInvoice::find($studentInvoice->id))->not->toBeNull()
        ->and(StudentInvoice::find($studentInvoice->id)->student_id)->toBe($student->id)
        ->and(StudentInvoice::find($studentInvoice->id)->applicant_id)->toBeNull()
        ->and(Payment::find($payment->id))->not->toBeNull()
        ->and(Payment::find($payment->id)->applicant_id)->toBeNull()
        ->and(Receipt::find($receipt->id))->not->toBeNull()
        ->and($pin->fresh()->status)->toBe(AdmissionPin::STATUS_USED)
        ->and($pin->fresh()->applicant_id)->toBeNull();
});

it('blocks deleting active under-review, admitted, or paid pending applications with clear feedback', function (): void {
    $data = createDeletionFixtures();
    $admissionService = app(AdmissionService::class);

    $underReview = Applicant::create([
        'application_number' => 'APP-2026-BLK01',
        'full_name' => 'Under Review',
        'email' => 'review@example.com',
        'phone' => '08044444444',
        'institution_id' => $data['institution']->id,
        'program_id' => $data['program']->id,
        'application_form_id' => $data['form']->id,
        'payment_status' => 'paid',
        'admission_status' => 'under_review',
    ]);

    $admitted = Applicant::create([
        'application_number' => 'APP-2026-BLK02',
        'full_name' => 'Admitted Not Enrolled',
        'email' => 'admitted@example.com',
        'phone' => '08055555555',
        'institution_id' => $data['institution']->id,
        'program_id' => $data['program']->id,
        'application_form_id' => $data['form']->id,
        'payment_status' => 'paid',
        'admission_status' => 'under_review',
    ]);
    $admissionService->admit($admitted);

    $paidPending = Applicant::create([
        'application_number' => 'APP-2026-BLK03',
        'full_name' => 'Paid Pending Credentials',
        'email' => 'paidpending@example.com',
        'phone' => '08066666666',
        'institution_id' => $data['institution']->id,
        'program_id' => $data['program']->id,
        'application_form_id' => $data['form']->id,
        'payment_status' => 'paid',
        'admission_status' => 'pending',
    ]);

    $this->actingAs($data['officer']);

    foreach ([$underReview, $admitted, $paidPending] as $blockedApplicant) {
        Livewire::test('pages::cms.admissions.application-index')
            ->call('confirmDeleteApplicant', $blockedApplicant->id)
            ->call('deleteApplicant')
            ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error');

        expect(Applicant::find($blockedApplicant->id))->not->toBeNull();
    }
});

it('enforces safe deletion rules for admission PIN batches and RBAC permissions', function (): void {
    $data = createDeletionFixtures();
    $pinService = app(AdmissionPinService::class);

    // 1. Unprinted, unused batch -> can be deleted immediately
    $unprintedBatch = $pinService->generateBatch($data['institution'], 3, 'Unprinted Batch', createdBy: $data['officer']);

    $this->actingAs($data['officer']);

    Livewire::test('pages::cms.admissions.pin-index')
        ->call('openDeleteBatchModal', $unprintedBatch->id)
        ->call('deleteBatch')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(AdmissionPinBatch::find($unprintedBatch->id))->toBeNull();

    // 2. Printed batch with active PINs -> blocked until voided, then allowed
    $printedBatch = $pinService->generateBatch($data['institution'], 2, 'Printed Batch', createdBy: $data['officer']);
    $pinService->markBatchPrinted($printedBatch);

    Livewire::test('pages::cms.admissions.pin-index')
        ->call('openDeleteBatchModal', $printedBatch->id)
        ->call('deleteBatch')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error'
            && str_contains((string) ($params[0]['message'] ?? ''), 'already been printed'));

    expect(AdmissionPinBatch::find($printedBatch->id))->not->toBeNull();

    $pinService->voidUnusedBatchPins($printedBatch, $data['officer'], 'Recalled');

    Livewire::test('pages::cms.admissions.pin-index')
        ->call('openDeleteBatchModal', $printedBatch->id)
        ->call('deleteBatch')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(AdmissionPinBatch::find($printedBatch->id))->toBeNull();

    // 3. Batch with redeemed PIN -> permanently blocked
    $usedBatch = $pinService->generateBatch($data['institution'], 2, 'Used Batch', createdBy: $data['officer']);
    $usedPin = $usedBatch->pins()->first();
    $pinService->redeemForNewApplication($usedPin->formattedPin(), $data['form'], $data['program'], [
        'full_name' => 'Batch Redeemer',
        'email' => 'redeemer@example.com',
        'phone' => '08077777777',
    ]);

    Livewire::test('pages::cms.admissions.pin-index')
        ->call('openDeleteBatchModal', $usedBatch->id)
        ->call('deleteBatch')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error'
            && str_contains((string) ($params[0]['message'] ?? ''), 'already been redeemed'));

    expect(AdmissionPinBatch::find($usedBatch->id))->not->toBeNull();

    // 4. Accountant lacks applications.delete -> 403
    $this->actingAs($data['accountant']);
    Livewire::test('pages::cms.admissions.application-index')
        ->call('confirmDeleteApplicant', Applicant::first()->id)
        ->assertForbidden();
});
