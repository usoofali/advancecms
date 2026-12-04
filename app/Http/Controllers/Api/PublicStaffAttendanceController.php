<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LookupStaffAttendanceRequest;
use App\Http\Requests\StoreStaffAttendanceCheckInRequest;
use App\Http\Requests\VerifyStaffAttendanceLocationRequest;
use App\Models\AcademicSession;
use App\Models\CourseAllocation;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffAttendancePoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

class PublicStaffAttendanceController extends Controller
{
    /**
     * Return public metadata for an on-premise QR check-in station.
     */
    public function show(string $token): JsonResponse
    {
        $point = StaffAttendancePoint::query()
            ->with('institution:id,name,acronym,logo_path')
            ->where('token', $token)
            ->first();

        if (! $point) {
            return response()->json([
                'message' => __('Invalid or unrecognized QR attendance link.'),
            ], 404);
        }

        return response()->json([
            'id' => $point->id,
            'name' => $point->name,
            'is_active' => $point->is_active,
            'radius_meters' => $point->radius_meters,
            'institution' => [
                'id' => $point->institution->id,
                'name' => $point->institution->name,
                'acronym' => $point->institution->acronym,
                'logo_url' => $point->institution->logo_url,
            ],
        ]);
    }

    /**
     * Verify whether submitted GPS coordinates fall inside the QR station geofence.
     */
    public function verifyLocation(VerifyStaffAttendanceLocationRequest $request, string $token): JsonResponse
    {
        $point = StaffAttendancePoint::query()->where('token', $token)->first();

        if (! $point || ! $point->is_active) {
            return response()->json([
                'message' => __('This QR check-in station is inactive or no longer valid.'),
            ], 404);
        }

        $distance = $point->distanceInMeters(
            (float) $request->validated('latitude'),
            (float) $request->validated('longitude')
        );
        $withinRange = $distance <= $point->radius_meters;

        return response()->json([
            'within_range' => $withinRange,
            'distance_meters' => $distance,
            'radius_meters' => $point->radius_meters,
            'message' => $withinRange
                ? __('Location verified within :distance m of :station.', ['distance' => $distance, 'station' => $point->name])
                : __('You are :distance m away from :station. You must be within :radius m on premise to check in.', [
                    'distance' => $distance,
                    'station' => $point->name,
                    'radius' => $point->radius_meters,
                ]),
        ]);
    }

    /**
     * Identify a staff member inside the geofence and return their allocated courses.
     */
    public function lookup(LookupStaffAttendanceRequest $request, string $token): JsonResponse
    {
        $point = $this->resolvePointWithinGeofence(
            $token,
            (float) $request->validated('latitude'),
            (float) $request->validated('longitude')
        );

        if ($point instanceof JsonResponse) {
            return $point;
        }

        $identifier = trim((string) $request->validated('identifier'));
        $staff = $this->findActiveStaff($point->institution_id, $identifier);

        if (! $staff) {
            return response()->json([
                'message' => __('No active staff record matching that phone, email, or Staff ID was found for this institution.'),
            ], 404);
        }

        if (! $staff->user) {
            return response()->json([
                'message' => __('This staff profile does not have a portal user account configured for password verification.'),
            ], 422);
        }

        $allocations = $this->resolveStaffAllocations($staff, $point->institution_id);
        $checkedInTodayIds = $this->checkedInAllocationIdsToday($staff->id);

        return response()->json([
            'staff' => [
                'id' => $staff->id,
                'full_name' => trim("{$staff->first_name} {$staff->last_name}"),
                'staff_number' => $staff->staff_number,
                'designation' => $staff->designation,
            ],
            'allocations' => $allocations->map(fn (CourseAllocation $alloc): array => [
                'id' => $alloc->id,
                'course_code' => $alloc->course?->course_code ?? 'COURSE',
                'course_title' => $alloc->course?->title ?? 'Untitled Course',
                'credit_unit' => (float) ($alloc->course?->credit_unit ?? 1),
                'session_name' => $alloc->academicSession?->name,
                'semester_name' => $alloc->semester?->name,
                'checked_in_today' => in_array($alloc->id, $checkedInTodayIds, true),
            ])->values(),
        ]);
    }

