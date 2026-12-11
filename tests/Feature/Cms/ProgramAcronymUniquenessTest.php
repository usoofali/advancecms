<?php

use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('rejects duplicate acronym within the same institution', function (): void {
    $institution = Institution::factory()->create();
    $department = Department::factory()->for($institution)->create();
    $otherDepartment = Department::factory()->for($institution)->create();

    $user = User::factory()
        ->for($institution)
        ->withRole('Institutional Admin')
        ->create();

    Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $department->id,
        'acronym' => 'DUPE',
        'name' => 'Existing Program',
    ]);

    $this->actingAs($user);

    Livewire::test('pages::cms.programs.create')
        ->set('department_id', (string) $otherDepartment->id)
        ->set('name', 'Another Program')
        ->set('acronym', 'DUPE')
        ->set('duration_years', 4)
        ->set('award_type', 'degree')
        ->set('status', 'active')
        ->call('save')
        ->assertHasErrors(['acronym']);
});

it('allows the same acronym for programs in different institutions', function (): void {
    $institutionA = Institution::factory()->create();
    $institutionB = Institution::factory()->create();
    $departmentA = Department::factory()->for($institutionA)->create();
    $departmentB = Department::factory()->for($institutionB)->create();

    Program::factory()->create([
        'institution_id' => $institutionA->id,
        'department_id' => $departmentA->id,
        'acronym' => 'SAME',
        'name' => 'Program A',
    ]);

    $user = User::factory()->withRole('Super Admin')->create();

    $this->actingAs($user);

    Livewire::test('pages::cms.programs.create')
        ->set('institution_id', (string) $institutionB->id)
        ->set('department_id', (string) $departmentB->id)
        ->set('name', 'Program B')
        ->set('acronym', 'SAME')
        ->set('duration_years', 3)
        ->set('award_type', 'diploma')
        ->set('status', 'active')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('cms.programs.index', absolute: false));

    expect(Program::query()
        ->where('institution_id', $institutionB->id)
        ->where('acronym', 'SAME')
        ->exists())->toBeTrue();
});

it('allows identical name and acronym across different institutions and rejects duplicate name or lowercase acronym within the same institution', function (): void {
    $institutionA = Institution::factory()->create(['name' => 'Inst Alpha']);
    $institutionB = Institution::factory()->create(['name' => 'Inst Beta']);
    $departmentA = Department::factory()->for($institutionA)->create(['name' => 'Dept Alpha']);
    $departmentB = Department::factory()->for($institutionB)->create(['name' => 'Dept Beta']);

    $progA = Program::factory()->create([
        'institution_id' => $institutionA->id,
        'department_id' => $departmentA->id,
        'name' => 'SOS Program',
        'acronym' => 'SOS',
    ]);

    $superAdmin = User::factory()->withRole('Super Admin')->create(['institution_id' => null]);
    $this->actingAs($superAdmin);

    // Same institution, duplicate lowercase acronym and duplicate name -> rejected
    Livewire::test('pages::cms.programs.create')
        ->set('institution_id', (string) $institutionA->id)
        ->set('department_id', (string) $departmentA->id)
        ->set('name', 'sos program')
        ->set('acronym', 'sos')
        ->set('duration_years', 3)
        ->set('award_type', 'diploma')
        ->set('status', 'active')
        ->call('save')
        ->assertHasErrors(['name', 'acronym']);

    // Different institution, identical name and acronym -> accepted
    Livewire::test('pages::cms.programs.create')
        ->set('institution_id', (string) $institutionB->id)
        ->set('department_id', (string) $departmentB->id)
        ->set('name', 'SOS Program')
        ->set('acronym', 'SOS')
        ->set('duration_years', 3)
        ->set('award_type', 'diploma')
        ->set('status', 'active')
        ->call('save')
        ->assertHasNoErrors();

    $progB = Program::query()
        ->where('institution_id', $institutionB->id)
        ->where('acronym', 'SOS')
        ->first();

    expect($progB)->not->toBeNull()
        ->and($progB->name)->toBe('SOS Program');

    // Editing progB within Institution B rejects colliding with another program in Institution B, while keeping its own values succeeds
    $otherB = Program::factory()->create([
        'institution_id' => $institutionB->id,
        'department_id' => $departmentB->id,
        'name' => 'Other Beta',
        'acronym' => 'OBT',
    ]);

    Livewire::test('pages::cms.programs.edit', ['program' => $progB])
        ->set('name', 'other beta')
        ->set('acronym', 'obt')
        ->call('save')
        ->assertHasErrors(['name', 'acronym']);

    Livewire::test('pages::cms.programs.edit', ['program' => $progB])
        ->set('name', 'SOS Program')
        ->set('acronym', 'sos')
        ->call('save')
        ->assertHasNoErrors();

    expect($progB->fresh()->acronym)->toBe('SOS');
});

