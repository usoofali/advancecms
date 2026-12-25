<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $newPermissions = [
            'applications.change_program' => "Change an applicant's selected program before enrollment",
            'admission_pins.view' => 'View and search general admission PIN batches and redemption status',
            'admission_pins.create' => 'Generate new batches of general admission PINs',
            'admission_pins.print' => 'Print general admission PIN cards and batch sheets',
            'admission_pins.void' => 'Void unused general admission PINs or batches',
        ];

        $permissionIds = [];
        foreach ($newPermissions as $name => $description) {
            $permission = Permission::updateOrCreate(
                ['permission_name' => $name],
                ['description' => $description]
            );
            $permissionIds[] = $permission->permission_id;
        }

        foreach (['Super Admin', 'Institutional Admin', 'Admission Officer'] as $roleName) {
            if ($role = Role::firstWhere('role_name', $roleName)) {
                $role->permissions()->syncWithoutDetaching($permissionIds);
            }
        }

        $applicationsViewPermission = Permission::firstWhere('permission_name', 'applications.view');
        if ($applicationsViewPermission && ($accountantRole = Role::firstWhere('role_name', 'Accountant'))) {
            $accountantRole->permissions()->syncWithoutDetaching([$applicationsViewPermission->permission_id]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $names = [
            'applications.change_program',
            'admission_pins.view',
            'admission_pins.create',
            'admission_pins.print',
            'admission_pins.void',
        ];

        Permission::whereIn('permission_name', $names)->delete();
    }
};
