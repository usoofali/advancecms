<?php

use App\Livewire\Settings\Profile;
use App\Models\AcademicSession;
use App\Models\ActivityLog;
use App\Models\Applicant;
use App\Models\ApplicationForm;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;

test('profile page is displayed', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get('/settings/profile')->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Volt::test('settings.profile')
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toEqual('Test User');
    expect($user->email)->toEqual('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when email address is unchanged', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Volt::test('settings.profile')
        ->set('name', 'Test User')
        ->set('email', $user->email)
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Volt::test('settings.delete-user-form')
        ->set('password', 'password')
        ->call('deleteUser');

    $response
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh())->toBeNull();
    expect(auth()->check())->toBeFalse();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Volt::test('settings.delete-user-form')
        ->set('password', 'wrong-password')
        ->call('deleteUser');

    $response->assertHasErrors(['password']);

    expect($user->fresh())->not->toBeNull();
});

test('staff can load and update gender and date of birth on profile settings', function () {
    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create();
    $staff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'email' => 'staff.profile@example.com',
        'gender' => 'Female',
        'date_of_birth' => '1990-05-14',
        'phone' => '08012345678',
    ]);

    $user = User::where('email', 'staff.profile@example.com')->firstOrFail();

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->assertSet('gender', 'female')
        ->assertSet('date_of_birth', '1990-05-14')
        ->set('gender', 'male')
        ->set('date_of_birth', '1992-08-20')
        ->call('updateProfile')
        ->assertHasNoErrors();

    $staff->refresh();
    expect($staff->gender)->toBe('male');
    expect($staff->date_of_birth?->format('Y-m-d'))->toBe('1992-08-20');
});

test('profile photo upload rejects images larger than 500 KB and accepts images up to 500 KB', function () {
    Storage::fake('public');
    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create();
    $staff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'email' => 'photo.limit@example.com',
        'phone' => '08012345678',
    ]);

    $user = User::where('email', 'photo.limit@example.com')->firstOrFail();

    $oversizedPhoto = UploadedFile::fake()->image('large.jpg')->size(501);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('photo', $oversizedPhoto)
        ->assertHasErrors(['photo' => 'max'])
        ->assertSet('photo', null);

    expect($staff->fresh()->photo_path)->toBeNull();

    $validPhoto = UploadedFile::fake()->image('valid.jpg')->size(500);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('photo', $validPhoto)
        ->assertHasNoErrors('photo')
        ->call('updateProfile')
        ->assertHasNoErrors();

    $staff->refresh();
    expect($staff->photo_path)->not->toBeNull();
    Storage::disk('public')->assertExists($staff->photo_path);
});

test('student can safely change email across user, student, and applicant records while preserving password and role', function () {
    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create();
    $program = Program::factory()->create(['institution_id' => $institution->id]);
    $form = ApplicationForm::create([
        'institution_id' => $institution->id,
        'academic_session_id' => AcademicSession::factory()->create()->id,
        'name' => 'General Form',
        'amount' => 5000,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
        'is_active' => true,
    ]);

    Student::$suppressEnrollmentNotification = true;

    $student = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'email' => 'fake.student@temp.local',
        'phone' => '08012345678',
    ]);

    $applicant = Applicant::create([
        'application_number' => 'APP-2026-EMAIL1',
        'full_name' => $student->first_name.' '.$student->last_name,
        'email' => 'fake.student@temp.local',
        'phone' => '08012345678',
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'application_form_id' => $form->id,
        'payment_status' => 'paid',
        'admission_status' => 'admitted',
        'enrolled_at' => now(),
    ]);

    $user = User::where('email', 'fake.student@temp.local')->firstOrFail();
    $originalUserId = $user->id;
    $user->forceFill(['password' => Hash::make('my-custom-secret')])->save();

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('new_email', '  Live.Student@Example.COM  ')
        ->call('checkEmailAvailability')
        ->assertHasNoErrors('new_email')
        ->assertSet('email_check_passed', true)
        ->assertSet('verified_available_email', 'live.student@example.com')
        ->set('new_email_confirmation', 'live.student@example.com')
        ->set('email_change_password', 'my-custom-secret')
        ->call('updateEmail')
        ->assertHasNoErrors()
        ->assertDispatched('email-updated');

    $user->refresh();
    $student->refresh();
    $applicant->refresh();

    expect($user->id)->toBe($originalUserId);
    expect($user->email)->toBe('live.student@example.com');
    expect($student->email)->toBe('live.student@example.com');
    expect($applicant->email)->toBe('live.student@example.com');
    expect(Hash::check('my-custom-secret', $user->password))->toBeTrue();
    expect($user->hasRole('Student'))->toBeTrue();
    expect($user->student?->id)->toBe($student->id);
    expect(User::where('email', 'fake.student@temp.local')->exists())->toBeFalse();
    expect(ActivityLog::where('action', 'updated_email')->where('user_id', $user->id)->exists())->toBeTrue();
});

