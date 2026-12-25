<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Applicant;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmailUpdateService
{
    /**
     * Normalize an email address for consistent comparison and storage.
     */
    public function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * Check whether the given email address is available across the entire system
     * (users, students, staff, and applicants), excluding the current user's own linked records.
     *
     * @return array{available: bool, message: string}
     */
    public function checkAvailability(User $user, string $email): array
    {
        $normalized = $this->normalize($email);
        $oldEmail = $this->normalize((string) $user->email);

        if ($normalized === '') {
            return [
                'available' => false,
                'message' => __('Please enter an email address.'),
            ];
        }

        if ($normalized === $oldEmail) {
            return [
                'available' => false,
                'message' => __('This is already your current email address.'),
            ];
        }

        $linkedStudent = Student::whereRaw('LOWER(email) = ?', [$oldEmail])->first();
        $linkedStaff = Staff::whereRaw('LOWER(email) = ?', [$oldEmail])->first();
        $linkedApplicant = Applicant::whereRaw('LOWER(email) = ?', [$oldEmail])->first();

        $isTaken = User::whereRaw('LOWER(email) = ?', [$normalized])
            ->where('id', '!=', $user->id)
            ->exists()
            || Student::whereRaw('LOWER(email) = ?', [$normalized])
                ->when($linkedStudent, fn ($query) => $query->where('id', '!=', $linkedStudent->id))
                ->exists()
            || Staff::whereRaw('LOWER(email) = ?', [$normalized])
                ->when($linkedStaff, fn ($query) => $query->where('id', '!=', $linkedStaff->id))
                ->exists()
            || Applicant::whereRaw('LOWER(email) = ?', [$normalized])
                ->when($linkedApplicant, fn ($query) => $query->where('id', '!=', $linkedApplicant->id))
                ->exists();

        if ($isTaken) {
            return [
                'available' => false,
                'message' => __('This email address is already in use. Please try a different email address.'),
            ];
        }

        return [
            'available' => true,
            'message' => __('This email address is available.'),
        ];
    }

    /**
     * Atomically update a user's email address across the user account and all linked
     * personal profile records (student, staff, and applicant) without triggering
     * destructive model hooks or resetting passwords/roles.
     *
     * @throws ValidationException
     */
    public function updateEmail(User $user, string $newEmail): void
    {
        $normalized = $this->normalize($newEmail);
        $oldEmail = $this->normalize((string) $user->email);

        DB::transaction(function () use ($user, $oldEmail, $normalized): void {
            $availability = $this->checkAvailability($user, $normalized);

            if (! $availability['available']) {
                throw ValidationException::withMessages([
                    'new_email' => [$availability['message']],
                ]);
            }

            $linkedStudent = Student::whereRaw('LOWER(email) = ?', [$oldEmail])->first();
            $linkedStaff = Staff::whereRaw('LOWER(email) = ?', [$oldEmail])->first();
            $linkedApplicant = Applicant::whereRaw('LOWER(email) = ?', [$oldEmail])->first();

            $user->forceFill([
                'email' => $normalized,
            ])->save();

            $syncedProfiles = [];

            if ($linkedStudent) {
                $linkedStudent->email = $normalized;
                $linkedStudent->saveQuietly();
                $syncedProfiles[] = 'student';
            }

            if ($linkedStaff) {
                $linkedStaff->email = $normalized;
                $linkedStaff->saveQuietly();
                $syncedProfiles[] = 'staff';
            }

            if ($linkedApplicant) {
                $linkedApplicant->email = $normalized;
                $linkedApplicant->saveQuietly();
                $syncedProfiles[] = 'applicant';
            }

            DB::table('password_reset_tokens')
                ->whereRaw('LOWER(email) = ?', [$oldEmail])
                ->delete();

            ActivityLog::create([
                'institution_id' => $user->institution_id,
                'user_id' => $user->id,
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'subject_label' => $user->name,
                'action' => 'updated_email',
                'module' => 'Settings',
                'description' => sprintf('Changed account email from %s to %s', $oldEmail, $normalized),
                'properties' => [
                    'old_email' => $oldEmail,
                    'new_email' => $normalized,
                    'synced_profiles' => $syncedProfiles,
                ],
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
            ]);
        });

        $user->refresh();
        $user->unsetRelation('student');
        $user->unsetRelation('staff');
    }
}
