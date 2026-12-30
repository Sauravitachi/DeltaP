<?php

namespace Database\Seeders;

use App\Constants\Permission as P;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds the roles and their starting permissions. Safe to run again: Super Admin
 * always gets everything, other roles are only filled while they are empty.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PermissionSeeder::class);

        foreach ($this->roles() as $name => $permissions) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);

            if ($role->permissions()->doesntExist()) {
                $role->syncPermissions(array_map(
                    fn (P $permission) => $permission->value,
                    [P::ADMIN_PANEL, P::NOTIFICATION_LIST_SELF, ...$permissions]
                ));
            }
        }

        $superAdmin = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $superAdmin->syncPermissions(Permission::where('guard_name', 'web')->get());
        $superAdmin->update([
            'is_admin' => true,
            'user_creatable_roles' => Role::pluck('id')->all(),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return array<string, list<P>>
     */
    private function roles(): array
    {
        return [
            'Admin' => [
                P::USER_LIST, P::USER_CREATE, P::USER_UPDATE,
                P::ROLE_LIST, P::ROLE_CREATE, P::ROLE_UPDATE,
                P::SCAM_LIST, P::SCAM_UPDATE,
                P::SALES_MANAGEMENT, P::DRAFTING_MANAGEMENT, P::SERVICE_MANAGEMENT,
                P::REPORT_USER_SCAM_STATUS, P::REPORT_SCAM_STATUS_TRANSITION,
                P::STATE_LIST, P::STATE_CREATE, P::STATE_UPDATE, P::STATE_DELETE,
                P::LAWYER_LIST, P::LAWYER_CREATE, P::LAWYER_UPDATE, P::LAWYER_DELETE,
                P::SPECIALIZATION_LIST, P::SPECIALIZATION_CREATE, P::SPECIALIZATION_UPDATE, P::SPECIALIZATION_DELETE,
            ],
            'Manager' => [
                P::USER_LIST, P::SCAM_LIST,
                P::SALES_MANAGEMENT, P::DRAFTING_MANAGEMENT, P::SERVICE_MANAGEMENT,
                P::REPORT_USER_SCAM_STATUS, P::REPORT_SCAM_STATUS_TRANSITION,
            ],
            'Team Leader - TL' => [
                P::SCAM_LIST,
                P::SALES_MANAGEMENT, P::DRAFTING_MANAGEMENT, P::SERVICE_MANAGEMENT,
            ],
            'Product Head' => [
                P::SCAM_LIST,
                P::SALES_MANAGEMENT, P::DRAFTING_MANAGEMENT,
                P::REPORT_USER_SCAM_STATUS, P::REPORT_SCAM_STATUS_TRANSITION,
            ],
            'Sales Executive' => [P::SCAM_LIST, P::SALES_MANAGEMENT_SELF],
            'Drafting Executive' => [P::SCAM_LIST, P::DRAFTING_MANAGEMENT_SELF],
            'Service Executive' => [P::SCAM_LIST, P::SERVICE_MANAGEMENT_SELF],
            'MIS' => [P::REPORT_USER_SCAM_STATUS, P::REPORT_SCAM_STATUS_TRANSITION],
            'Auditor' => [
                P::USER_LIST, P::SCAM_LIST,
                P::REPORT_USER_SCAM_STATUS, P::REPORT_SCAM_STATUS_TRANSITION,
                P::VIEW_ALL_USERS_ACTIVITIES,
            ],
            'Tech Team' => [
                P::USER_LIST, P::SCAM_LIST,
                P::PERMISSION_LIST, P::PERMISSION_UPDATE,
                P::VIEW_ALL_USERS_ACTIVITIES,
            ],
            'Tech - Tester' => [P::SCAM_LIST],
        ];
    }
}
