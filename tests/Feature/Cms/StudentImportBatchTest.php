<?php

use App\Models\AcademicSession;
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

function setupImportFixtures(): array
{
    $institution = Institution::factory()->create(['name' => 'Advance College', 'acronym' => 'ADV']);
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'acronym' => 'CSC',
        'name' => 'Computer Science',
    ]);
    $admin = User::factory()
        ->for($institution)
        ->withRole('Institutional Admin')
        ->create();

    return [$institution, $program, $admin];
}

it('infers batch A and batch B from matric numbers for a batched session', function (): void {
    [, , $admin] = setupImportFixtures();

    AcademicSession::create([
        'name' => '2025/2026',
        'status' => 'active',
        'has_batches' => true,
        'batches' => ['A', 'B'],
    ]);

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email,matric_number',
        'Amina,Bello,female,CSC,2025,100,amina@example.com,ADV/CSC/2025/001',
        'Musa,Ali,male,CSC,2025,100,musa@example.com,ADV/CSC/2025/001/B',
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($admin);

    Livewire::test('pages::cms.students.index')
        ->call('openImportModal')
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 2)
        ->assertSet('importFailures', []);

    $studentA = Student::where('email', 'amina@example.com')->first();
    $studentB = Student::where('email', 'musa@example.com')->first();

    expect($studentA)->not->toBeNull()
        ->and($studentA->batch)->toBe('A')
        ->and($studentA->matric_number)->toBe('ADV/CSC/2025/001');

    expect($studentB)->not->toBeNull()
        ->and($studentB->batch)->toBe('B')
        ->and($studentB->matric_number)->toBe('ADV/CSC/2025/001/B');
});

it('auto-generates batch-aware matric numbers when matric_number is blank and valid batch column is supplied', function (): void {
    [, , $admin] = setupImportFixtures();

    AcademicSession::create([
        'name' => '2025/2026',
        'status' => 'active',
        'has_batches' => true,
        'batches' => ['A', 'B'],
    ]);

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email,matric_number,batch',
        'Amina,Bello,female,CSC,2025,100,amina@example.com,,A',
        'Musa,Ali,male,CSC,2025,100,musa@example.com,,b',
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($admin);

    Livewire::test('pages::cms.students.index')
        ->call('openImportModal')
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 2)
        ->assertSet('importFailures', []);

    $studentA = Student::where('email', 'amina@example.com')->first();
    $studentB = Student::where('email', 'musa@example.com')->first();

    expect($studentA)->not->toBeNull()
        ->and($studentA->batch)->toBe('A')
        ->and($studentA->matric_number)->toBe('ADV/CSC/2025/001');

    expect($studentB)->not->toBeNull()
        ->and($studentB->batch)->toBe('B')
        ->and($studentB->matric_number)->toBe('ADV/CSC/2025/001/B');
});

it('rejects invalid batch scenarios on a batched session', function (string $matricNumber, string $batch, string $expectedError): void {
    [, , $admin] = setupImportFixtures();

    AcademicSession::create([
        'name' => '2025/2026',
        'status' => 'active',
        'has_batches' => true,
        'batches' => ['A', 'B'],
    ]);

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email,matric_number,batch',
        "Musa,Ali,male,CSC,2025,100,musa@example.com,{$matricNumber},{$batch}",
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($admin);

    $component = Livewire::test('pages::cms.students.index')
        ->call('openImportModal')
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 0);

    expect($component->get('importFailures'))
        ->toHaveCount(1)
        ->and($component->get('importFailures')[0])
        ->toContain($expectedError);

    expect(Student::query()->count())->toBe(0);
})->with([
    'both matric_number and batch blank' => ['', '', 'uses multiple batches (A, B)'],
    'explicit /A suffix on matric_number' => ['ADV/CSC/2025/001/A', '', "cannot end with '/A'"],
    'unsupported /C suffix on matric_number' => ['ADV/CSC/2025/001/C', '', "Batch 'C' from matric number"],
    'unsupported batch column value' => ['', 'C', "Batch 'C' is not valid for session 2025/2026"],
    'batch B column with no matric suffix' => ['ADV/CSC/2025/001', 'B', "does not match Batch 'B'"],
    'batch A column with /B matric suffix' => ['ADV/CSC/2025/001/B', 'A', "does not match Batch 'A'"],
]);