test('staff can safely change email across user and staff records without duplicating user', function () {
    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create();
    $staff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'email' => 'old.staff@temp.local',
        'phone' => '08012345678',
    ]);

    $user = User::where('email', 'old.staff@temp.local')->firstOrFail();
    $originalUserId = $user->id;
    $user->forceFill(['password' => Hash::make('staff-secret-99')])->save();

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('new_email', 'active.staff@example.com')
        ->call('checkEmailAvailability')
        ->assertSet('email_check_passed', true)
        ->set('new_email_confirmation', 'active.staff@example.com')
        ->set('email_change_password', 'staff-secret-99')
        ->call('updateEmail')
        ->assertHasNoErrors()
        ->assertDispatched('email-updated');

    $user->refresh();
    $staff->refresh();

    expect($user->id)->toBe($originalUserId);
    expect($user->email)->toBe('active.staff@example.com');
    expect($staff->email)->toBe('active.staff@example.com');
    expect(Hash::check('staff-secret-99', $user->password))->toBeTrue();
    expect($user->staff?->id)->toBe($staff->id);
    expect(User::where('email', 'old.staff@temp.local')->exists())->toBeFalse();
});

test('email change rejects duplicates across users, students, staff, and applicants, and enforces validation guards', function () {
    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create(['email' => 'info@school.edu.ng']);
    $program = Program::factory()->create(['institution_id' => $institution->id]);
    $form = ApplicationForm::create([
        'institution_id' => $institution->id,
        'academic_session_id' => AcademicSession::factory()->create()->id,
        'name' => 'General Form',
        'amount' => 5000,
        'start_date' => now()->subDay(),
        'end_date' => now()->addMonth(),
        'is_active' => true,
    ]);

    $currentUser = User::factory()->create([
        'institution_id' => $institution->id,
        'email' => 'me@example.com',
        'password' => Hash::make('password123'),
    ]);

    User::factory()->create(['email' => 'taken.user@example.com']);

    $otherStudent = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'email' => 'taken.student@example.com',
    ]);
    // Even if the other student's user row were missing, students table alone must block it
    User::where('email', 'taken.student@example.com')->delete();

    $otherStaff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'email' => 'taken.staff@example.com',
    ]);
    User::where('email', 'taken.staff@example.com')->delete();

    Applicant::create([
        'application_number' => 'APP-2026-TAKEN1',
        'full_name' => 'Other Applicant',
        'email' => 'taken.applicant@example.com',
        'phone' => '08099999999',
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'application_form_id' => $form->id,
        'payment_status' => 'pending',
        'admission_status' => 'pending',
    ]);

    // 1. Rejects invalid format
    Livewire::actingAs($currentUser)
        ->test(Profile::class)
        ->set('new_email', 'not-an-email')
        ->call('checkEmailAvailability')
        ->assertHasErrors(['new_email'])
        ->assertSet('email_check_passed', false);

    // 2. Rejects current email & duplicates across all personal tables (case-insensitive)
    foreach ([
        'ME@example.com',
        'TAKEN.USER@example.com',
        'TAKEN.STUDENT@example.com',
        'TAKEN.STAFF@example.com',
        'TAKEN.APPLICANT@example.com',
    ] as $blockedEmail) {
        Livewire::actingAs($currentUser)
            ->test(Profile::class)
            ->set('new_email', $blockedEmail)
            ->call('checkEmailAvailability')
            ->assertHasErrors(['new_email'])
            ->assertSet('email_check_passed', false);
    }

    // 3. Rejects direct updateEmail without passing availability check first
    Livewire::actingAs($currentUser)
        ->test(Profile::class)
        ->set('new_email', 'brand.new@example.com')
        ->set('new_email_confirmation', 'brand.new@example.com')
        ->set('email_change_password', 'password123')
        ->call('updateEmail')
        ->assertHasErrors(['new_email']);

    // 4. Rejects wrong password and mismatched confirmation
    Livewire::actingAs($currentUser)
        ->test(Profile::class)
        ->set('new_email', 'brand.new@example.com')
        ->call('checkEmailAvailability')
        ->assertSet('email_check_passed', true)
        ->set('new_email_confirmation', 'different@example.com')
        ->set('email_change_password', 'wrong-password')
        ->call('updateEmail')
        ->assertHasErrors(['new_email', 'email_change_password']);

    // 5. Editing new_email after passing check resets availability state
    Livewire::actingAs($currentUser)
        ->test(Profile::class)
        ->set('new_email', 'brand.new@example.com')
        ->call('checkEmailAvailability')
        ->assertSet('email_check_passed', true)
        ->set('new_email', 'changed.after.check@example.com')
        ->assertSet('email_check_passed', false)
        ->assertSet('verified_available_email', null);

    expect($currentUser->fresh()->email)->toBe('me@example.com');
});

