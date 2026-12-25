<?php

use App\Livewire\Pages\Admissions\ApplicantPortal;
use App\Livewire\Pages\Admissions\Apply;
use App\Models\AcademicSession;
use App\Models\AdmissionPin;
use App\Models\AdmissionPinBatch;
use App\Models\Applicant;
use App\Models\ApplicationForm;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\User;
use App\Services\AdmissionPinService;
use App\Services\AdmissionService;
use App\Services\PaystackService;
use Database\Seeders\RbacSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\mock;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Notification::fake();
});

function makeTinyJpegDataUri(): string
{
    $img = imagecreatetruecolor(32, 32);
    $bg = imagecolorallocate($img, 20, 90, 160);
    imagefilledrectangle($img, 0, 0, 31, 31, $bg);
    ob_start();
    imagejpeg($img, null, 75);
    $bytes = (string) ob_get_clean();
    imagedestroy($img);

    return 'data:image/jpeg;base64,'.base64_encode($bytes);
}

function createPinFixtures(): array
{
    $institution = Institution::factory()->create([
        'name' => 'MSA College',
        'acronym' => 'MSA',
        'is_admission_open' => true,
        'admission_start_date' => now()->subDay(),
        'admission_end_date' => now()->addMonth(),
    ]);

    $session = AcademicSession::factory()->create(['name' => '2026/2027', 'status' => 'active']);
    $dept = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $dept->id,
        'name' => 'Nursing Science',
        'acronym' => 'NUR',
        'status' => 'active',
    ]);

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'category' => Invoice::CATEGORY_REGISTRATION,
        'status' => 'published',
    ]);

    $form = ApplicationForm::create([
        'institution_id' => $institution->id,
        'program_id' => null,
        'name' => '2026/2027 General Admission Form',
        'amount' => 12000,
        'academic_session_id' => $session->id,
        'invoice_id' => $invoice->id,
        'category' => 'fresh',
        'is_active' => true,
    ]);

    $officer = User::factory()->for($institution)->withRole('Admission Officer')->create();

    return compact('institution', 'session', 'dept', 'program', 'invoice', 'form', 'officer');
}

it('allows admission officer to generate, mask/reveal, print, mark printed, and void unused general PINs', function (): void {
    $data = createPinFixtures();

    $this->actingAs($data['officer']);

    $this->get(route('cms.admissions.pins.index'))->assertSuccessful();

    Livewire::test('pages::cms.admissions.pin-index')
        ->call('openGenerateModal')
        ->set('batchTitle', 'Walk-In Counter Batch 1')
        ->set('batchQuantity', 5)
        ->set('batchPrefix', 'MSA26')
        ->call('createBatch')
        ->assertHasNoErrors();

    $batch = AdmissionPinBatch::query()->first();
    expect($batch)->not->toBeNull()
        ->and($batch->quantity)->toBe(5)
        ->and($batch->application_form_id)->toBeNull()
        ->and($batch->pins()->count())->toBe(5);

    $firstPin = $batch->pins()->first();
    expect($firstPin->status)->toBe(AdmissionPin::STATUS_ACTIVE)
        ->and(str_starts_with($firstPin->pin_code, 'MSA26'))->toBeTrue();

    // Masked by default, revealed on toggle
    Livewire::test('pages::cms.admissions.pin-index')
        ->assertSee($firstPin->maskedPin())
        ->assertDontSee($firstPin->formattedPin())
        ->call('toggleRevealPin', $firstPin->id)
        ->assertSee($firstPin->formattedPin());

    // Print page & mark printed
    $this->get(route('cms.admissions.pins.print', $batch))
        ->assertSuccessful()
        ->assertSee($firstPin->formattedPin());

    Livewire::test('pages::cms.admissions.print-pins', ['batch' => $batch])
        ->call('markPrinted')
        ->assertHasNoErrors();

    expect($firstPin->fresh()->printed_at)->not->toBeNull()
        ->and($firstPin->fresh()->print_count)->toBe(1);

    // Void unused PIN succeeds
    Livewire::test('pages::cms.admissions.pin-index')
        ->call('openVoidPinModal', $firstPin->id)
        ->set('voidReason', 'Damaged card')
        ->call('voidPin')
        ->assertHasNoErrors();

    expect($firstPin->fresh()->status)->toBe(AdmissionPin::STATUS_VOIDED)
        ->and($firstPin->fresh()->void_reason)->toBe('Damaged card');
});

