<?php

namespace App\Livewire\Pages\Admissions;

use App\Models\AdmissionPin;
use App\Models\Applicant;
use App\Models\ApplicationForm;
use App\Models\Institution;
use App\Models\Program;
use App\Notifications\ApplicationSubmittedNotification;
use App\Services\AdmissionPinService;
use App\Services\PaystackService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Admissions Application')]
class Apply extends Component
{
    public $institution_id;

    public $application_form_id;

    public $program_id;

    public string $selectedFormName = '';

    public bool $isProgramLocked = false;

    public ?float $selectedFormAmount = null;

    #[Url(as: 'institution')]
    public ?int $filterInstitution = null;

    public $full_name;

    public $email;

    public $phone;

    public string $paymentOption = 'online';

    public string $admissionPin = '';

    public string $prefilledPin = '';

    public ?string $scannedPinNotice = null;

    public string $scannedPinStatus = '';

    /** Holds the just-created applicant so we can proceed to payment in step 2. */
    public ?Applicant $applicant = null;

    public string $mode = 'apply';

    public string $resumeEmail = '';

    public string $resumePhone = '';

    /** Whether to show the email confirmation screen. */
    public bool $showConfirmation = false;

    public function mount(): void
    {
        $requestedMode = (string) request()->query('mode', '');
        if (in_array($requestedMode, ['apply', 'pin', 'resume'], true)) {
            $this->mode = $requestedMode;
            $this->paymentOption = $requestedMode === 'pin' ? 'pin' : 'online';
        }

        $rawPin = request()->query('pin');
        if (is_string($rawPin) && trim($rawPin) !== '') {
            $this->mode = 'pin';
            $this->paymentOption = 'pin';
            $this->resolveScannedPin($rawPin);
        }
    }

    protected function resolveScannedPin(string $rawPin): void
    {
        $normalized = AdmissionPin::normalizeCode($rawPin);
        $pin = $normalized !== ''
            ? AdmissionPin::query()->where('pin_code', $normalized)->first()
            : null;

        if (! $pin) {
            $this->prefilledPin = '';
            $this->admissionPin = '';
            $this->scannedPinStatus = 'invalid';
            $this->scannedPinNotice = __('The scanned admission PIN was not found. Please check your card or enter a valid PIN manually.');

            return;
        }

        if ($pin->status === AdmissionPin::STATUS_USED || $pin->used_at !== null || $pin->applicant_id !== null) {
            $this->prefilledPin = '';
            $this->admissionPin = '';
            $this->scannedPinStatus = 'invalid';
            $this->scannedPinNotice = __('The scanned admission PIN has already been used and cannot be reused.');

            return;
        }

        if ($pin->status === AdmissionPin::STATUS_VOIDED) {
            $this->prefilledPin = '';
            $this->admissionPin = '';
            $this->scannedPinStatus = 'invalid';
            $this->scannedPinNotice = __('The scanned admission PIN has been voided and is no longer valid.');

            return;
        }

        if ($pin->isExpired()) {
            $this->prefilledPin = '';
            $this->admissionPin = '';
            $this->scannedPinStatus = 'invalid';
            $this->scannedPinNotice = __('The scanned admission PIN has expired.');

            return;
        }

        if ($this->filterInstitution !== null && (int) $pin->institution_id !== (int) $this->filterInstitution) {
            $this->prefilledPin = '';
            $this->admissionPin = '';
            $this->scannedPinStatus = 'invalid';
            $this->scannedPinNotice = __('The scanned admission PIN does not belong to the selected institution.');

            return;
        }

        $this->filterInstitution ??= (int) $pin->institution_id;
        $this->prefilledPin = $pin->formattedPin();
        $this->admissionPin = $this->prefilledPin;
        $this->scannedPinStatus = 'valid';
        $this->scannedPinNotice = __('Admission PIN :pin detected from QR code. Select an application form below to continue.', [
            'pin' => $this->prefilledPin,
        ]);
    }

    public function setMode(string $newMode)
    {
        $this->mode = $newMode;
        $this->showConfirmation = false;
        $this->resetValidation();

        if ($newMode === 'pin') {
            $this->paymentOption = 'pin';
        } elseif ($newMode === 'apply') {
            $this->paymentOption = 'online';
        }
    }

