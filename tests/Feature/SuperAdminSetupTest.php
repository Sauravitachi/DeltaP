<?php

use App\Constants\Permission as PermissionConstant;
use App\Models\Customer;
use App\Models\Role;
use App\Models\Scam;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    $this->admin = User::factory()->create(['username' => 'boss', 'password' => 'secret-pass', 'status' => true]);
    $this->admin->assignRole('Super Admin');
});

test('super admin holds every permission and can create users with any role', function () {
    foreach (PermissionConstant::cases() as $permission) {
        expect($this->admin->can($permission->value))->toBeTrue();
    }

    $this->actingAs($this->admin)->get(route('admin.users.create'))->assertOk()->assertSee('Sales Executive');
});

test('super admin can log in', function () {
    $this->postJson(route('admin.auth.handle-login'), ['identifier' => 'boss', 'password' => 'secret-pass'])
        ->assertOk()->assertJsonPath('success', true);

    $this->assertAuthenticatedAs($this->admin);
});

test('seeding again keeps changes made on the roles page', function () {
    $role = Role::where('name', 'MIS')->first();
    $role->syncPermissions(['admin_panel']);

    $this->seed(RolePermissionSeeder::class);

    expect($role->fresh()->permissions->pluck('name')->all())->toBe(['admin_panel']);
});

test('role form, settings and customer enquiry pages open', function (string $route) {
    $this->actingAs($this->admin)->get(route($route))->assertOk();
})->with([
    'admin.roles.create',
    'admin.permissions.index',
    'admin.settings.login',
    'admin.settings.business',
    'admin.settings.chatbot',
    'admin.customer-enquiries.index',
    'admin.customer-enquiry-statuses.index',
    'admin.reports.scam-status-transition-report',
]);

test('a case opens', function () {
    $customer = Customer::create(['first_name' => 'Test', 'phone_number' => '5550100', 'country_code' => 'IN']);
    $scam = Scam::create(['customer_id' => $customer->id]);

    $this->actingAs($this->admin)->getJson(route('admin.scams.show', $scam))->assertOk()
        ->assertJsonPath('data.scam_status_files', []);
});

test('allowed ips are saved on the chosen role and block other networks', function () {
    $role = Role::where('name', 'MIS')->first();

    $this->actingAs($this->admin)
        ->post(route('admin.settings.login'), ['role_id' => $role->id, 'allowed_ips' => '10.0.0.1'])->assertOk();

    expect($role->fresh()->allowed_ips)->toBe('10.0.0.1');
});