it('enforces RBAC permissions and institution boundaries on authenticated PIN routes and actions', function (): void {
    $data = createPinFixtures();
    $otherInstitution = Institution::factory()->create(['name' => 'Other School', 'acronym' => 'OTH']);
    $otherOfficer = User::factory()->for($otherInstitution)->withRole('Admission Officer')->create();
    $student = User::factory()->for($data['institution'])->withRole('Student')->create();

    $batch = app(AdmissionPinService::class)->generateBatch(
        institution: $data['institution'],
        quantity: 2,
        title: 'Scoped Batch',
        createdBy: $data['officer'],
    );

    // Guest redirected to login
    $this->get(route('cms.admissions.pins.index'))->assertRedirect(route('login'));
    $this->get(route('cms.admissions.pins.print', $batch))->assertRedirect(route('login'));

    // Student forbidden on authenticated PIN routes
    $this->actingAs($student)->get(route('cms.admissions.pins.index'))->assertForbidden();
    $this->actingAs($student)->get(route('cms.admissions.pins.print', $batch))->assertForbidden();

    // Cross-institution Admission Officer forbidden on print sheet
    $this->actingAs($otherOfficer)->get(route('cms.admissions.pins.print', $batch))->assertForbidden();
});

it('allows a guest applicant on /apply to bypass Paystack with a general admission PIN and unlock credentials', function (): void {
    Storage::fake('public');
    $data = createPinFixtures();

    $batch = app(AdmissionPinService::class)->generateBatch(
        institution: $data['institution'],
        quantity: 2,
        title: 'General Counter PINs',
        createdBy: $data['officer'],
    );
    $pin = $batch->pins()->first();

    // Ensure PaystackService is NEVER invoked when redeeming a PIN
    $paystackMock = mock(PaystackService::class);
    $paystackMock->shouldNotReceive('initializeApplicationPayment');

    $component = Livewire::test(Apply::class)
        ->call('selectForm', $data['form']->id)
        ->set('paymentOption', 'pin')
        ->set('program_id', $data['program']->id)
        ->set('admissionPin', $pin->formattedPin())
        ->set('full_name', 'Sadiq Ibrahim')
        ->set('email', 'Sadiq.Ibrahim@Example.com')
        ->set('phone', '08022334455')
        ->call('submit')
        ->assertHasNoErrors();

    $applicant = Applicant::where('email', 'sadiq.ibrahim@example.com')->first();
    expect($applicant)->not->toBeNull()
        ->and($applicant->payment_status)->toBe('paid')
        ->and($applicant->admission_status)->toBe('pending')
        ->and($applicant->program_id)->toBe($data['program']->id);

    $component->assertRedirect(route('applicant.portal', ['application_number' => $applicant->application_number]));

    $pin->refresh();
    expect($pin->status)->toBe(AdmissionPin::STATUS_USED)
        ->and($pin->applicant_id)->toBe($applicant->id)
        ->and($pin->program_id)->toBe($data['program']->id)
        ->and($pin->used_at)->not->toBeNull();

    $payment = Payment::where('applicant_id', $applicant->id)->first();
    expect($payment)->not->toBeNull()
        ->and($payment->payment_method)->toBe('cash')
        ->and($payment->payment_type)->toBe('manual')
        ->and($payment->status)->toBe('success')
        ->and($payment->metadata['payment_source'] ?? null)->toBe('general_admission_pin');

    $receipt = Receipt::where('payment_id', $payment->id)->first();
    expect($receipt)->not->toBeNull();

    $this->get(route('applicant.receipt.print', ['receipt' => $receipt->receipt_number]))
        ->assertSuccessful()
        ->assertSee('CASH (ADMISSION PIN)');

    // Refuses voiding a used PIN
    expect(fn () => app(AdmissionPinService::class)->voidPin($pin, $data['officer']))
        ->toThrow(DomainException::class, 'already been redeemed');

    // Portal immediately unlocks O-Level credential submission
    Livewire::test(ApplicantPortal::class, ['application_number' => $applicant->application_number])
        ->assertSee('Submit Application for Review')
        ->set('photoDataUri', makeTinyJpegDataUri())
        ->set('sitting_1_exam_type', 'WAEC')
        ->set('sitting_1_exam_number', '1234567890')
        ->set('sitting_1_exam_year', '2024')
        ->set('subject_english', 'B2')
        ->set('subject_mathematics', 'B3')
        ->set('subject_biology', 'C4')
        ->set('subject_chemistry', 'C5')
        ->set('subject_physics', 'C6')
        ->set('primary_document', UploadedFile::fake()->create('waec.pdf', 100, 'application/pdf'))
        ->call('submitCredentials')
        ->assertHasNoErrors();

    expect($applicant->fresh()->admission_status)->toBe('under_review');
});

