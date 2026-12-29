<?php

use App\Models\Department;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

test('students index defaults status filter to active and allows switching to other statuses', function (): void {
    $institution = Institution::factory()->create();
    $department = Department::factory()->for($institution)->create();
    $program = Program::factory()->for($institution)->for($department)->create([
        'duration_years' => 3,
    ]);

    $activeStudent = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'entry_level' => 100,
        'admission_year' => '2026',
        'status' => 'active',
    ]);

    $graduatedStudent = Student::factory()->create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'entry_level' => 100,
        'admission_year' => '2026',
        'status' => 'graduated',
    ]);

    $user = User::factory()
        ->for($institution)
        ->withRole('Institutional Admin')
        ->create();

    Livewire::actingAs($user)
        ->test('pages::cms.students.index')
        ->assertSet('filterStatus', 'active')
        ->assertSee('Manage student records')
        ->assertDontSee($institution->name.' / Active')
        ->assertSee($activeStudent->matric_number, false)
        ->assertDontSee($graduatedStudent->matric_number, false)
        ->set('filterStatus', 'graduated')
        ->assertSee($graduatedStudent->matric_number, false)
        ->assertDontSee($activeStudent->matric_number, false)
        ->set('filterStatus', '')
        ->assertSee($activeStudent->matric_number, false)
        ->assertSee($graduatedStudent->matric_number, false);
});
