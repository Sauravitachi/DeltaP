<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private array $permissions = ['checklist:manage', 'deal:manage', 'deal_self:manage', 'client:manage', 'project:manage', 'assistant:use'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->permissions as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission, 'guard_name' => 'web'],
                ['label' => Str::headline(str_replace(':', ' ', $permission))]
            );
        }

        // Other roles are given access on the Roles page
        Role::where('name', 'Super Admin')->first()?->givePermissionTo($this->permissions);
    }

    public function down(): void
    {
        Permission::whereIn('name', $this->permissions)->get()->each->delete();
    }
};