it('allows a pending applicant to redeem a general admission PIN directly on the ApplicantPortal', function (): void {
    $data = createPinFixtures();

    $applicant = Applicant::create([
        'application_number' => 'APP-2026-PEND01',
        'full_name' => 'Walkin Pending',
        'email' => 'walkin.pending@example.com',
        'phone' => '08055443322',
        'institution_id' => $data['institution']->id,
        'program_id' => $data['program']->id,
        'application_form_id' => $data['form']->id,
        'payment_status' => 'pending',
        'admission_status' => 'pending',
    ]);

    $batch = app(AdmissionPinService::class)->generateBatch(
        institution: $data['institution'],
        quantity: 1,
        title: 'Portal PIN',
        createdBy: $data['officer'],
    );
    $pin = $batch->pins()->first();

    Livewire::test(ApplicantPortal::class, ['application_number' => $applicant->application_number])
        ->assertSee('Or enter General Admission PIN')
        ->set('admissionPin', $pin->formattedPin())
        ->call('redeemPin')
        ->assertHasNoErrors();

    expect($applicant->fresh()->payment_status)->toBe('paid')
        ->and($pin->fresh()->status)->toBe(AdmissionPin::STATUS_USED)
        ->and($pin->fresh()->applicant_id)->toBe($applicant->id);
});

