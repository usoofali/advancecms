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
            'applications.delete' => 'Delete eligible admission applications (abandoned, rejected, or enrolled)',
            'admission_pins.delete' => 'Delete unused general admission PIN batches',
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
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        Permission::whereIn('permission_name', ['applications.delete', 'admission_pins.delete'])->delete();
    }
};