    public function setInstitutionFilter(?int $institutionId): void
    {
        $this->filterInstitution = $institutionId;
    }

    public function updatedApplicationFormId($value): void
    {
        if (! $value) {
            $this->institution_id = null;
            $this->selectedFormName = '';
            $this->selectedFormAmount = null;
            $this->isProgramLocked = false;
            $this->program_id = '';

            return;
        }

        $form = ApplicationForm::with('program')->find($value);
        if (! $form) {
            $this->institution_id = null;
            $this->selectedFormName = '';
            $this->selectedFormAmount = null;
            $this->isProgramLocked = false;
            $this->program_id = '';

            return;
        }

        $this->institution_id = $form->institution_id;
        $this->selectedFormName = $form->name;
        $this->selectedFormAmount = (float) $form->amount;
        $this->isProgramLocked = (bool) $form->program_id;
        $this->program_id = $form->program_id ?: '';
    }

    public function selectForm(int $formId, ?string $paymentOption = null)
    {
        $form = ApplicationForm::with('program')->findOrFail($formId);
        $this->institution_id = $form->institution_id;
        $this->application_form_id = $formId;
        $this->selectedFormName = $form->name;
        $this->selectedFormAmount = (float) $form->amount;
        $this->isProgramLocked = (bool) $form->program_id;
        $this->program_id = $form->program_id ?: '';
        $this->paymentOption = in_array($paymentOption, ['online', 'pin'], true)
            ? $paymentOption
            : ($this->mode === 'pin' ? 'pin' : 'online');
        $this->admissionPin = ($this->paymentOption === 'pin' && $this->prefilledPin !== '')
            ? $this->prefilledPin
            : '';
        $this->resetValidation();
        $this->js('$flux.modal("purchase-form").show();');
    }

    /**
     * Step 1 – validate, create the applicant record, send the portal-link email,
     * then show the "check your email" confirmation before redirecting to Paystack.
     * When paymentOption === 'pin', delegates directly to PIN redemption to bypass Paystack.
     */
    public function submit()
    {
        if ($this->paymentOption === 'pin') {
            return $this->submitWithPin(app(AdmissionPinService::class));
        }

        $this->email = strtolower(trim((string) $this->email));

        $this->validate([
            'institution_id' => 'required|exists:institutions,id',
            'program_id' => [
                'required',
                Rule::exists('programs', 'id')->where(function ($query) {
                    $query->where('institution_id', $this->institution_id)
                        ->where('status', 'active');
                }),
            ],
            'application_form_id' => 'required|exists:application_forms,id',
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:20',
        ]);

        $institution = Institution::findOrFail($this->institution_id);
        if (! $institution->isAdmissionActive()) {
            $this->addError('institution_id', 'Admissions are currently closed for this institution.');

            return null;
        }

        // If an application already exists for this email, show an informative error
        $existing = Applicant::query()
            ->whereRaw('LOWER(email) = ?', [$this->email])
            ->latest()
            ->first();

        if ($existing) {
            $this->addError('email', 'An application already exists for this email (Ref: '.$existing->application_number.'). Please check your inbox for the portal access link.');

            return null;
        }

        // Block emails that already belong to an enrolled user (student/staff) to prevent enrollment conflicts
        if (DB::table('users')->whereRaw('LOWER(email) = ?', [$this->email])->exists()) {
            $this->addError('email', 'This email address is already registered as a system user. Please use a different email or contact the admissions office.');

            return null;
        }

        $applicant = Applicant::create([
            'application_number' => 'APP-'.date('Y').'-'.strtoupper(Str::random(6)),
            'full_name' => trim((string) $this->full_name),
            'email' => $this->email,
            'phone' => trim((string) $this->phone),
            'institution_id' => $this->institution_id,
            'program_id' => $this->program_id,
            'application_form_id' => $this->application_form_id,
            'payment_status' => 'pending',
            'admission_status' => 'pending',
        ]);

        // Send Email Notification
        $applicant->notify(new ApplicationSubmittedNotification($applicant));

        $this->applicant = $applicant;
        $this->showConfirmation = true;

        $this->js('$flux.modal("purchase-form").close();');

        return null;
    }

