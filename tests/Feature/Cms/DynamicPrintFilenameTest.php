<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Program;
use App\Models\ProjectSession;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use App\Support\PrintFilename;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('PrintFilename builds clean filesystem-safe filenames from dynamic segments', function (): void {
    expect(PrintFilename::make([
        'Students-List',
        'CHS',
        'Community Health',
        'DCH',
        '200L',
        'Batch-A',
        'Active',
    ]))->toBe('Students-List_CHS_Community-Health_DCH_200L_Batch-A_Active');

    expect(PrintFilename::make([
        'Results',
        '2025/2026',
        'First-Semester',
        null,
        '',
        'null',
        'CHE 201: Intro?',
    ]))->toBe('Results_2025-2026_First-Semester_CHE-201-Intro');

    expect(PrintFilename::make([null, '', '   '], 'Default-Doc'))->toBe('Default-Doc');
});

test('students print list, results index, invoice report, and project report render filter-aware print filenames', function (): void {
    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create(['name' => 'College of Health', 'acronym' => 'COH']);
    $department = Department::factory()->for($institution)->create(['name' => 'Community Health']);
    $program = Program::factory()->for($institution)->for($department)->create([
        'name' => 'Diploma in Community Health',
        'acronym' => 'DCH',
    ]);

    $session = AcademicSession::factory()->create(['name' => '2025/2026', 'status' => 'active']);
    $semester = Semester::create([
        'academic_session_id' => $session->id,
        'name' => 'first',
        'status' => 'active',
    ]);
    $course = Course::create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'program_id' => $program->id,
        'course_code' => 'CHE201',
        'title' => 'Primary Health Care',
        'credit_unit' => 3,
        'level' => 200,
        'semester' => 1,
        'status' => 'active',
    ]);

    $adminRole = Role::where('role_name', 'Institutional Admin')->firstOrFail();
    $admin = User::factory()->create(['institution_id' => $institution->id]);
    $admin->roles()->sync([$adminRole->role_id]);

    // 1. Students Print List with filters
    $this->actingAs($admin)
        ->get(route('cms.students.print', [
            'institution_id' => $institution->id,
            'department_id' => $department->id,
            'program_id' => $program->id,
            'level' => '200',
            'batch' => 'A',
            'status' => 'active',
        ]))
        ->assertOk()
        ->assertSee('data-print-title="Students-List_COH_Community-Health_DCH_200L_Batch-A_Active"', false);

    // 2. Results Index with session, semester, department, program, level, course filters
    Livewire::actingAs($admin)
        ->test('pages::cms.results.index')
        ->set('department_id', $department->id)
        ->set('program_id', $program->id)
        ->set('session_id', $session->id)
        ->set('level', '200')
        ->set('semester_id', $semester->id)
        ->set('course_id', $course->id)
        ->assertSeeHtml('data-print-title="Results_2025-2026_First-Semester_Community-Health_DCH_200L_CHE201"');

    // 3. Student Result Slip (Portal)
    $student = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Amina',
        'last_name' => 'Yusuf',
        'matric_number' => 'COH/DCH/2025/001',
        'email' => 'amina.yusuf@example.com',
        'status' => 'active',
    ]);
    $studentUser = User::where('email', 'amina.yusuf@example.com')->firstOrFail();

    Livewire::actingAs($studentUser)
        ->test('pages::cms.results.portal')
        ->set('filterSession', $session->id)
        ->assertSeeHtml('data-print-title="Result-Slip_COH-DCH-2025-001_Amina-Yusuf_2025-2026"');

    // 3b. Student Course Form & Exam Card
    Livewire::actingAs($studentUser)
        ->test('pages::cms.students.course-form')
        ->set('session_id', $session->id)
        ->set('semester_id', $semester->id)
        ->assertSeeHtml('data-print-title="Course-Form_COH-DCH-2025-001_Amina-Yusuf_2025-2026_First-Semester"');

    Livewire::actingAs($studentUser)
        ->test('pages::cms.students.exam-card')
        ->set('session_id', $session->id)
        ->set('semester_id', $semester->id)
        ->assertSeeHtml('data-print-title="Exam-Card_COH-DCH-2025-001_Amina-Yusuf_2025-2026_First-Semester"');

    // 4. Invoice Print Report
    $invoice = Invoice::create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'department_id' => $department->id,
        'program_id' => $program->id,
        'level' => '200',
        'title' => '200L Tuition Fee',
        'category' => 'registration',
        'status' => 'published',
        'due_date' => now()->addMonth(),
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('cms.invoices.print-report', [
            'invoice' => $invoice->id,
            'level' => '200',
            'status' => 'paid',
            'institution_id' => $institution->id,
        ]))
        ->assertOk()
        ->assertSee('data-print-title="Invoice-Report_200L-Tuition-Fee_2025-2026_200L_Paid"', false);

    // 5. Project Print Report
    $projectSession = ProjectSession::create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'title' => '2025/2026 Projects',
        'status' => 'Active',
    ]);

    $this->actingAs($admin)
        ->get(route('cms.projects.print-report', [
            'session_id' => $projectSession->id,
            'dept_id' => $department->id,
            'prog_id' => $program->id,
            'status' => 'Completed',
        ]))
        ->assertOk()
        ->assertSee('data-print-title="Project-Report_2025-2026-Projects_Community-Health_DCH_Completed"', false);
});

