<?php

namespace App\Livewire\Settings;

use App\Models\User;
use App\Services\EmailUpdateService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Profile Settings')]
class Profile extends Component
{
    use WithFileUploads;

    public $photo;

    public string $croppedPhotoDataUri = '';

    public string $new_email = '';

    public string $new_email_confirmation = '';

    public string $email_change_password = '';

    public ?string $verified_available_email = null;

    public ?string $email_check_message = null;

    public bool $email_check_passed = false;

    public string $signature_data = '';

    public string $phone = '';

    public string $gender = '';

    public string $date_of_birth = '';

    public string $next_of_kin_name = '';

    public string $next_of_kin_relationship = '';

    public string $next_of_kin_phone = '';

    public string $next_of_kin_address = '';

    // Student Specific Fields
    public string $blood_group = '';

    public string $state = '';

    // Staff Bank Details
    public string $bank_name = '';

    public string $account_number = '';

    public string $account_name = '';

    public string $lga = '';

    public string $sitting_1_exam_type = '';

    public string $sitting_1_exam_number = '';

    public string $sitting_1_exam_year = '';

    public string $sitting_2_exam_type = '';

    public string $sitting_2_exam_number = '';

    public string $sitting_2_exam_year = '';

    public string $subject_english = '';

    public string $subject_mathematics = '';

    public string $subject_biology = '';

    public string $subject_chemistry = '';

    public string $subject_physics = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();