    /**
     * Record a verified single QR lecture check-in for a lecturer.
     */
    public function checkIn(StoreStaffAttendanceCheckInRequest $request, string $token): JsonResponse
    {
        $validated = $request->validated();

        $point = $this->resolvePointWithinGeofence(
            $token,
            (float) $validated['latitude'],
            (float) $validated['longitude']
        );

        if ($point instanceof JsonResponse) {
            return $point;
        }

        $staff = Staff::query()
            ->with('user')
            ->where('institution_id', $point->institution_id)
            ->where('status', 'active')
            ->find($validated['staff_id']);

        if (! $staff || ! $staff->user) {
            return response()->json([
                'message' => __('Staff account not found or inactive for this institution.'),
            ], 404);
        }

        if (! Hash::check((string) $validated['password'], (string) $staff->user->password)) {
            return response()->json([
                'message' => __('Incorrect password. Please enter your account password to confirm.'),
                'errors' => [
                    'password' => [__('Incorrect password. Please enter your account password to confirm.')],
                ],
            ], 422);
        }

        $primaryId = (int) $validated['course_allocation_id'];
        $combinedIds = collect($validated['combined_allocation_ids'] ?? [])
            ->map(fn ($id): int => (int) $id)
            ->reject(fn (int $id): bool => $id === $primaryId)
            ->unique()
            ->values();

        $allSelectedIds = collect([$primaryId])->merge($combinedIds)->unique()->values();

        $ownedAllocations = CourseAllocation::query()
            ->with('course')
            ->where('institution_id', $point->institution_id)
            ->where('user_id', $staff->user->id)
            ->whereIn('id', $allSelectedIds)
            ->get()
            ->keyBy('id');

        if ($ownedAllocations->count() !== $allSelectedIds->count()) {
            return response()->json([
                'message' => __('One or more selected courses are not allocated to your profile.'),
            ], 422);
        }

        $checkedInTodayIds = $this->checkedInAllocationIdsToday($staff->id);
        $alreadyChecked = $allSelectedIds->intersect($checkedInTodayIds);

        if ($alreadyChecked->isNotEmpty()) {
            $dupCourse = $ownedAllocations->get($alreadyChecked->first())?->course?->course_code ?? __('this course');

            return response()->json([
                'message' => __('Attendance has already been recorded today for :course.', ['course' => $dupCourse]),
            ], 422);
        }

        $distance = $point->distanceInMeters((float) $validated['latitude'], (float) $validated['longitude']);

        $attendance = StaffAttendance::create([
            'institution_id' => $point->institution_id,
            'staff_id' => $staff->id,
            'user_id' => $staff->user->id,
            'course_allocation_id' => $primaryId,
            'combined_allocation_ids' => $combinedIds->isNotEmpty() ? $combinedIds->all() : null,
            'attendance_point_id' => $point->id,
            'date' => now()->toDateString(),
            'checked_in_at' => now(),
            'duration_hours' => (int) $validated['duration_hours'],
            'checkin_latitude' => (float) $validated['latitude'],
            'checkin_longitude' => (float) $validated['longitude'],
            'distance_meters' => $distance,
            'photo_base64' => $validated['photo_base64'],
            'status' => StaffAttendance::STATUS_SUBMITTED,
            'entry_method' => StaffAttendance::ENTRY_QR_SCAN,
        ]);

        $monthlyContacts = StaffAttendance::query()
            ->payable()
            ->where('staff_id', $staff->id)
            ->where('institution_id', $point->institution_id)
            ->inPeriod((int) now()->month, (int) now()->year)
            ->count();

        $primaryCourse = $ownedAllocations->get($primaryId)?->course;
        $combinedCodes = $combinedIds
            ->map(fn (int $id): ?string => $ownedAllocations->get($id)?->course?->course_code)
            ->filter()
            ->values()
            ->all();

        return response()->json([
            'message' => __('Lecture check-in recorded successfully.'),
            'attendance' => [
                'id' => $attendance->id,
                'staff_name' => trim("{$staff->first_name} {$staff->last_name}"),
                'staff_number' => $staff->staff_number,
                'course_code' => $primaryCourse?->course_code,
                'course_title' => $primaryCourse?->title,
                'combined_codes' => $combinedCodes,
                'duration_hours' => (int) $attendance->duration_hours,
                'station_name' => $point->name,
                'distance_meters' => $distance,
                'checked_in_at' => $attendance->checked_in_at->format('M j, Y · g:i A'),
                'monthly_contacts' => $monthlyContacts,
            ],
        ], 201);
    }

