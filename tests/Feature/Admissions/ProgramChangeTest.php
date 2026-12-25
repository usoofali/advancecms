<?php

use App\Models\AcademicSession;
use App\Models\ActivityLog;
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
use App\Models\User;
use App\Notifications\AdmissionDecisionNotification;
use App\Notifications\ApplicationSubmittedNotification;
use App\Services\AdmissionService;
use Database\Seeders\RbacSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
    Notification::fake();
});

function createProgramChangeScenario(): array
{
    $institution = Institution::factory()->create([
        'name' => 'Health College',
        'acronym' => 'HC',
        'is_admission_open' => true,
        'admission_start_date' => now()->subDay(),
        'admission_end_date' => now()->addMonth(),
    ]);

    $session = AcademicSession::factory()->create(['name' => '2026/2027', 'status' => 'active']);
    $deptA = Department::factory()->for($institution)->create(['name' => 'Community Health']);
    $deptB = Department::factory()->for($institution)->create(['name' => 'Medical Lab']);

    $programA = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $deptA->id,
        'name' => 'Community Health Extension',
        'acronym' => 'CHEW',
        'status' => 'active',
    ]);

    $programB = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $deptB->id,
        'name' => 'Medical Laboratory Tech',
        'acronym' => 'MLT',
        'status' => 'active',
    ]);

    $invoiceA = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'category' => Invoice::CATEGORY_REGISTRATION,
        'target_type' => 'program',
        'program_id' => $programA->id,
        'title' => 'CHEW Registration Fee',
        'status' => 'published',
    ]);
    InvoiceItem::create(['invoice_id' => $invoiceA->id, 'item_name' => 'Tuition', 'amount' => 50000]);

    $invoiceB = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'category' => Invoice::CATEGORY_REGISTRATION,
        'target_type' => 'program',
        'program_id' => $programB->id,
        'title' => 'MLT Registration Fee',
        'status' => 'published',
    ]);
    InvoiceItem::create(['invoice_id' => $invoiceB->id, 'item_name' => 'Tuition', 'amount' => 70000]);

    $form = ApplicationForm::create([
        'institution_id' => $institution->id,
        'program_id' => null,
        'name' => '2026/2027 General Form',
        'amount' => 10000,
        'academic_session_id' => $session->id,
        'invoice_id' => $invoiceA->id,
        'category' => 'fresh',
        'is_active' => true,
    ]);

    $applicant = Applicant::create([
        'application_number' => 'APP-2026-PGM001',
        'full_name' => 'Amina Yusuf',
        'email' => 'amina.yusuf@example.com',
        'phone' => '08012345678',
        'institution_id' => $institution->id,
        'program_id' => $programA->id,
        'application_form_id' => $form->id,
        'payment_status' => 'paid',
        'admission_status' => 'under_review',
    ]);

    $officer = User::factory()->for($institution)->withRole('Admission Officer')->create();

    return compact('institution', 'session', 'programA', 'programB', 'invoiceA', 'invoiceB', 'form', 'applicant', 'officer');
}

it('allows an admission officer to change a pre-admission applicant program and logs activity', function (): void {
    $data = createProgramChangeScenario();

    $this->actingAs($data['officer']);

    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openChangeProgramModal')
        ->set('newProgramId', $data['programB']->id)
        ->set('programChangeReason', 'Better O-Level subject fit')
        ->call('changeProgram')
        ->assertHasNoErrors();

    expect($data['applicant']->fresh()->program_id)->toBe($data['programB']->id)
        ->and($data['applicant']->fresh()->application_form_id)->toBe($data['form']->id);

    $log = ActivityLog::query()->where('action', 'program_changed')->latest()->first();
    expect($log)->not->toBeNull()
        ->and($log->module)->toBe('Admissions')
        ->and($log->properties['new_program_id'])->toBe($data['programB']->id)
        ->and($log->properties['reason'])->toBe('Better O-Level subject fit');
});

