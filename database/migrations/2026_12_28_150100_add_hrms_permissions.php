<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private array $permissions = ['company:manage', 'hr_setup:manage', 'hr_employee:manage', 'hr_attendance:manage', 'hr_leave:manage'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Other roles are given HR access on the Roles page
        Role::where('name', 'Super Admin')->first()?->givePermissionTo($this->permissions);
    }

    public function down(): void
    {
        Permission::whereIn('name', $this->permissions)->get()->each->delete();
    }
};
