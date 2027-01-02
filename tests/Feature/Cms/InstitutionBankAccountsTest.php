<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Institution;
use App\Models\InstitutionBankAccount;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

test('authorized finance roles can manage bank accounts while unauthorized roles are forbidden', function (): void {
    $institution = Institution::factory()->create(['name' => 'Alpha College']);

    $admin = User::factory()->create(['institution_id' => $institution->id]);
    $admin->roles()->sync([Role::where('role_name', 'Institutional Admin')->firstOrFail()->role_id]);

    $accountant = User::factory()->create(['institution_id' => $institution->id]);
    $accountant->roles()->sync([Role::where('role_name', 'Accountant')->firstOrFail()->role_id]);

    $lecturer = User::factory()->create(['institution_id' => $institution->id]);
    $lecturer->roles()->sync([Role::where('role_name', 'Lecturer')->firstOrFail()->role_id]);

    $this->actingAs($lecturer)->get(route('cms.invoices.bank-accounts'))->assertForbidden();
    $this->actingAs($admin)->get(route('cms.invoices.bank-accounts'))->assertOk();
    $this->actingAs($accountant)->get(route('cms.invoices.bank-accounts'))->assertOk();

    // Create two accounts and confirm default exclusivity
    Livewire::actingAs($accountant)
        ->test('pages::cms.invoices.bank-accounts')
        ->call('openCreateModal')
        ->set('label', 'Tuition Account')
        ->set('bank_name', 'Zenith Bank')
        ->set('account_name', 'Alpha College Tuition')
        ->set('account_number', '1012345678')
        ->set('is_default', true)
        ->call('save')
        ->assertHasNoErrors();

    $firstAccount = InstitutionBankAccount::firstOrFail();
    expect($firstAccount->is_default)->toBeTrue();
    expect((int) $firstAccount->institution_id)->toBe($institution->id);

    Livewire::actingAs($accountant)
        ->test('pages::cms.invoices.bank-accounts')
        ->call('openCreateModal')
        ->set('label', 'Exam Account')
        ->set('bank_name', 'Access Bank')
        ->set('account_name', 'Alpha College Exams')
        ->set('account_number', '2098765432')
        ->set('is_default', true)
        ->call('save')
        ->assertHasNoErrors();

    $firstAccount->refresh();
    $secondAccount = InstitutionBankAccount::where('account_number', '2098765432')->firstOrFail();

    expect($firstAccount->is_default)->toBeFalse();
    expect($secondAccount->is_default)->toBeTrue();
});

test('invoice creation auto-selects default bank account, prevents cross-institution selection, and resolves on prints', function (): void {
    $institutionA = Institution::factory()->create(['name' => 'Alpha College', 'acronym' => 'AC']);
    $institutionB = Institution::factory()->create(['name' => 'Beta College', 'acronym' => 'BC']);
    $department = Department::factory()->for($institutionA)->create(['name' => 'Community Health']);
    $program = Program::factory()->for($institutionA)->for($department)->create();
    $session = AcademicSession::factory()->create(['name' => '2025/2026', 'status' => 'active']);

    $defaultAccount = InstitutionBankAccount::factory()->create([
        'institution_id' => $institutionA->id,
        'label' => 'Main Tuition',
        'bank_name' => 'Zenith Bank',
        'account_name' => 'Alpha College Fees',
        'account_number' => '1122334455',
        'is_default' => true,
        'is_active' => true,
    ]);

    $otherInstitutionAccount = InstitutionBankAccount::factory()->create([
        'institution_id' => $institutionB->id,
        'bank_name' => 'UBA',
        'account_name' => 'Beta College Fees',
        'account_number' => '9988776655',
        'is_default' => true,
        'is_active' => true,
    ]);

    $admin = User::factory()->create(['institution_id' => $institutionA->id]);
    $admin->roles()->sync([Role::where('role_name', 'Institutional Admin')->firstOrFail()->role_id]);

    // 1. Default account is pre-selected; selecting another institution's account fails validation
    Livewire::actingAs($admin)
        ->test('pages::cms.invoices.invoice-create')
        ->assertSet('institution_bank_account_id', $defaultAccount->id)
        ->set('title', '100L Registration Fee')
        ->set('academic_session_id', $session->id)
        ->set('department_id', $department->id)
        ->set('category', Invoice::CATEGORY_REGISTRATION)
        ->set('due_date', now()->addMonth()->format('Y-m-d'))
        ->set('items', [['item_name' => 'Tuition', 'amount' => 50000]])
        ->set('institution_bank_account_id', $otherInstitutionAccount->id)
        ->call('save', 'published')
        ->assertHasErrors(['institution_bank_account_id'])
        ->set('institution_bank_account_id', $defaultAccount->id)
        ->call('save', 'published')
        ->assertHasNoErrors();

    $invoice = Invoice::where('title', '100L Registration Fee')->firstOrFail();
    expect((int) $invoice->institution_bank_account_id)->toBe($defaultAccount->id);
    expect($invoice->bank_name)->toBe('Zenith Bank');
    expect($invoice->account_name)->toBe('Alpha College Fees');
    expect($invoice->account_number)->toBe('1122334455');

    // 2. Live update on the bank account reflects on print-invoice and print-receipt
    $defaultAccount->update([
        'bank_name' => 'Zenith Bank PLC',
        'account_name' => 'Alpha College Main Fees',
    ]);

    Student::$suppressEnrollmentNotification = true;

    try {
        $student = Student::factory()->create([
            'institution_id' => $institutionA->id,
            'program_id' => $program->id,
            'admission_year' => '2025',
            'entry_level' => 100,
            'status' => 'active',
            'email' => 'payer@example.com',
        ]);
    } finally {
        Student::$suppressEnrollmentNotification = false;
    }

    $studentInvoice = StudentInvoice::create([
        'institution_id' => $institutionA->id,
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 50000,
        'amount_paid' => 50000,
        'balance' => 0,
        'status' => 'paid',
    ]);

    $payment = Payment::create([
        'institution_id' => $institutionA->id,
        'student_invoice_id' => $studentInvoice->id,
        'amount_paid' => 50000,
        'payment_method' => 'bank_transfer',
        'payment_type' => 'manual',
        'reference' => 'REF-BANK-001',
        'status' => 'success',
        'paid_at' => now(),
    ]);

    $receipt = Receipt::create([
        'institution_id' => $institutionA->id,
        'payment_id' => $payment->id,
        'receipt_number' => 'REC-BANK-001',
        'issued_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('cms.invoices.print', $studentInvoice))
        ->assertOk()
        ->assertSee('Zenith Bank PLC')
        ->assertSee('Alpha College Main Fees')
        ->assertSee('1122334455');

    $this->actingAs($admin)
        ->get(route('cms.invoices.receipt.print', $receipt))
        ->assertOk()
        ->assertSee('Zenith Bank PLC')
        ->assertSee('Alpha College Main Fees')
        ->assertSee('1122334455');

    // 3. Deleting the bank account keeps historical invoice/receipt working via snapshotted columns
    $defaultAccount->delete();
    $invoice->refresh();

    expect($invoice->institution_bank_account_id)->toBeNull();
    expect($invoice->resolvedBankName())->toBe('Zenith Bank');
    expect($invoice->resolvedAccountName())->toBe('Alpha College Fees');
    expect($invoice->resolvedAccountNumber())->toBe('1122334455');

    $this->actingAs($admin)
        ->get(route('cms.invoices.print', $studentInvoice))
        ->assertOk()
        ->assertSee('Zenith Bank')
        ->assertSee('1122334455');
});