it('reconciles unpaid registration invoice on post-admission program change and uses new program acronym on enrollment', function (): void {
    $data = createProgramChangeScenario();
    $admissionService = app(AdmissionService::class);

    $admissionService->admit($data['applicant']);
    $data['applicant']->refresh();

    $originalInvoice = $data['applicant']->studentInvoices()->first();
    expect($originalInvoice)->not->toBeNull()
        ->and($originalInvoice->invoice_id)->toBe($data['invoiceA']->id)
        ->and((float) $originalInvoice->total_amount)->toBe(50000.0);

    $this->actingAs($data['officer']);

    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openChangeProgramModal')
        ->set('newProgramId', $data['programB']->id)
        ->set('reconcileProgramInvoice', true)
        ->call('changeProgram')
        ->assertHasNoErrors();

    $updatedInvoice = $originalInvoice->fresh();
    expect($data['applicant']->fresh()->program_id)->toBe($data['programB']->id)
        ->and($updatedInvoice->invoice_id)->toBe($data['invoiceB']->id)
        ->and((float) $updatedInvoice->total_amount)->toBe(70000.0)
        ->and((float) $updatedInvoice->balance)->toBe(70000.0)
        ->and($updatedInvoice->status)->toBe('pending');

    $student = $admissionService->enrollApplicant($data['applicant']->fresh());
    expect($student)->not->toBeNull()
        ->and($student->program_id)->toBe($data['programB']->id)
        ->and($student->matric_number)->toContain('/MLT/');
});

it('recalculates balance on partial payment switch and blocks overpayment or pending payment switches', function (): void {
    $data = createProgramChangeScenario();
    $admissionService = app(AdmissionService::class);

    $admissionService->admit($data['applicant']);
    $data['applicant']->refresh();

    $studentInvoice = $data['applicant']->studentInvoices()->first();

    // Record a 30,000 paid payment (<= 70,000 target invoiceB)
    $payment = Payment::create([
        'institution_id' => $data['institution']->id,
        'student_invoice_id' => $studentInvoice->id,
        'applicant_id' => $data['applicant']->id,
        'amount_paid' => 30000,
        'payment_method' => 'cash',
        'payment_type' => 'manual',
        'reference' => 'MAN-PARTIAL-01',
        'status' => 'success',
    ]);
    Receipt::create([
        'institution_id' => $data['institution']->id,
        'payment_id' => $payment->id,
        'receipt_number' => 'REC-PARTIAL-01',
        'issued_at' => now(),
    ]);
    $studentInvoice->update(['amount_paid' => 30000, 'balance' => 20000, 'status' => 'partial']);

    // Switch A (50k) -> B (70k): succeeds, preserves payment/receipt, recalculates balance to 40k
    $result = $admissionService->changeProgram($data['applicant'], $data['programB'], true);
    expect($result['invoice_action'])->toBe('recalculated_with_payments')
        ->and((float) $studentInvoice->fresh()->total_amount)->toBe(70000.0)
        ->and((float) $studentInvoice->fresh()->amount_paid)->toBe(30000.0)
        ->and((float) $studentInvoice->fresh()->balance)->toBe(40000.0)
        ->and($studentInvoice->fresh()->status)->toBe('partial')
        ->and($payment->fresh()->receipt)->not->toBeNull();

    // Now pay another 30,000 (total paid = 60,000 > 50,000 invoiceA) -> switching back to A must block
    $studentInvoice->update(['amount_paid' => 60000, 'balance' => 10000, 'status' => 'partial']);
    expect(fn () => $admissionService->changeProgram($data['applicant']->fresh(), $data['programA'], true))
        ->toThrow(DomainException::class, 'Paid amount exceeds');

    // Reset paid to 20,000, add a pending payment -> switching back to A must block
    $studentInvoice->update(['amount_paid' => 20000, 'balance' => 50000, 'status' => 'partial']);
    Payment::create([
        'institution_id' => $data['institution']->id,
        'student_invoice_id' => $studentInvoice->id,
        'applicant_id' => $data['applicant']->id,
        'amount_paid' => 10000,
        'payment_method' => 'bank_transfer',
        'payment_type' => 'manual',
        'reference' => 'MAN-PENDING-01',
        'status' => 'pending',
    ]);

    expect(fn () => $admissionService->changeProgram($data['applicant']->fresh(), $data['programA'], true))
        ->toThrow(DomainException::class, 'pending payment');
});

it('hard-blocks program change after enrollment or when matching student record exists', function (): void {
    $data = createProgramChangeScenario();
    $admissionService = app(AdmissionService::class);

    $admissionService->admit($data['applicant']);
    $admissionService->enrollApplicant($data['applicant']->fresh());
    $data['applicant']->refresh();

    expect(fn () => $admissionService->changeProgram($data['applicant'], $data['programB']))
        ->toThrow(DomainException::class, 'Cannot change program after the applicant has been enrolled');

    $this->actingAs($data['officer']);
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->assertDontSee('Change Program')
        ->call('changeProgram')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error');
});

