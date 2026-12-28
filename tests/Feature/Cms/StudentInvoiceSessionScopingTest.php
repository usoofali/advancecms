<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Program;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use App\Services\PaymentAccessService;
use App\Services\StudentInvoiceService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);

    $this->institution = Institution::factory()->create();
    $this->department = Department::factory()->for($this->institution)->create();
    $this->program = Program::factory()->for($this->institution)->for($this->department)->create([
        'duration_years' => 3,
    ]);

    $this->session2025 = AcademicSession::factory()->create(['name' => '2025/2026', 'status' => 'closed']);
    $this->session2026 = AcademicSession::factory()->create(['name' => '2026/2027', 'status' => 'active']);
    $creator = User::factory()->create(['institution_id' => $this->institution->id]);

    $this->invoice2025Level100 = Invoice::create([
        'institution_id' => $this->institution->id,
        'academic_session_id' => $this->session2025->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program->id,
        'level' => '100',
        'title' => '2025/2026 100L Tuition',
        'category' => 'registration',
        'status' => 'published',
        'due_date' => now()->addMonth(),
        'is_required_for_registration' => true,
        'required_percent_for_registration' => 100,
        'created_by' => $creator->id,
    ]);
    InvoiceItem::create(['invoice_id' => $this->invoice2025Level100->id, 'item_name' => 'Tuition', 'amount' => 50000]);

    $this->invoice2025AllLevels = Invoice::create([
        'institution_id' => $this->institution->id,
        'academic_session_id' => $this->session2025->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program->id,
        'level' => null,
        'title' => '2025/2026 General Levy',
        'category' => 'other',
        'status' => 'published',
        'due_date' => now()->addMonth(),
        'created_by' => $creator->id,
    ]);
    InvoiceItem::create(['invoice_id' => $this->invoice2025AllLevels->id, 'item_name' => 'Levy', 'amount' => 5000]);

    $this->invoice2026Level100 = Invoice::create([
        'institution_id' => $this->institution->id,
        'academic_session_id' => $this->session2026->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program->id,
        'level' => '100',
        'title' => '2026/2027 100L Tuition',
        'category' => 'registration',
        'status' => 'published',
        'due_date' => now()->addMonth(),
        'created_by' => $creator->id,
    ]);
    InvoiceItem::create(['invoice_id' => $this->invoice2026Level100->id, 'item_name' => 'Tuition', 'amount' => 60000]);

    $this->invoice2026Level200 = Invoice::create([
        'institution_id' => $this->institution->id,
        'academic_session_id' => $this->session2026->id,
        'department_id' => $this->department->id,
        'program_id' => $this->program->id,
        'level' => '200',
        'title' => '2026/2027 200L Tuition',
        'category' => 'registration',
        'status' => 'published',
        'due_date' => now()->addMonth(),
        'created_by' => $creator->id,
    ]);
    InvoiceItem::create(['invoice_id' => $this->invoice2026Level200->id, 'item_name' => 'Tuition', 'amount' => 55000]);
});

test('100L student admitted in 2026 cannot see or receive 2025/2026 invoices, while 2025-admitted student can', function (): void {
    $student2026 = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program->id,
        'admission_year' => '2026',
        'entry_level' => 100,
    ]);

    $student2025 = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program->id,
        'admission_year' => '2025',
        'entry_level' => 100,
    ]);

    $service = app(StudentInvoiceService::class);

    // 2026 student: NOT eligible for 2025/2026 100L or 2025/2026 All-Levels; ONLY eligible for 2026/2027 100L
    expect($service->isEligible($student2026, $this->invoice2025Level100))->toBeFalse()
        ->and($service->isEligible($student2026, $this->invoice2025AllLevels))->toBeFalse()
        ->and($service->isEligible($student2026, $this->invoice2026Level200))->toBeFalse()
        ->and($service->isEligible($student2026, $this->invoice2026Level100))->toBeTrue()
        ->and($service->materializeInvoice($student2026, $this->invoice2025Level100))->toBeNull();

    $availableFor2026 = $service->getAvailableInvoices($student2026)->pluck('id')->all();
    expect($availableFor2026)->toBe([$this->invoice2026Level100->id]);

    // 2025 student: was 100L in 2025/2026 and is 200L in 2026/2027
    expect($service->isEligible($student2025, $this->invoice2025Level100))->toBeTrue()
        ->and($service->isEligible($student2025, $this->invoice2025AllLevels))->toBeTrue()
        ->and($service->isEligible($student2025, $this->invoice2026Level200))->toBeTrue()
        ->and($service->isEligible($student2025, $this->invoice2026Level100))->toBeFalse();

    $availableFor2025 = $service->getAvailableInvoices($student2025)->pluck('id')->all();
    expect($availableFor2025)->toEqualCanonicalizing([
        $this->invoice2025Level100->id,
        $this->invoice2025AllLevels->id,
        $this->invoice2026Level200->id,
    ]);

    // PaymentAccessService must not flag 2025/2026 required invoices for a 2026 student
    $accessService = app(PaymentAccessService::class);
    expect($accessService->getMissingInvoicesForRegistration($student2026, $this->session2025))->toBeEmpty()
        ->and($accessService->getMissingInvoicesForRegistration($student2025, $this->session2025)->pluck('id')->all())
        ->toBe([$this->invoice2025Level100->id]);
});

test('forceGenerate and student-invoices level filter exclude future-admitted and direct-entry students from past sessions', function (): void {
    $student2025 = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program->id,
        'admission_year' => '2025',
        'entry_level' => 100,
    ]);

    $student2026 = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program->id,
        'admission_year' => '2026',
        'entry_level' => 100,
    ]);

    $directEntry2026 = Student::factory()->create([
        'institution_id' => $this->institution->id,
        'program_id' => $this->program->id,
        'admission_year' => '2026',
        'entry_level' => 200,
    ]);

    $service = app(StudentInvoiceService::class);

    // Force generate 2025/2026 100L invoice -> ONLY student2025 gets generated
    $count100 = $service->forceGenerate($this->invoice2025Level100, '100');
    expect($count100)->toBe(1)
        ->and(StudentInvoice::where('invoice_id', $this->invoice2025Level100->id)->pluck('student_id')->all())
        ->toBe([$student2025->id]);

    // Force generate 2025/2026 All-Levels invoice -> ONLY student2025 gets generated
    $countAll = $service->forceGenerate($this->invoice2025AllLevels, 'all');
    expect($countAll)->toBe(1)
        ->and(StudentInvoice::where('invoice_id', $this->invoice2025AllLevels->id)->pluck('student_id')->all())
        ->toBe([$student2025->id]);

    // On students.show, staff sees only 2026/2027 100L invoice as available for student2026
    $adminRole = Role::where('role_name', 'Institutional Admin')->firstOrFail();
    $admin = User::factory()->create(['institution_id' => $this->institution->id]);
    $admin->roles()->sync([$adminRole->role_id]);

    Livewire::actingAs($admin)
        ->test('pages::cms.students.show', ['student' => $student2026])
        ->assertSee('2026/2027 100L Tuition')
        ->assertDontSee('2025/2026 100L Tuition')
        ->assertDontSee('2025/2026 General Levy');

    // On student-invoices.blade.php, filtering 2025/2026 invoice by level 100 shows student2025 and never directEntry2026
    Livewire::actingAs($admin)
        ->test('pages::cms.invoices.student-invoices', ['invoice' => $this->invoice2025Level100])
        ->set('levelFilter', '100')
        ->assertSee($student2025->matric_number)
        ->assertDontSee($student2026->matric_number)
        ->assertDontSee($directEntry2026->matric_number);
});