it('rejects used, voided, expired, wrong-institution, and wrong-form PINs and keeps /apply public for users without PIN permissions', function (): void {
    $data = createPinFixtures();
    $pinService = app(AdmissionPinService::class);

    $otherInst = Institution::factory()->create(['name' => 'Other College', 'acronym' => 'OTH', 'is_admission_open' => true]);
    $otherPin = $pinService->generateBatch($otherInst, 1, 'Other Batch', createdBy: $data['officer'])->pins()->first();

    $voidedPin = $pinService->generateBatch($data['institution'], 1, 'Void Batch', createdBy: $data['officer'])->pins()->first();
    $pinService->voidPin($voidedPin, $data['officer']);

    $expiredPin = $pinService->generateBatch($data['institution'], 1, 'Expired Batch', expiresAt: now()->subHour(), createdBy: $data['officer'])->pins()->first();

    $secondForm = ApplicationForm::create([
        'institution_id' => $data['institution']->id,
        'name' => 'Retrainee Form',
        'amount' => 15000,
        'academic_session_id' => $data['session']->id,
        'invoice_id' => $data['invoice']->id,
        'category' => 'retrainee',
        'is_active' => true,
    ]);
    $formRestrictedPin = $pinService->generateBatch($data['institution'], 1, 'Restricted Batch', applicationFormId: $secondForm->id, createdBy: $data['officer'])->pins()->first();

    foreach ([
        'other institution' => [$otherPin->formattedPin(), 'not valid for the selected institution'],
        'voided' => [$voidedPin->formattedPin(), 'has been voided'],
        'expired' => [$expiredPin->formattedPin(), 'has expired'],
        'wrong form' => [$formRestrictedPin->formattedPin(), 'restricted to a different application form'],
        'non-existent' => ['XXXX-YYYY-ZZZZ', 'Invalid admission PIN'],
    ] as [$code, $expectedMessage]) {
        Livewire::test(Apply::class)
            ->call('selectForm', $data['form']->id)
            ->set('paymentOption', 'pin')
            ->set('program_id', $data['program']->id)
            ->set('admissionPin', $code)
            ->set('full_name', 'Test Candidate')
            ->set('email', 'candidate.'.uniqid().'@example.com')
            ->set('phone', '08011112222')
            ->call('submit')
            ->assertHasErrors(['admissionPin']);
    }

    // Authenticated user WITHOUT admission_pins.* permissions can still use public /apply with a valid PIN
    $studentUser = User::factory()->for($data['institution'])->withRole('Student')->create();
    $validPin = $pinService->generateBatch($data['institution'], 1, 'Public Access PIN', createdBy: $data['officer'])->pins()->first();

    $this->actingAs($studentUser)
        ->get(route('apply'))
        ->assertSuccessful();

    Livewire::test(Apply::class)
        ->call('setMode', 'pin')
        ->assertSee($data['form']->name)
        ->assertSee('Apply with PIN')
        ->assertDontSee('Select active application form...')
        ->call('selectForm', $data['form']->id, 'pin')
        ->assertSet('paymentOption', 'pin')
        ->set('program_id', $data['program']->id)
        ->set('admissionPin', $validPin->formattedPin())
        ->set('full_name', 'Public Pin User')
        ->set('email', 'public.pin.user@example.com')
        ->set('phone', '08033334444')
        ->call('submit')
        ->assertHasNoErrors();

    expect($validPin->fresh()->status)->toBe(AdmissionPin::STATUS_USED);
});

it('embeds per-PIN QR URL on printable cards and auto-prefills valid scanned PINs on /apply', function (): void {
    $data = createPinFixtures();
    $pinService = app(AdmissionPinService::class);

    $batch = $pinService->generateBatch(
        institution: $data['institution'],
        quantity: 2,
        title: 'QR Prefill Batch',
        createdBy: $data['officer'],
    );
    [$validPin, $voidedPin] = $batch->pins()->orderBy('id')->get();
    $pinService->voidPin($voidedPin, $data['officer'], 'Test void');

    $expectedQrUrl = route('apply', [
        'institution' => $data['institution']->id,
        'mode' => 'pin',
        'pin' => $validPin->formattedPin(),
    ]);

    // Printable sheet embeds the per-PIN URL inside each card's QR code
    $this->actingAs($data['officer'])
        ->get(route('cms.admissions.pins.print', $batch))
        ->assertSuccessful()
        ->assertSee(urlencode($expectedQrUrl), false);

    // Scanning a valid QR code opens /apply in pin mode, verifies the PIN, and auto-fills the modal on selectForm()
    auth()->logout();

    $component = Livewire::withQueryParams([
        'institution' => $data['institution']->id,
        'mode' => 'pin',
        'pin' => $validPin->formattedPin(),
    ])->test(Apply::class)
        ->assertSet('mode', 'pin')
        ->assertSet('paymentOption', 'pin')
        ->assertSet('prefilledPin', $validPin->formattedPin())
        ->assertSet('scannedPinStatus', 'valid')
        ->assertSee('detected from QR code')
        ->call('selectForm', $data['form']->id, 'pin')
        ->assertSet('admissionPin', $validPin->formattedPin())
        ->set('program_id', $data['program']->id)
        ->set('full_name', 'QR Applicant')
        ->set('email', 'qr.applicant@example.com')
        ->set('phone', '08099112233')
        ->call('submit')
        ->assertHasNoErrors();

    $applicant = Applicant::where('email', 'qr.applicant@example.com')->first();
    expect($applicant)->not->toBeNull()
        ->and($validPin->fresh()->status)->toBe(AdmissionPin::STATUS_USED);
    $component->assertRedirect(route('applicant.portal', ['application_number' => $applicant->application_number]));

    // Scanning a voided or used PIN shows warning banner and does NOT prefill admissionPin
    foreach ([$voidedPin->formattedPin(), $validPin->formattedPin(), 'NON-EXIST-PIN1'] as $badPin) {
        Livewire::withQueryParams([
            'institution' => $data['institution']->id,
            'mode' => 'pin',
            'pin' => $badPin,
        ])->test(Apply::class)
            ->assertSet('mode', 'pin')
            ->assertSet('prefilledPin', '')
            ->assertSet('admissionPin', '')
            ->assertSet('scannedPinStatus', 'invalid')
            ->call('selectForm', $data['form']->id, 'pin')
            ->assertSet('admissionPin', '');
    }
});