it('cascades departments and programs by selected institution for super admin on create, edit, and index', function (): void {
    $institutionA = Institution::factory()->create(['name' => 'Inst One']);
    $institutionB = Institution::factory()->create(['name' => 'Inst Two']);
    $departmentA = Department::factory()->for($institutionA)->create(['name' => 'Dept One']);
    $departmentB = Department::factory()->for($institutionB)->create(['name' => 'Dept Two']);

    $progA = Program::factory()->create([
        'institution_id' => $institutionA->id,
        'department_id' => $departmentA->id,
        'name' => 'Alpha Nursing',
        'acronym' => 'ANR',
    ]);
    $progB = Program::factory()->create([
        'institution_id' => $institutionB->id,
        'department_id' => $departmentB->id,
        'name' => 'Beta Pharmacy',
        'acronym' => 'BPH',
    ]);

    $superAdmin = User::factory()->withRole('Super Admin')->create(['institution_id' => null]);
    $this->actingAs($superAdmin);

    // Create page cascade + cross-institution department validation
    $createComponent = Livewire::test('pages::cms.programs.create');
    expect($createComponent->viewData('departments'))->toBeEmpty();

    $createComponent->set('institution_id', (string) $institutionA->id);
    expect($createComponent->viewData('departments')->pluck('id')->all())->toBe([$departmentA->id])
        ->and($createComponent->viewData('existingPrograms')->pluck('id')->all())->toBe([$progA->id]);

    $createComponent->set('department_id', (string) $departmentA->id)
        ->set('institution_id', (string) $institutionB->id)
        ->assertSet('department_id', '');

    expect($createComponent->viewData('departments')->pluck('id')->all())->toBe([$departmentB->id])
        ->and($createComponent->viewData('existingPrograms')->pluck('id')->all())->toBe([$progB->id]);

    // Submitting a department from Inst A with Inst B selected fails validation
    $createComponent->set('department_id', (string) $departmentA->id)
        ->set('name', 'Invalid Cross Dept')
        ->set('acronym', 'ICD')
        ->call('save')
        ->assertHasErrors(['department_id']);

    // Edit page cascade
    $editComponent = Livewire::test('pages::cms.programs.edit', ['program' => $progA])
        ->set('institution_id', (string) $institutionB->id)
        ->assertSet('department_id', '');

    expect($editComponent->viewData('departments')->pluck('id')->all())->toBe([$departmentB->id])
        ->and($editComponent->viewData('existingPrograms')->pluck('id')->all())->toBe([$progB->id]);

    // Index page institution filter & grouped search
    $indexComponent = Livewire::test('pages::cms.programs.index')
        ->set('institutionId', (string) $institutionA->id);

    expect($indexComponent->viewData('programs')->pluck('id')->all())->toBe([$progA->id]);

    $indexComponent->set('institutionId', (string) $institutionB->id)
        ->set('search', 'ANR');
    expect($indexComponent->viewData('programs')->pluck('id')->all())->toBeEmpty();
});
