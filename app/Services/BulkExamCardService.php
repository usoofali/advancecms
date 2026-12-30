<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\CbtPinAccessControl;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Semester;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentCbtProfile;
use App\Models\User;
use Illuminate\Support\Collection;

class BulkExamCardService
{
    public function __construct(public PaymentAccessService $accessService) {}

    /**
     * Resolve locked department IDs for scoped staff roles (HOD, Academic Secretary, Exam Officer).
     *
     * @return array<int, int>
     */
    public function scopedDepartmentIds(User $user): array
    {
        if ($user->hasRole('Super Admin') || $user->hasRole('Institutional Admin')) {
            return [];
        }

        $scopedDeptIds = array_values(array_unique(array_merge(
            $user->getScopedModelIds('Academic Secretary', Department::class),
            $user->getScopedModelIds('Head of Department (HOD)', Department::class),
            $user->getScopedModelIds('Exam Officer', Department::class)
        )));

        if ($scopedDeptIds !== []) {
            return array_map('intval', $scopedDeptIds);
        }

        $staff = Staff::where('email', $user->email)->first();
        if ($staff) {
            $hodDept = Department::where('hod_id', $staff->id)->first();
            if ($hodDept) {
                return [(int) $hodDept->id];
            }
        }

        return [];
    }

    /**
     * Query matching active students, evaluate clearance/registration eligibility, and optionally hydrate print payloads.
     *
     * @param  array{
     *     institution_id?: int|string|null,
     *     department_id?: int|string|null,
     *     program_id?: int|string|null,
     *     level?: int|string|null,
     *     batch?: string|null,
     *     search?: string|null,
     *     only_cleared?: bool,
     *     only_registered?: bool,
     *     student_ids?: array<int, int>,
     * }  $filters
     * @return array{
     *     roster: Collection<int, array<string, mixed>>,
     *     cards: Collection<int, array<string, mixed>>,
     *     counts: array{total: int, eligible: int, uncleared: int, unregistered: int},
     * }
     */
    public function buildForClass(
        User $user,
        AcademicSession $session,
        Semester $semester,
        array $filters = [],
        bool $ensureCbtPins = false
    ): array {
        $institutionId = $user->hasRole('Super Admin')
            ? ($filters['institution_id'] ?? null)
            : $user->institution_id;

        $scopedDeptIds = $this->scopedDepartmentIds($user);
        $departmentId = $filters['department_id'] ?? null;
        if ($scopedDeptIds !== []) {
            if (! $departmentId || ! in_array((int) $departmentId, $scopedDeptIds, true)) {
                $departmentId = $scopedDeptIds[0];
            }
        }

        $programId = $filters['program_id'] ?? null;
        $level = $filters['level'] ?? null;
        $batch = isset($filters['batch']) ? strtoupper(trim((string) $filters['batch'])) : '';
        $search = trim((string) ($filters['search'] ?? ''));
        $onlyCleared = (bool) ($filters['only_cleared'] ?? true);
        $onlyRegistered = (bool) ($filters['only_registered'] ?? true);
        $studentIdsFilter = array_values(array_filter(array_map('intval', $filters['student_ids'] ?? [])));

        $students = Student::query()
            ->active()
            ->with(['institution', 'program.institution', 'program.department.institution'])
            ->when($institutionId, fn ($q) => $q->where('institution_id', $institutionId))
            ->when($departmentId, fn ($q) => $q->whereHas('program', fn ($pq) => $pq->where('department_id', $departmentId)))
            ->when($programId, fn ($q) => $q->where('program_id', $programId))
            ->when($level, fn ($q) => $q->atLevel($level, $session))
            ->when($batch !== '', function ($q) use ($batch): void {
                if ($batch === 'A') {
                    $q->where(fn ($sq) => $sq->where('batch', 'A')->orWhereNull('batch')->orWhere('batch', ''));
                } else {
                    $q->where('batch', $batch);
                }
            })
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sq) use ($search): void {
                    $sq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('matric_number', 'like', "%{$search}%");
                });
            })
            ->when($studentIdsFilter !== [], fn ($q) => $q->whereIn('id', $studentIdsFilter))
            ->get()
            ->sort(fn (Student $a, Student $b): int => $this->compareStudents($a, $b))
            ->values();

        if ($students->isEmpty()) {
            return [
                'roster' => collect(),
                'cards' => collect(),
                'counts' => [
                    'total' => 0,
                    'eligible' => 0,
                    'uncleared' => 0,
                    'unregistered' => 0,
                ],
            ];
        }

        $studentIds = $students->pluck('id')->all();

        $registrationsByStudent = $ensureCbtPins
            ? CourseRegistration::query()
                ->with('course')
                ->whereIn('student_id', $studentIds)
                ->where('academic_session_id', $session->id)
                ->where('semester_id', $semester->id)
                ->get()
                ->groupBy('student_id')
            : CourseRegistration::query()
                ->selectRaw('student_id, COUNT(*) as total')
                ->whereIn('student_id', $studentIds)
                ->where('academic_session_id', $session->id)
                ->where('semester_id', $semester->id)
                ->groupBy('student_id')
                ->pluck('total', 'student_id');

        $profilesByStudent = $ensureCbtPins
            ? StudentCbtProfile::query()
                ->whereIn('student_id', $studentIds)
                ->where('academic_session_id', $session->id)
                ->where('semester_id', $semester->id)
                ->get()
                ->keyBy('student_id')
            : collect();

        $signaturesByInstitution = $ensureCbtPins
            ? $this->resolveExamOfficerSignatures(
                $students->pluck('institution_id')->filter()->unique()->values()->all()
            )
            : [];

        $missingByStudent = $this->accessService->getMissingInvoicesForExamCardBatch($students, $session, $semester);

        $pinUnlockCache = [];
        $roster = collect();
        $cards = collect();
        $eligibleCount = 0;
        $unclearedCount = 0;
        $unregisteredCount = 0;

        foreach ($students as $student) {
            if ($ensureCbtPins) {
                $allRegs = $registrationsByStudent->get($student->id, collect());
                $registrations = $allRegs->where('is_carryover', false)->values();
                $carryovers = $allRegs->where('is_carryover', true)->values();
                $coursesCount = $allRegs->count();
            } else {
                $registrations = collect();
                $carryovers = collect();
                $coursesCount = (int) ($registrationsByStudent->get($student->id, 0));
            }

            $missingTemplates = $missingByStudent[$student->id] ?? collect();
            $isCleared = $missingTemplates->isEmpty();
            $hasCourses = $coursesCount > 0;

            if (! $isCleared) {
                $unclearedCount++;
            }

            if (! $hasCourses) {
                $unregisteredCount++;
            }

            $exclusionReasons = [];
            if ($onlyCleared && ! $isCleared) {
                $exclusionReasons[] = __('Unpaid fees');
            }
            if ($onlyRegistered && ! $hasCourses) {
                $exclusionReasons[] = __('No courses registered');
            }

            $isEligible = $exclusionReasons === [];

            $rosterEntry = [
                'student' => $student,
                'courses_count' => $coursesCount,
                'is_cleared' => $isCleared,
                'missing_invoice_titles' => $missingTemplates->pluck('title')->values()->all(),
                'has_courses' => $hasCourses,
                'is_eligible' => $isEligible,
                'exclusion_reasons' => $exclusionReasons,
            ];

            $roster->push($rosterEntry);

            if (! $isEligible) {
                continue;
            }

            $eligibleCount++;

            if (! $ensureCbtPins) {
                continue;
            }

            $profile = $profilesByStudent->get($student->id);
            if (! $profile) {
                $profile = StudentCbtProfile::firstOrCreate([
                    'student_id' => $student->id,
                    'academic_session_id' => $session->id,
                    'semester_id' => $semester->id,
                ], [
                    'cbt_pin' => (string) random_int(111111, 999999),
                    'last_generated_at' => now(),
                ]);
                $profilesByStudent->put($student->id, $profile);
            }

            $unlockKey = "{$student->institution_id}:{$student->program_id}";
            if (! array_key_exists($unlockKey, $pinUnlockCache)) {
                $pinUnlockCache[$unlockKey] = CbtPinAccessControl::isUnlocked(
                    $student->institution_id,
                    (int) $session->id,
                    (int) $semester->id,
                    $student->program_id
                );
            }

            $cards->push([
                'student' => $student,
                'registrations' => $registrations,
                'carryovers' => $carryovers,
                'cbtPin' => $profile?->cbt_pin,
                'isPinUnlocked' => $pinUnlockCache[$unlockKey],
                'examOfficerSignature' => $signaturesByInstitution[$student->institution_id] ?? null,
            ]);
        }

        return [
            'roster' => $roster,
            'cards' => $cards,
            'counts' => [
                'total' => $students->count(),
                'eligible' => $eligibleCount,
                'uncleared' => $unclearedCount,
                'unregistered' => $unregisteredCount,
            ],
        ];
    }

    /**
     * Resolve examination officer signature URLs once per institution.
     *
     * @param  array<int, int|string>  $institutionIds
     * @return array<int|string, ?string>
     */
    protected function resolveExamOfficerSignatures(array $institutionIds): array
    {
        if ($institutionIds === []) {
            return [];
        }

        $signatures = [];

        foreach ($institutionIds as $instId) {
            $officerStaff = Staff::where('institution_id', $instId)
                ->whereNotNull('signature_path')
                ->where(function ($q): void {
                    $q->whereHas('role', function ($rq): void {
                        $rq->whereIn('role_name', ['Exam Officer', 'Examination Officer']);
                    })->orWhereHas('user.roles', function ($rq): void {
                        $rq->whereIn('role_name', ['Exam Officer', 'Examination Officer']);
                    })->orWhere('designation', 'like', '%Exam%')
                        ->orWhere('designation', 'like', '%Examination%');
                })
                ->first();

            $signatures[$instId] = $officerStaff?->signature_path
                ? asset('storage/'.$officerStaff->signature_path)
                : null;
        }

        return $signatures;
    }

    protected function compareStudents(Student $a, Student $b): int
    {
        $batchA = strtoupper(trim((string) ($a->batch ?? '')));
        $batchB = strtoupper(trim((string) ($b->batch ?? '')));
        $batchA = $batchA !== '' ? $batchA : 'A';
        $batchB = $batchB !== '' ? $batchB : 'A';

        if ($batchA !== $batchB) {
            return strcmp($batchA, $batchB);
        }

        [$prefixA, $serialA] = $this->parseMatricSortKey((string) $a->matric_number);
        [$prefixB, $serialB] = $this->parseMatricSortKey((string) $b->matric_number);

        $prefixComparison = strnatcasecmp($prefixA, $prefixB);
        if ($prefixComparison !== 0) {
            return $prefixComparison;
        }

        if ($serialA !== $serialB) {
            return $serialA <=> $serialB;
        }

        $matricComparison = strnatcasecmp((string) $a->matric_number, (string) $b->matric_number);
        if ($matricComparison !== 0) {
            return $matricComparison;
        }

        return $a->id <=> $b->id;
    }

    /**
     * @return array{0: string, 1: int}
     */
    protected function parseMatricSortKey(string $matricNumber): array
    {
        $normalized = strtoupper(trim($matricNumber));

        if (preg_match('/^(.*?)(\d+)(?:\/[A-Z]+)?$/', $normalized, $matches) === 1) {
            return [$matches[1], (int) $matches[2]];
        }

        return [$normalized, PHP_INT_MAX];
    }
}
