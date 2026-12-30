<?php

namespace Database\Seeders;

use App\Constants\Permission as PermissionConstant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds every permission the app checks. Safe to run again: existing
 * permissions, and the roles that hold them, are left as they are.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionConstant::array() as $name) {
            Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['label' => Str::headline(str_replace(':', ' ', $name))]
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