it('downloads an individual admission PIN card as JPEG and PDF with RBAC and institution scoping', function (): void {
    $data = createPinFixtures();
    $pinService = app(AdmissionPinService::class);

    $batch = $pinService->generateBatch(
        institution: $data['institution'],
        quantity: 1,
        title: 'Single Card Export Batch',
        createdBy: $data['officer'],
    );
    $pin = $batch->pins()->first();

    $otherInstitution = Institution::factory()->create(['name' => 'Other School', 'acronym' => 'OTH']);
    $otherOfficer = User::factory()->for($otherInstitution)->withRole('Admission Officer')->create();
    $student = User::factory()->for($data['institution'])->withRole('Student')->create();

    // Guest -> redirect to login
    $this->get(route('cms.admissions.pins.download', ['pin' => $pin, 'format' => 'jpeg']))
        ->assertRedirect(route('login'));

    // Student -> 403
    $this->actingAs($student)
        ->get(route('cms.admissions.pins.download', ['pin' => $pin, 'format' => 'jpeg']))
        ->assertForbidden();

    // Cross-institution Admission Officer -> 403
    $this->actingAs($otherOfficer)
        ->get(route('cms.admissions.pins.download', ['pin' => $pin, 'format' => 'pdf']))
        ->assertForbidden();

    // Authorized Admission Officer -> valid JPEG download
    $jpegResponse = $this->actingAs($data['officer'])
        ->get(route('cms.admissions.pins.download', ['pin' => $pin, 'format' => 'jpeg']));

    $jpegResponse->assertSuccessful()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect(substr((string) $jpegResponse->getContent(), 0, 3))->toBe("\xFF\xD8\xFF");

    // Authorized Admission Officer -> valid PDF download
    $pdfResponse = $this->actingAs($data['officer'])
        ->get(route('cms.admissions.pins.download', ['pin' => $pin, 'format' => 'pdf']));

    $pdfResponse->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect(str_starts_with((string) $pdfResponse->getContent(), '%PDF-1.4'))->toBeTrue();

    // Invalid format -> 404
    $this->actingAs($data['officer'])
        ->get("/admissions/pins/{$pin->id}/download/gif")
        ->assertNotFound();

    // PIN index exposes individual JPEG and PDF download links
    Livewire::test('pages::cms.admissions.pin-index')
        ->assertSee('Download JPEG')
        ->assertSee('Download PDF');
});

