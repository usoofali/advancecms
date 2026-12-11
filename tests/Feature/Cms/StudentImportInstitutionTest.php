<?php

use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
});

it('rejects a program acronym belonging only to another institution instead of importing into that institution', function (): void {
    $institutionA = Institution::factory()->create(['name' => 'Alpha College', 'acronym' => 'ALPHA']);
    $institutionB = Institution::factory()->create(['name' => 'Beta College', 'acronym' => 'BETA']);

    $departmentB = Department::factory()->for($institutionB)->create();
    Program::factory()->create([
        'institution_id' => $institutionB->id,
        'department_id' => $departmentB->id,
        'acronym' => 'HIMT',
        'name' => 'Health Information Technology',
    ]);

    $superAdmin = User::factory()->withRole('Super Admin')->create(['institution_id' => null]);

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email',
        'Jane,Doe,female,HIMT,2026,100,jane.doe@example.com',
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($superAdmin);

    $component = Livewire::test('pages::cms.students.index')
        ->set('filterInstitution', (string) $institutionA->id)
        ->call('openImportModal')
        ->assertSet('importInstitutionId', $institutionA->id)
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 0)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error');

    expect($component->get('importFailures'))
        ->toHaveCount(1)
        ->and($component->get('importFailures')[0])
        ->toContain("Program with acronym 'HIMT' does not exist in Alpha College (it belongs to another institution).");

    expect(Student::query()->count())->toBe(0);
});

it('imports valid rows for the selected target institution and warns on rows with acronyms from another institution', function (): void {
    $institutionA = Institution::factory()->create(['name' => 'Alpha College', 'acronym' => 'ALPHA']);
    $institutionB = Institution::factory()->create(['name' => 'Beta College', 'acronym' => 'BETA']);

    $departmentA = Department::factory()->for($institutionA)->create();
    $departmentB = Department::factory()->for($institutionB)->create();

    $programA = Program::factory()->create([
        'institution_id' => $institutionA->id,
        'department_id' => $departmentA->id,
        'acronym' => 'CHEW',
        'name' => 'Community Health',
    ]);

    Program::factory()->create([
        'institution_id' => $institutionB->id,
        'department_id' => $departmentB->id,
        'acronym' => 'HIMT',
        'name' => 'Health Information Technology',
    ]);

    $superAdmin = User::factory()->withRole('Super Admin')->create(['institution_id' => null]);

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email',
        'John,Okoro,male,chew,2026,100,john.okoro@example.com',
        'Mary,Bello,female,HIMT,2026,100,mary.bello@example.com',
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($superAdmin);

    $component = Livewire::test('pages::cms.students.index')
        ->set('filterInstitution', (string) $institutionB->id)
        ->call('openImportModal')
        ->assertSet('importInstitutionId', $institutionB->id)
        ->set('importInstitutionId', $institutionA->id)
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 1)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'warning');

    expect($component->get('importFailures'))
        ->toHaveCount(1)
        ->and($component->get('importFailures')[0])
        ->toContain("Program with acronym 'HIMT' does not exist in Alpha College (it belongs to another institution).");

    $importedStudent = Student::query()->first();

    expect($importedStudent)->not->toBeNull()
        ->and($importedStudent->institution_id)->toBe($institutionA->id)
        ->and($importedStudent->program_id)->toBe($programA->id)
        ->and(Student::query()->where('institution_id', $institutionB->id)->count())->toBe(0);
});

it('requires super admin to choose a target institution before importing', function (): void {
    $superAdmin = User::factory()->withRole('Super Admin')->create(['institution_id' => null]);

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email',
        'Jane,Doe,female,CHEW,2026,100,jane.doe@example.com',
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($superAdmin);

    Livewire::test('pages::cms.students.index')
        ->call('openImportModal')
        ->assertSet('importInstitutionId', null)
        ->set('importFile', $file)
        ->call('import')
        ->assertHasErrors(['importInstitutionId'])
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error');

    expect(Student::query()->count())->toBe(0);
});