    /**
     * Bypass Paystack by redeeming a valid physical general admission PIN.
     */
    public function submitWithPin(AdmissionPinService $pinService)
    {
        $this->email = strtolower(trim((string) $this->email));

        if ($this->application_form_id && ! $this->institution_id) {
            $this->updatedApplicationFormId($this->application_form_id);
        }

        $this->validate([
            'application_form_id' => 'required|exists:application_forms,id',
            'institution_id' => 'required|exists:institutions,id',
            'program_id' => [
                'required',
                Rule::exists('programs', 'id')->where(function ($query) {
                    $query->where('institution_id', $this->institution_id)
                        ->where('status', 'active');
                }),
            ],
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:20',
            'admissionPin' => 'required|string|max:40',
        ]);

        $throttleKey = 'admission-pin-redeem:'.request()->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->addError('admissionPin', "Too many PIN attempts. Please try again in {$seconds} seconds.");

            return null;
        }

        RateLimiter::hit($throttleKey, 300);

        $form = ApplicationForm::with('institution')->findOrFail($this->application_form_id);
        $program = Program::findOrFail($this->program_id);

        try {
            $result = $pinService->redeemForNewApplication(
                rawPin: $this->admissionPin,
                form: $form,
                program: $program,
                applicantData: [
                    'full_name' => (string) $this->full_name,
                    'email' => (string) $this->email,
                    'phone' => (string) $this->phone,
                ],
            );
        } catch (\DomainException $e) {
            $this->addError('admissionPin', $e->getMessage());

            return null;
        }

        RateLimiter::clear($throttleKey);
        $this->js('$flux.modal("purchase-form").close();');

        return redirect()->route('applicant.portal', [
            'application_number' => $result['applicant']->application_number,
        ])->with('notify', [
            'type' => 'success',
            'message' => 'Admission PIN accepted! Please complete and submit your application credentials below.',
        ]);
    }

    public function resumeApplication()
    {
        $this->validate([
            'resumeEmail' => ['required', 'email'],
            'resumePhone' => ['required'],
        ]);

        $applicant = Applicant::query()
            ->whereRaw('LOWER(email) = ?', [strtolower(trim($this->resumeEmail))])
            ->where('phone', trim($this->resumePhone))
            ->first();

        if ($applicant) {
            return redirect()->route('applicant.portal', ['application_number' => $applicant->application_number]);
        }

        $this->addError('resumeEmail', 'No application found with this email and phone combination.');
    }

    /**
     * Step 2 – applicant has acknowledged the email notice; now redirect to Paystack.
     */
    public function proceedToPayment(PaystackService $paystackService)
    {
        if (! $this->applicant) {
            $this->showConfirmation = false;

            return;
        }

        $form = ApplicationForm::findOrFail($this->applicant->application_form_id);
        $initData = $paystackService->initializeApplicationPayment($this->applicant, $form);

        if ($initData && isset($initData['checkout_url'])) {
            return redirect()->away($initData['checkout_url']);
        }

        $this->dispatch('notify', [
            'type' => 'error',
            'message' => 'Failed to initialize the payment gateway. Please try again.',
        ]);

        return null;
    }

    public function render()
    {
        $activeForms = ApplicationForm::with(['academicSession', 'institution', 'program', 'invoice.items'])
            ->where('is_active', true)
            ->get()
            ->filter(fn ($form) => $form->institution?->isAdmissionActive());

        $formInstitutions = $activeForms
            ->pluck('institution')
            ->filter()
            ->unique('id')
            ->values();

        $filteredForms = $this->filterInstitution
            ? $activeForms->where('institution_id', $this->filterInstitution)
            : $activeForms;

        return view('livewire.pages.admissions.apply', [
            'institutions' => Institution::all(),
            'formInstitutions' => $formInstitutions,
            'forms' => $filteredForms,
            'programs' => $this->institution_id
                ? Program::query()
                    ->where('institution_id', $this->institution_id)
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->get()
                : [],
            'selectedProgram' => $this->isProgramLocked && $this->program_id
                ? Program::find($this->program_id)
                : null,
        ])->layout('layouts.guest');
    }
}