    private function resolvePointWithinGeofence(string $token, float $latitude, float $longitude): StaffAttendancePoint|JsonResponse
    {
        $point = StaffAttendancePoint::query()->where('token', $token)->first();

        if (! $point || ! $point->is_active) {
            return response()->json([
                'message' => __('This QR check-in station is inactive or invalid.'),
            ], 404);
        }

        $distance = $point->distanceInMeters($latitude, $longitude);
        if ($distance > $point->radius_meters) {
            return response()->json([
                'message' => __('You are :distance m away from :station. You must be within :radius m on premise to access check-in.', [
                    'distance' => $distance,
                    'station' => $point->name,
                    'radius' => $point->radius_meters,
                ]),
                'within_range' => false,
                'distance_meters' => $distance,
                'radius_meters' => $point->radius_meters,
            ], 403);
        }

        return $point;
    }

    private function findActiveStaff(int $institutionId, string $identifier): ?Staff
    {
        $lower = strtolower($identifier);
        $digits = preg_replace('/\D+/', '', $identifier) ?? '';

        $candidates = Staff::query()
            ->with('user')
            ->where('institution_id', $institutionId)
            ->where('status', 'active')
            ->where(function ($query) use ($lower, $identifier): void {
                $query->whereRaw('LOWER(email) = ?', [$lower])
                    ->orWhereRaw('LOWER(staff_number) = ?', [$lower])
                    ->orWhere('phone', $identifier);
            })
            ->get();

        if ($candidates->isNotEmpty()) {
            return $candidates->first();
        }

        if (strlen($digits) >= 7) {
            $suffix = substr($digits, -10);

            return Staff::query()
                ->with('user')
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->whereNotNull('phone')
                ->get()
                ->first(function (Staff $staff) use ($digits, $suffix): bool {
                    $staffDigits = preg_replace('/\D+/', '', (string) $staff->phone) ?? '';

                    return $staffDigits !== '' && (
                        $staffDigits === $digits ||
                        (strlen($staffDigits) >= 10 && substr($staffDigits, -10) === $suffix)
                    );
                });
        }

        return null;
    }

    /**
     * Load active-session course allocations for the lecturer (falling back to all allocations if none in active sessions).
     *
     * @return Collection<int, CourseAllocation>
     */
    private function resolveStaffAllocations(Staff $staff, int $institutionId): Collection
    {
        $activeSessionIds = AcademicSession::active()->pluck('id');

        $baseQuery = CourseAllocation::query()
            ->with(['course', 'academicSession', 'semester'])
            ->where('institution_id', $institutionId)
            ->where('user_id', $staff->user->id)
            ->latest();

        if ($activeSessionIds->isNotEmpty()) {
            $activeAllocations = (clone $baseQuery)
                ->whereIn('academic_session_id', $activeSessionIds)
                ->get();

            if ($activeAllocations->isNotEmpty()) {
                return $activeAllocations;
            }
        }

        return $baseQuery->get();
    }

    /**
     * Collect all course allocation IDs already covered by today's non-rejected check-ins for the staff member.
     *
     * @return array<int, int>
     */
    private function checkedInAllocationIdsToday(int $staffId): array
    {
        return StaffAttendance::query()
            ->where('staff_id', $staffId)
            ->whereDate('date', now()->toDateString())
            ->where('status', '!=', StaffAttendance::STATUS_REJECTED)
            ->get()
            ->flatMap(fn (StaffAttendance $row): array => $row->coveredAllocationIds())
            ->unique()
            ->values()
            ->all();
    }
}