it('locks non-super-admin users to their own institution even if importInstitutionId is tampered with', function (): void {
    $institutionA = Institution::factory()->create(['name' => 'Alpha College', 'acronym' => 'ALPHA']);
    $institutionB = Institution::factory()->create(['name' => 'Beta College', 'acronym' => 'BETA']);

    $departmentB = Department::factory()->for($institutionB)->create();
    Program::factory()->create([
        'institution_id' => $institutionB->id,
        'department_id' => $departmentB->id,
        'acronym' => 'HIMT',
        'name' => 'Health Information Technology',
    ]);

    $institutionalAdmin = User::factory()
        ->for($institutionA)
        ->withRole('Institutional Admin')
        ->create();

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email',
        'Jane,Doe,female,HIMT,2026,100,jane.doe@example.com',
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($institutionalAdmin);

    $component = Livewire::test('pages::cms.students.index')
        ->set('importInstitutionId', $institutionB->id)
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 0)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'error');

    expect($component->get('importFailures'))
        ->toHaveCount(1)
        ->and($component->get('importFailures')[0])
        ->toContain("Program with acronym 'HIMT' does not exist in Alpha College (it belongs to another institution).");

    expect(Student::query()->where('institution_id', $institutionB->id)->count())->toBe(0);
});

it('displays direct student and program institution even if the parent department points to another institution', function (): void {
    $institutionA = Institution::factory()->create(['name' => 'Alpha College', 'acronym' => 'ACHSTB']);
    $institutionB = Institution::factory()->create(['name' => 'Beta College', 'acronym' => 'ACHSTZ']);

    $mismatchedDepartment = Department::factory()->for($institutionB)->create(['name' => 'Community Health']);
    $programA = Program::factory()->create([
        'institution_id' => $institutionA->id,
        'department_id' => $mismatchedDepartment->id,
        'acronym' => 'CHEW',
        'name' => 'Community Health Extension',
    ]);

    Program::factory()->create([
        'institution_id' => $institutionB->id,
        'department_id' => $mismatchedDepartment->id,
        'acronym' => 'CHEW',
        'name' => 'Community Health Extension Beta',
    ]);

    $superAdmin = User::factory()->withRole('Super Admin')->create(['institution_id' => null]);

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email',
        'Amina,Salisu,female,CHEW,2026,100,amina.salisu@example.com',
    ]);

    $file = UploadedFile::fake()->createWithContent('223.csv', $csv);

    $this->actingAs($superAdmin);

    Livewire::test('pages::cms.students.index')
        ->call('openImportModal')
        ->set('importInstitutionId', $institutionA->id)
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 1)
        ->assertSeeText('ACHSTB')
        ->assertDontSeeText('ACHSTZ');

    $student = Student::query()->first();

    expect($student)->not->toBeNull()
        ->and($student->institution_id)->toBe($institutionA->id)
        ->and($student->program_id)->toBe($programA->id);

    $programsComponent = Livewire::test('pages::cms.programs.index')
        ->set('institutionId', (string) $institutionA->id)
        ->assertSeeText('Community Health Extension')
        ->assertDontSeeText('Community Health Extension Beta');

    expect($programsComponent->html())
        ->toContain('<div class="text-xs text-zinc-500 mt-0.5">Alpha College</div>')
        ->not->toContain('<div class="text-xs text-zinc-500 mt-0.5">Beta College</div>');
});

it('prevents reassigning a department to another institution when it has programs belonging to a different institution', function (): void {
    $institutionA = Institution::factory()->create(['name' => 'Alpha College']);
    $institutionB = Institution::factory()->create(['name' => 'Beta College']);

    $department = Department::factory()->for($institutionA)->create(['name' => 'Community Health']);
    Program::factory()->create([
        'institution_id' => $institutionA->id,
        'department_id' => $department->id,
        'acronym' => 'CHEW',
        'name' => 'Community Health Extension',
    ]);

    $superAdmin = User::factory()->withRole('Super Admin')->create(['institution_id' => null]);

    $this->actingAs($superAdmin);

    Livewire::test('pages::cms.departments.edit', ['department' => $department])
        ->set('institution_id', $institutionB->id)
        ->call('save')
        ->assertHasErrors(['institution_id']);

    expect($department->fresh()->institution_id)->toBe($institutionA->id);
});