it('requires a <50KB Base64 passport photo with mobile camera cropper, displays it in admissions, and transfers it on enrollment', function (): void {
    Storage::fake('public');
    $data = createPinFixtures();

    $applicant = Applicant::create([
        'application_number' => 'APP-2026-PHO001',
        'full_name' => 'Fatima Photo',
        'email' => 'fatima.photo@example.com',
        'phone' => '08088776655',
        'institution_id' => $data['institution']->id,
        'program_id' => $data['program']->id,
        'application_form_id' => $data['form']->id,
        'payment_status' => 'paid',
        'admission_status' => 'pending',
    ]);

    // 1. Mobile camera capture + interactive cropper rendered, and missing photo rejected
    Livewire::test(ApplicantPortal::class, ['application_number' => $applicant->application_number])
        ->assertSee('capture="user"', false)
        ->assertSee('Take Photo (Camera)')
        ->assertSee('Crop & Use Photo')
        ->set('sitting_1_exam_type', 'WAEC')
        ->set('sitting_1_exam_number', '1234567890')
        ->set('sitting_1_exam_year', '2024')
        ->set('subject_english', 'B2')
        ->set('subject_mathematics', 'B3')
        ->set('subject_biology', 'C4')
        ->set('subject_chemistry', 'C5')
        ->set('subject_physics', 'C6')
        ->set('primary_document', UploadedFile::fake()->create('waec.pdf', 100, 'application/pdf'))
        ->call('submitCredentials')
        ->assertHasErrors(['photoDataUri']);

    // 2. Oversized (>= 50 KB) Base64 photo rejected
    $oversized = 'data:image/jpeg;base64,'.base64_encode(str_repeat('A', 52000));
    Livewire::test(ApplicantPortal::class, ['application_number' => $applicant->application_number])
        ->set('photoDataUri', $oversized)
        ->set('sitting_1_exam_type', 'WAEC')
        ->set('sitting_1_exam_number', '1234567890')
        ->set('sitting_1_exam_year', '2024')
        ->set('subject_english', 'B2')
        ->set('subject_mathematics', 'B3')
        ->set('subject_biology', 'C4')
        ->set('subject_chemistry', 'C5')
        ->set('subject_physics', 'C6')
        ->set('primary_document', UploadedFile::fake()->create('waec.pdf', 100, 'application/pdf'))
        ->call('submitCredentials')
        ->assertHasErrors(['photoDataUri']);

    // 3. Invalid non-image Base64 rejected
    Livewire::test(ApplicantPortal::class, ['application_number' => $applicant->application_number])
        ->set('photoDataUri', 'data:image/jpeg;base64,'.base64_encode('not-an-image'))
        ->set('sitting_1_exam_type', 'WAEC')
        ->set('sitting_1_exam_number', '1234567890')
        ->set('sitting_1_exam_year', '2024')
        ->set('subject_english', 'B2')
        ->set('subject_mathematics', 'B3')
        ->set('subject_biology', 'C4')
        ->set('subject_chemistry', 'C5')
        ->set('subject_physics', 'C6')
        ->set('primary_document', UploadedFile::fake()->create('waec.pdf', 100, 'application/pdf'))
        ->call('submitCredentials')
        ->assertHasErrors(['photoDataUri']);

    // 4. Valid < 50 KB Base64 JPEG saves to DB, renders in admissions, and transfers to Student on enrollment
    $validDataUri = makeTinyJpegDataUri();
    Livewire::test(ApplicantPortal::class, ['application_number' => $applicant->application_number])
        ->set('photoDataUri', $validDataUri)
        ->set('sitting_1_exam_type', 'WAEC')
        ->set('sitting_1_exam_number', '1234567890')
        ->set('sitting_1_exam_year', '2024')
        ->set('subject_english', 'B2')
        ->set('subject_mathematics', 'B3')
        ->set('subject_biology', 'C4')
        ->set('subject_chemistry', 'C5')
        ->set('subject_physics', 'C6')
        ->set('primary_document', UploadedFile::fake()->create('waec.pdf', 100, 'application/pdf'))
        ->call('submitCredentials')
        ->assertHasNoErrors();

    $applicant->refresh();
    expect($applicant->photo)->toBe($validDataUri)
        ->and($applicant->admission_status)->toBe('under_review');

    $this->actingAs($data['officer']);

    Livewire::test('pages::cms.admissions.application-show', ['applicant' => $applicant])
        ->assertSee($validDataUri, false);

    Livewire::test('pages::cms.admissions.application-index')
        ->assertSee($validDataUri, false);

    $admissionService = app(AdmissionService::class);
    $admissionService->admit($applicant);
    $student = $admissionService->enrollApplicant($applicant->fresh());

    expect($student->photo_path)->not->toBeNull()
        ->and(Storage::disk('public')->exists($student->photo_path))->toBeTrue();
});
