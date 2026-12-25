<?php

use App\Livewire\Cms\Dashboards\StaffDashboard;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

test('non-HOD staff dashboard displays greeting, date, and role name without Unassigned', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 25, 14, 30, 0));

    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create();
    $lecturerRole = Role::where('role_name', 'Lecturer')->firstOrFail();

    $staff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'role_id' => $lecturerRole->role_id,
        'email' => 'regular.staff@example.com',
    ]);

    $user = User::where('email', 'regular.staff@example.com')->firstOrFail();

    Livewire::actingAs($user)
        ->test(StaffDashboard::class)
        ->assertSee('Good afternoon, '.$user->name)
        ->assertSee('Friday, 25 December 2026')
        ->assertSee($staff->staff_number)
        ->assertSee('Lecturer')
        ->assertDontSee('Unassigned');

    Carbon::setTestNow();
});

test('HOD staff dashboard displays assigned department names alongside role and greeting', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 25, 9, 0, 0));

    $this->seed(RbacSeeder::class);

    $institution = Institution::factory()->create();
    $lecturerRole = Role::where('role_name', 'Lecturer')->firstOrFail();

    $staff = Staff::factory()->create([
        'institution_id' => $institution->id,
        'role_id' => $lecturerRole->role_id,
        'email' => 'hod.staff@example.com',
    ]);

    Department::factory()->create([
        'institution_id' => $institution->id,
        'hod_id' => $staff->id,
        'name' => 'Community Health',
    ]);

    $user = User::where('email', 'hod.staff@example.com')->firstOrFail();

    Livewire::actingAs($user)
        ->test(StaffDashboard::class)
        ->assertSee('Good morning, '.$user->name)
        ->assertSee('Friday, 25 December 2026')
        ->assertSee($staff->staff_number)
        ->assertSee('Lecturer')
        ->assertSee('Community Health')
        ->assertDontSee('Unassigned');

    Carbon::setTestNow();
});