        if ($user->hasRole('Student') && $user->student) {
            $student = $user->student;
            if (! $student) {
                return;
            }

            $this->phone = $student->phone ?? '';
            $this->gender = strtolower((string) ($student->gender ?? ''));
            $this->date_of_birth = $student->date_of_birth?->format('Y-m-d') ?? '';
            $this->next_of_kin_name = $student->next_of_kin_name ?? '';
            $this->next_of_kin_relationship = $student->next_of_kin_relationship ?? '';
            $this->next_of_kin_phone = $student->next_of_kin_phone ?? '';
            $this->next_of_kin_address = $student->next_of_kin_address ?? '';
            $this->blood_group = $student->blood_group ?? '';
            $this->state = $student->state ?? '';
            $this->lga = $student->lga ?? '';
            $this->sitting_1_exam_type = $student->sitting_1_exam_type ?? '';
            $this->sitting_1_exam_number = $student->sitting_1_exam_number ?? '';
            $this->sitting_1_exam_year = (string) ($student->sitting_1_exam_year ?? '');
            $this->sitting_2_exam_type = $student->sitting_2_exam_type ?? '';
            $this->sitting_2_exam_number = $student->sitting_2_exam_number ?? '';
            $this->sitting_2_exam_year = (string) ($student->sitting_2_exam_year ?? '');
            $this->subject_english = $student->subject_english ?? '';
            $this->subject_mathematics = $student->subject_mathematics ?? '';
            $this->subject_biology = $student->subject_biology ?? '';
            $this->subject_chemistry = $student->subject_chemistry ?? '';
            $this->subject_physics = $student->subject_physics ?? '';
        } elseif ($user->isStaff() && $user->staff) {
            $staff = $user->staff;
            if (! $staff) {
                return;
            }

            $this->phone = $staff->phone ?? '';
            $this->gender = strtolower((string) ($staff->gender ?? ''));
            $this->date_of_birth = $staff->date_of_birth?->format('Y-m-d') ?? '';
            $this->next_of_kin_name = $staff->next_of_kin_name ?? '';
            $this->next_of_kin_relationship = $staff->next_of_kin_relationship ?? '';
            $this->next_of_kin_phone = $staff->next_of_kin_phone ?? '';
            $this->next_of_kin_address = $staff->next_of_kin_address ?? '';
            $this->bank_name = $staff->bank_name ?? '';
            $this->account_number = $staff->account_number ?? '';
            $this->account_name = $staff->account_name ?? '';
        }
    }

    /**
     * Reset email availability verification whenever the user modifies the new email input.
     */
    public function updatedNewEmail(): void
    {
        $this->verified_available_email = null;
        $this->email_check_message = null;
        $this->email_check_passed = false;
        $this->resetErrorBag('new_email');
    }

    /**
     * Reset the change-email modal state.
     */
    public function resetEmailChangeForm(): void
    {
        $this->reset([
            'new_email',
            'new_email_confirmation',
            'email_change_password',
            'verified_available_email',
            'email_check_message',
            'email_check_passed',
        ]);
        $this->resetErrorBag(['new_email', 'new_email_confirmation', 'email_change_password']);
    }

    /**
     * Validate format and verify system-wide availability for the requested new email.
     */
    public function checkEmailAvailability(EmailUpdateService $emailUpdateService): void
    {
        $this->verified_available_email = null;
        $this->email_check_message = null;
        $this->email_check_passed = false;

        $this->new_email = $emailUpdateService->normalize($this->new_email);

        $this->validate([
            'new_email' => ['required', 'string', 'email:rfc,filter', 'max:255'],
        ], [
            'new_email.required' => __('Please enter a new email address.'),
            'new_email.email' => __('Please enter a valid email address.'),
        ]);

        $result = $emailUpdateService->checkAvailability($this->user, $this->new_email);

        if (! $result['available']) {
            $this->email_check_passed = false;
            $this->email_check_message = $result['message'];
            $this->addError('new_email', $result['message']);

            return;
        }

        $this->email_check_passed = true;
        $this->verified_available_email = $this->new_email;
        $this->email_check_message = $result['message'];
        $this->resetErrorBag('new_email');
    }

    /**
     * Atomically update the authenticated user's email address across all linked records.
     */
    public function updateEmail(EmailUpdateService $emailUpdateService): void
    {
        $this->new_email = $emailUpdateService->normalize($this->new_email);
        $this->new_email_confirmation = $emailUpdateService->normalize($this->new_email_confirmation);

        $this->validate([
            'new_email' => ['required', 'string', 'email:rfc,filter', 'max:255', 'confirmed'],
            'email_change_password' => ['required', 'string', 'current_password'],
        ], [
            'new_email.required' => __('Please enter a new email address.'),
            'new_email.email' => __('Please enter a valid email address.'),
            'new_email.confirmed' => __('The email address confirmation does not match.'),
            'email_change_password.required' => __('Please enter your current password to confirm this change.'),
            'email_change_password.current_password' => __('The password you entered is incorrect.'),
        ]);

        if ($this->verified_available_email !== $this->new_email) {
            $this->email_check_passed = false;
            $this->addError('new_email', __('Please check email availability first before updating.'));

            return;
        }

        $emailUpdateService->updateEmail($this->user, $this->new_email);

        $this->resetEmailChangeForm();
        unset($this->user, $this->profile);

        $this->js('$flux.modal("change-email-modal").close();');
        $this->dispatch('email-updated');
    }

    /**
     * Validate the uploaded profile photo immediately when selected.
     */
    public function updatedPhoto(): void
    {
        try {
            $this->validate([
                'photo' => ['nullable', 'image', 'max:500'],
            ], $this->photoValidationMessages());
        } catch (ValidationException $e) {
            $this->reset('photo');

            throw $e;
        }
    }

    /**
     * Custom validation messages for profile photo uploads.
     *
     * @return array<string, string>
     */
    protected function photoValidationMessages(): array
    {
        return [
            'photo.image' => __('The selected file must be a valid image.'),
            'photo.max' => __('The profile picture is too big. Please upload an image that is 500 KB or less.'),
        ];
    }

    /**
     * Update the profile for the currently authenticated user.
     */
    public function updateProfile(): void
    {
        /** @var User $user */
        $user = Auth::user();

        $rules = [
            'photo' => ['nullable', 'image', 'max:500'],
            'croppedPhotoDataUri' => ['nullable', 'string', function ($attribute, $value, $fail): void {
                if (empty($value)) {
                    return;
                }

                if (! preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/is', $value, $matches)) {
                    $fail(__('Please select a valid image.'));

                    return;
                }

                $binary = base64_decode($matches[2], true);
                if ($binary === false || strlen($binary) === 0) {
                    $fail(__('Could not process this photo. Please try cropping it again.'));

                    return;
                }

                if (strlen($binary) > 512000) {
                    $fail(__('This photo is too large. Please choose a smaller image.'));

                    return;
                }

                if (@getimagesizefromstring($binary) === false) {
                    $fail(__('Please select a valid image.'));
                }
            }],
            'phone' => ['required', 'string', 'max:20'],
            'gender' => ['nullable', 'string', 'in:male,female'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'next_of_kin_name' => ['nullable', 'string', 'max:255'],
            'next_of_kin_relationship' => ['nullable', 'string', 'max:255'],
            'next_of_kin_phone' => ['nullable', 'string', 'max:255'],
            'next_of_kin_address' => ['nullable', 'string', 'max:500'],
        ];

        if ($user->hasRole('Student') && $user->student) {
            $examTypes = ['NECO', 'WAEC', 'NABTEB', 'NBAIS'];
            $validGrades = ['A', 'A1', 'B2', 'B3', 'C4', 'C5', 'C6', 'D7', 'E8', 'F9'];
            $nigerianStates = [
                'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River',
                'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'FCT', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano',
                'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun',
                'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara',
            ];

            $rules = array_merge($rules, [
                'blood_group' => ['nullable', 'string', 'max:10'],
                'state' => ['nullable', 'string', 'in:'.implode(',', $nigerianStates)],
                'lga' => ['nullable', 'string', 'max:50'],

                // Sitting 1
                'sitting_1_exam_type' => ['nullable', 'string', 'in:'.implode(',', $examTypes)],
                'sitting_1_exam_number' => ['nullable', 'string', function ($attribute, $value, $fail) {
                    if (! $this->sitting_1_exam_type) {
                        return;
                    }
                    $regex = $this->getExamRegex($this->sitting_1_exam_type);
                    if (! preg_match($regex, $value)) {
                        $fail(__('The :attribute format is invalid for :type.', ['type' => $this->sitting_1_exam_type]));
                    }
                }],
                'sitting_1_exam_year' => ['nullable', 'numeric', 'digits:4', 'min:1900', 'max:'.date('Y')],

                // Sitting 2
                'sitting_2_exam_type' => ['nullable', 'string', 'in:'.implode(',', $examTypes)],
                'sitting_2_exam_number' => ['nullable', 'string', function ($attribute, $value, $fail) {
                    if (! $this->sitting_2_exam_type) {
                        return;
                    }
                    $regex = $this->getExamRegex($this->sitting_2_exam_type);
                    if (! preg_match($regex, $value)) {
                        $fail(__('The :attribute format is invalid for :type.', ['type' => $this->sitting_2_exam_type]));
                    }
                }],
                'sitting_2_exam_year' => ['nullable', 'numeric', 'digits:4', 'min:1900', 'max:'.date('Y')],

                // Subjects
                'subject_english' => ['nullable', 'string', 'in:'.implode(',', $validGrades)],
                'subject_mathematics' => ['nullable', 'string', 'in:'.implode(',', $validGrades)],
                'subject_biology' => ['nullable', 'string', 'in:'.implode(',', $validGrades)],
                'subject_chemistry' => ['nullable', 'string', 'in:'.implode(',', $validGrades)],
                'subject_physics' => ['nullable', 'string', 'in:'.implode(',', $validGrades)],
            ]);
        }

        if ($user->isStaff()) {
            $rules = array_merge($rules, [
                'bank_name' => ['nullable', 'string', 'max:100'],
                'account_number' => ['nullable', 'string', 'digits_between:10,15'],
                'account_name' => ['nullable', 'string', 'max:100'],
            ]);
        }

        $this->validate($rules, $this->photoValidationMessages());

        $existingPhotoPath = $this->profile?->photo_path;
        $photoPath = null;

        if (! empty($this->croppedPhotoDataUri) && preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/is', $this->croppedPhotoDataUri, $matches)) {
            $extension = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
            $binary = base64_decode($matches[2], true);

            if ($binary !== false) {
                $fileName = 'profiles/'.Str::uuid().'.'.$extension;
                Storage::disk('public')->put($fileName, $binary);
                $photoPath = $fileName;
            }
        } elseif ($this->photo) {
            $photoPath = $this->photo->store('profiles', 'public');
        }

        $signaturePath = null;
        if (! empty($this->signature_data) && str_starts_with($this->signature_data, 'data:image')) {
            $imageParts = explode(';base64,', $this->signature_data);
            if (count($imageParts) === 2) {
                $imageTypeAux = explode('image/', $imageParts[0]);
                $imageType = $imageTypeAux[1] ?? 'png';
                $imageBase64 = base64_decode($imageParts[1]);
                $fileName = 'signatures/'.uniqid().'.'.$imageType;
                Storage::disk('public')->put($fileName, $imageBase64);
                $signaturePath = $fileName;
            }
        }

        if ($user->hasRole('Student') && $user->student) {
            $data = [
                'phone' => $this->phone,
                'gender' => $this->gender ?: null,
                'date_of_birth' => $this->date_of_birth ?: null,
                'next_of_kin_name' => $this->next_of_kin_name ?: null,
                'next_of_kin_relationship' => $this->next_of_kin_relationship ?: null,
                'next_of_kin_phone' => $this->next_of_kin_phone ?: null,
                'next_of_kin_address' => $this->next_of_kin_address ?: null,
                'blood_group' => $this->blood_group ?: null,
                'state' => $this->state ?: null,
                'lga' => $this->lga ?: null,
                'sitting_1_exam_type' => $this->sitting_1_exam_type ?: null,
                'sitting_1_exam_number' => $this->sitting_1_exam_number ?: null,
                'sitting_1_exam_year' => $this->sitting_1_exam_year ?: null,
                'sitting_2_exam_type' => $this->sitting_2_exam_type ?: null,
                'sitting_2_exam_number' => $this->sitting_2_exam_number ?: null,
                'sitting_2_exam_year' => $this->sitting_2_exam_year ?: null,
                'subject_english' => $this->subject_english ?: null,
                'subject_mathematics' => $this->subject_mathematics ?: null,
                'subject_biology' => $this->subject_biology ?: null,
                'subject_chemistry' => $this->subject_chemistry ?: null,
                'subject_physics' => $this->subject_physics ?: null,
            ];

            if ($photoPath) {
                $data['photo_path'] = $photoPath;
            }
            if ($signaturePath) {
                $data['signature_path'] = $signaturePath;
            }

            $user->student->update($data);
        } elseif ($user->isStaff() && $user->staff) {
            $data = [
                'phone' => $this->phone,
                'gender' => $this->gender ?: null,
                'date_of_birth' => $this->date_of_birth ?: null,
                'next_of_kin_name' => $this->next_of_kin_name ?: null,
                'next_of_kin_relationship' => $this->next_of_kin_relationship ?: null,
                'next_of_kin_phone' => $this->next_of_kin_phone ?: null,
                'next_of_kin_address' => $this->next_of_kin_address ?: null,
                'bank_name' => $this->bank_name ?: null,
                'account_number' => $this->account_number ?: null,
                'account_name' => $this->account_name ?: null,
            ];

            if ($photoPath) {
                $data['photo_path'] = $photoPath;
            }
            if ($signaturePath) {
                $data['signature_path'] = $signaturePath;
            }

            $user->staff->update($data);
        }

        if ($photoPath && $existingPhotoPath && $existingPhotoPath !== $photoPath) {
            Storage::disk('public')->delete($existingPhotoPath);
        }

        $this->reset(['photo', 'croppedPhotoDataUri']);
        unset($this->profile);

        $this->dispatch('profile-updated');
    }

    /**
     * Get the regex pattern for a specific exam type.
     */
    protected function getExamRegex(string $type): string
    {
        return match ($type) {
            'NECO' => '/^\d{10}(\d{2})?[A-Za-z]{2}$/',
            'WAEC' => '/^\d{10}$/',
            'NABTEB' => '/^\d{8}$/',
            'NBAIS' => '/^\d{6,10}$/',
            default => '/.*/',
        };
    }

    #[Computed]
    public function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    #[Computed]
    public function profile(): mixed
    {
        $user = $this->user();

        if ($user->hasRole('Student') && $user->student) {
            return $user->student;
        }

        if ($user->isStaff()) {
            return $user->staff;
        }

        return null;
    }

    public function render()
    {
        return view('livewire.settings.profile');
    }
}