test('profile accepts cropped Base64 photo, deletes previous photo, and rejects invalid or oversized cropped payloads', function () {
    Storage::fake('public');
    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create();
    $staff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'email' => 'cropper.staff@example.com',
        'phone' => '08012345678',
    ]);

    Storage::disk('public')->put('profiles/old-photo.jpg', 'old-bytes');
    $staff->update(['photo_path' => 'profiles/old-photo.jpg']);

    $user = User::where('email', 'cropper.staff@example.com')->firstOrFail();

    // Verify UI contains camera capture, cropper controls, and Change Email trigger
    $this->actingAs($user)
        ->get('/settings/profile')
        ->assertOk()
        ->assertSee('Change Email')
        ->assertSee('Take Photo')
        ->assertSee('capture="user"', false)
        ->assertSee('Upload & Crop Photo')
        ->assertSee('Crop & Apply Photo');

    // Reject invalid Base64 payload
    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('croppedPhotoDataUri', 'data:image/jpeg;base64,not-valid-image')
        ->call('updateProfile')
        ->assertHasErrors(['croppedPhotoDataUri']);

    // Reject oversized (> 500 KB) Base64 payload
    $oversizedPayload = 'data:image/jpeg;base64,'.base64_encode(str_repeat('A', 520000));
    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('croppedPhotoDataUri', $oversizedPayload)
        ->call('updateProfile')
        ->assertHasErrors(['croppedPhotoDataUri']);

    // Accept valid cropped JPEG Base64 payload
    $img = imagecreatetruecolor(80, 80);
    ob_start();
    imagejpeg($img, null, 80);
    $jpegBytes = (string) ob_get_clean();
    imagedestroy($img);

    $validDataUri = 'data:image/jpeg;base64,'.base64_encode($jpegBytes);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('croppedPhotoDataUri', $validDataUri)
        ->call('updateProfile')
        ->assertHasNoErrors();

    $staff->refresh();
    expect($staff->photo_path)->not->toBeNull();
    expect($staff->photo_path)->not->toBe('profiles/old-photo.jpg');
    Storage::disk('public')->assertExists($staff->photo_path);
    Storage::disk('public')->assertMissing('profiles/old-photo.jpg');
});