test('students print list sorts by batch then numeric serial and matric number', function (): void {
    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create(['name' => 'College of Health', 'acronym' => 'COH']);
    $department = Department::factory()->for($institution)->create(['name' => 'Community Health']);
    $program = Program::factory()->for($institution)->for($department)->create([
        'name' => 'Diploma in Community Health',
        'acronym' => 'DCH',
    ]);
    AcademicSession::factory()->create(['name' => '2025/2026', 'status' => 'active']);

    $adminRole = Role::where('role_name', 'Institutional Admin')->firstOrFail();
    $admin = User::factory()->create(['institution_id' => $institution->id]);
    $admin->roles()->sync([$adminRole->role_id]);

    Student::$suppressEnrollmentNotification = true;

    try {
        $records = [
            ['matric_number' => 'COH/DCH/2025/010/B', 'batch' => 'B', 'email' => 'b10@example.com'],
            ['matric_number' => 'COH/DCH/2025/001/C', 'batch' => 'C', 'email' => 'c1@example.com'],
            ['matric_number' => 'COH/DCH/2025/010', 'batch' => 'A', 'email' => 'a10@example.com'],
            ['matric_number' => 'COH/DCH/2025/001/B', 'batch' => 'B', 'email' => 'b1@example.com'],
            ['matric_number' => 'COH/DCH/2025/2', 'batch' => null, 'email' => 'a2@example.com'],
            ['matric_number' => 'COH/DCH/2025/002/B', 'batch' => 'B', 'email' => 'b2@example.com'],
            ['matric_number' => 'COH/DCH/2025/001', 'batch' => 'A', 'email' => 'a1@example.com'],
        ];

        foreach ($records as $record) {
            Student::factory()->create([
                'institution_id' => $institution->id,
                'program_id' => $program->id,
                'admission_year' => '2025',
                'entry_level' => 100,
                'status' => 'active',
                ...$record,
            ]);
        }
    } finally {
        Student::$suppressEnrollmentNotification = false;
    }

    // All batches: Batch A (including null) first in serial order, then Batch B, then Batch C
    $this->actingAs($admin)
        ->get(route('cms.students.print', [
            'institution_id' => $institution->id,
            'program_id' => $program->id,
        ]))
        ->assertOk()
        ->assertSeeInOrder([
            'COH/DCH/2025/001',
            'COH/DCH/2025/2',
            'COH/DCH/2025/010',
            'COH/DCH/2025/001/B',
            'COH/DCH/2025/002/B',
            'COH/DCH/2025/010/B',
            'COH/DCH/2025/001/C',
        ]);

    // Specific batch (Batch B): only Batch B students sorted by serial/matric number
    $this->actingAs($admin)
        ->get(route('cms.students.print', [
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'batch' => 'B',
        ]))
        ->assertOk()
        ->assertSeeInOrder([
            'COH/DCH/2025/001/B',
            'COH/DCH/2025/002/B',
            'COH/DCH/2025/010/B',
        ])
        ->assertDontSee('COH/DCH/2025/001<', false)
        ->assertDontSee('COH/DCH/2025/001/C');

    // Specific batch (Batch A): includes null and 'A', sorted by serial/matric number
    $this->actingAs($admin)
        ->get(route('cms.students.print', [
            'institution_id' => $institution->id,
            'program_id' => $program->id,
            'batch' => 'A',
        ]))
        ->assertOk()
        ->assertSeeInOrder([
            'COH/DCH/2025/001',
            'COH/DCH/2025/2',
            'COH/DCH/2025/010',
        ])
        ->assertDontSee('COH/DCH/2025/001/B')
        ->assertDontSee('COH/DCH/2025/001/C');
});