it('accepts matching matric_number suffix and batch column on a batched session', function (): void {
    [, , $admin] = setupImportFixtures();

    AcademicSession::create([
        'name' => '2025/2026',
        'status' => 'active',
        'has_batches' => true,
        'batches' => ['A', 'B'],
    ]);

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email,matric_number,batch',
        'Amina,Bello,female,CSC,2025,100,amina@example.com,ADV/CSC/2025/001,A',
        'Musa,Ali,male,CSC,2025,100,musa@example.com,ADV/CSC/2025/001/B,B',
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($admin);

    Livewire::test('pages::cms.students.index')
        ->call('openImportModal')
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 2)
        ->assertSet('importFailures', []);

    expect(Student::where('email', 'amina@example.com')->first()?->batch)->toBe('A');
    expect(Student::where('email', 'musa@example.com')->first()?->batch)->toBe('B');
});

it('enforces null batch and rejects batch suffixes or batch columns on non-batched sessions', function (): void {
    [, , $admin] = setupImportFixtures();

    AcademicSession::create([
        'name' => '2024/2025',
        'status' => 'closed',
        'has_batches' => false,
    ]);

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email,matric_number,batch',
        'Valid,One,male,CSC,2024,100,valid1@example.com,,',
        'Valid,Two,female,CSC,2024,100,valid2@example.com,ADV/CSC/2024/009,',
        'Bad,Suffix,male,CSC,2024,100,badsuffix@example.com,ADV/CSC/2024/002/B,',
        'Bad,Column,female,CSC,2024,100,badcol@example.com,,B',
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($admin);

    $component = Livewire::test('pages::cms.students.index')
        ->call('openImportModal')
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 2);

    expect($component->get('importFailures'))->toHaveCount(2);
    expect($component->get('importFailures')[0])->toContain('does not have batches enabled');
    expect($component->get('importFailures')[1])->toContain('does not have batches enabled');

    expect(Student::where('email', 'valid1@example.com')->first()?->batch)->toBeNull();
    expect(Student::where('email', 'valid2@example.com')->first()?->batch)->toBeNull();
    expect(Student::where('email', 'badsuffix@example.com')->exists())->toBeFalse();
    expect(Student::where('email', 'badcol@example.com')->exists())->toBeFalse();
});

it('infers batch from suffix or column for historical years without an academic session and rejects invalid /A or mismatches', function (): void {
    [, , $admin] = setupImportFixtures();

    $csv = implode("\n", [
        'first_name,last_name,gender,program_acronym,admission_year,entry_level,email,matric_number,batch',
        'Hist,BatchB,male,CSC,2020,100,histb@example.com,ADV/CSC/2020/001/B,',
        'Hist,Plain,female,CSC,2020,100,histplain@example.com,ADV/CSC/2020/001,',
        'Hist,Auto,male,CSC,2020,100,histauto@example.com,,',
        'Hist,BadA,female,CSC,2020,100,histbada@example.com,ADV/CSC/2020/002/A,',
        'Hist,Mismatch,male,CSC,2020,100,histmismatch@example.com,ADV/CSC/2020/003,B',
    ]);

    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    $this->actingAs($admin);

    $component = Livewire::test('pages::cms.students.index')
        ->call('openImportModal')
        ->set('importFile', $file)
        ->call('import')
        ->assertSet('importedCount', 3);

    expect($component->get('importFailures'))->toHaveCount(2);
    expect($component->get('importFailures')[0])->toContain("cannot end with '/A'");
    expect($component->get('importFailures')[1])->toContain("does not match Batch 'B'");

    expect(Student::where('email', 'histb@example.com')->first()?->batch)->toBe('B');
    expect(Student::where('email', 'histplain@example.com')->first()?->batch)->toBeNull();
    expect(Student::where('email', 'histauto@example.com')->first()?->batch)->toBeNull();
});