it('enforces applications.change_program authorization and institution boundaries', function (): void {
    $data = createProgramChangeScenario();
    $otherInstitution = Institution::factory()->create(['name' => 'Other College', 'acronym' => 'OTH']);
    $otherOfficer = User::factory()->for($otherInstitution)->withRole('Admission Officer')->create();
    $accountant = User::factory()->for($data['institution'])->withRole('Accountant')->create();

    // Cross-institution officer cannot view applicant
    $this->actingAs($otherOfficer)
        ->get(route('cms.admissions.show', $data['applicant']))
        ->assertForbidden();

    // Accountant can view application-show, but cannot change program
    $this->actingAs($accountant);
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->assertDontSee('Change Program')
        ->call('openChangeProgramModal')
        ->assertForbidden();
});

it('cascades registration invoices by selected program in change-program and admit modals', function (): void {
    $data = createProgramChangeScenario();

    $programWithoutInvoice = Program::factory()->create([
        'institution_id' => $data['institution']->id,
        'department_id' => Department::factory()->for($data['institution'])->create()->id,
        'name' => 'Nutrition and Dietetics',
        'acronym' => 'NTD',
        'status' => 'active',
    ]);

    $this->actingAs($data['officer']);

    // Selecting Program B cascades to Invoice B; selecting Program without invoice clears it and shows warning
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openChangeProgramModal')
        ->assertSet('selectedProgramInvoiceId', $data['invoiceA']->id)
        ->set('newProgramId', $data['programB']->id)
        ->assertSet('selectedProgramInvoiceId', $data['invoiceB']->id)
        ->set('newProgramId', $programWithoutInvoice->id)
        ->assertSet('selectedProgramInvoiceId', null)
        ->assertSee('No published registration fee invoice found');

    // Admit modal pre-selects compatible registration invoice and attaches it
    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $data['applicant']])
        ->call('openAdmitModal')
        ->assertSet('admitInvoiceId', $data['invoiceA']->id)
        ->call('admitApplicant')
        ->assertHasNoErrors();

    expect($data['applicant']->fresh()->admission_status)->toBe('admitted')
        ->and($data['applicant']->studentInvoices()->first()?->invoice_id)->toBe($data['invoiceA']->id);
});

it('uses the database institution name (not APP_NAME env) across admission notifications and queues decision emails', function (): void {
    config(['app.name' => 'WRONG ENV INSTITUTION NAME']);

    $data = createProgramChangeScenario();
    $data['institution']->update([
        'name' => 'LANDMARK COLLEGE OF HEALTH SCIENCE AND TECHNOLOGY',
        'logo_path' => 'logos/landmark.png',
        'address' => 'No. 10 College Road, Gusau',
        'email' => 'admissions@landmark.edu.ng',
        'phone' => '08011223344',
    ]);
    $data['applicant']->refresh();

    $submitted = new ApplicationSubmittedNotification($data['applicant']);
    $decision = new AdmissionDecisionNotification($data['applicant'], 'admitted');

    expect($submitted)->toBeInstanceOf(ShouldQueue::class)
        ->and($decision)->toBeInstanceOf(ShouldQueue::class);

    foreach ([$submitted, $decision] as $notification) {
        $mailMessage = $notification->toMail($data['applicant']);
        $renderedHtml = (string) $mailMessage->render();

        expect($mailMessage->subject)->toContain('LANDMARK COLLEGE OF HEALTH SCIENCE AND TECHNOLOGY')
            ->and($mailMessage->subject)->not->toContain('WRONG ENV INSTITUTION NAME')
            ->and($mailMessage->from[1] ?? null)->toBe('LANDMARK COLLEGE OF HEALTH SCIENCE AND TECHNOLOGY')
            ->and($renderedHtml)->toContain('LANDMARK COLLEGE OF HEALTH SCIENCE AND TECHNOLOGY')
            ->and($renderedHtml)->toContain('storage/logos/landmark.png')
            ->and($renderedHtml)->toContain('No. 10 College Road, Gusau')
            ->and($renderedHtml)->toContain('admissions@landmark.edu.ng')
            ->and($renderedHtml)->toContain('Yum IT Solutions Limited')
            ->and($renderedHtml)->toContain('https://yumitsolutions.com')
            ->and($renderedHtml)->not->toContain('WRONG ENV INSTITUTION NAME');
    }
});
