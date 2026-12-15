<?php

use App\Models\Institution;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
});

function createAdminForModulesTest(): User
{
    $admin = User::factory()->create(['institution_id' => null]);
    $admin->roles()->sync([Role::where('role_name', 'Super Admin')->value('role_id')]);

    return $admin;
}

it('shows all core and optional sidebar groups by default', function (): void {
    $admin = createAdminForModulesTest();

    $response = $this->actingAs($admin)->get(route('dashboard'));

    $response->assertSuccessful()
        ->assertSeeInOrder([
            'Administration',
            'Admissions',
            'Academics',
            'Courses',
            'Timetables',
            'Placements',
            'Academic Projects',
            'CBT Exams',
            'Online C.A',
            'Results',
            'Finance',
            'Attendance',
            'Inventory',
            'Payroll',
            'Booklets',
        ]);
});

it('hides optional sidebar groups and aborts module routes with 404 when disabled', function (
    string $configKey,
    string $sidebarHeading,
    string $routeName
): void {
    $admin = createAdminForModulesTest();

    config()->set("modules.{$configKey}", true);
    $this->actingAs($admin)->get(route($routeName))->assertSuccessful();

    config()->set("modules.{$configKey}", false);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertSee('Administration')
        ->assertSee('Admissions')
        ->assertSee('Academics')
        ->assertSee('Courses')
        ->assertSee('Timetables')
        ->assertSee('Online C.A')
        ->assertSee('Results')
        ->assertSee('Finance')
        ->assertDontSee($sidebarHeading);

    $this->actingAs($admin)
        ->get(route($routeName))
        ->assertNotFound();
})->with([
    'placements' => ['placements', 'Manage Placements', 'cms.placements.index'],
    'academic projects' => ['academic_projects', 'Academic Projects', 'cms.projects.index'],
    'cbt exams' => ['cbt_exams', 'CBT Exams', 'cms.cbt.exams'],
    'attendance' => ['attendance', 'Manage Staff Attendance', 'cms.attendance.manage'],
    'inventory' => ['inventory', 'Inventory', 'cms.inventory.index'],
    'payroll' => ['payroll', 'Payroll', 'cms.payroll.index'],
    'booklets' => ['booklets', 'Generate Booklets', 'cms.booklets.index'],
]);

it('hides student portal links for disabled placements, academic projects, and attendance modules', function (): void {
    $institution = Institution::factory()->create();
    $studentUser = User::factory()->for($institution)->create(['email' => 'student.mod@example.com']);
    $studentUser->roles()->sync([Role::where('role_name', 'Student')->value('role_id')]);

    Student::factory()->create([
        'institution_id' => $institution->id,
        'email' => 'student.mod@example.com',
    ]);

    config()->set('modules.placements', false);
    config()->set('modules.academic_projects', false);
    config()->set('modules.attendance', false);

    $this->actingAs($studentUser)
        ->get(route('dashboard'))
        ->assertSuccessful()
        ->assertDontSee('My Placements')
        ->assertDontSee('My Academic Project')
        ->assertDontSee('My Attendance')
        ->assertSee('My Courses')
        ->assertSee('My Timetable')
        ->assertSee('My C.A Tests');
});

it('defaults every optional module in config/modules.php to false when omitted or unset in env', function (): void {
    $unsetEnv = array_fill_keys([
        'MODULE_PLACEMENTS',
        'MODULE_ACADEMIC_PROJECTS',
        'MODULE_CBT_EXAMS',
        'MODULE_ATTENDANCE',
        'MODULE_INVENTORY',
        'MODULE_PAYROLL',
        'MODULE_BOOKLETS',
    ], false);

    $process = new Process(
        [PHP_BINARY, '-r', 'require "vendor/autoload.php"; echo json_encode(require "config/modules.php");'],
        base_path(),
        $unsetEnv
    );
    $process->mustRun();

    expect(json_decode($process->getOutput(), true))->toBe([
        'placements' => false,
        'academic_projects' => false,
        'cbt_exams' => false,
        'attendance' => false,
        'inventory' => false,
        'payroll' => false,
        'booklets' => false,
    ]);

    $onlyBookletsEnv = array_merge($unsetEnv, ['MODULE_BOOKLETS' => 'true']);
    $bookletsProcess = new Process(
        [PHP_BINARY, '-r', 'require "vendor/autoload.php"; echo json_encode(require "config/modules.php");'],
        base_path(),
        $onlyBookletsEnv
    );
    $bookletsProcess->mustRun();

    expect(json_decode($bookletsProcess->getOutput(), true))->toBe([
        'placements' => false,
        'academic_projects' => false,
        'cbt_exams' => false,
        'attendance' => false,
        'inventory' => false,
        'payroll' => false,
        'booklets' => true,
    ]);
});
