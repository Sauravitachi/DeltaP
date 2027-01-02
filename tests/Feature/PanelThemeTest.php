<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    $this->admin = User::factory()->create(['status' => true]);
    $this->admin->assignRole('Super Admin');
});

test('the theme switch is saved and used on the next page', function () {
    $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()->assertDontSee('data-bs-theme="dark"', false);

    foreach (['dark', 'light', 'dark'] as $theme) {
        $this->putJson(route('admin.preferences.theme'), ['theme' => $theme])->assertOk();
    }

    expect($this->admin->preferences()->where('key', 'theme')->pluck('value')->all())->toBe(['dark']);

    $this->actingAs($this->admin->fresh())->get(route('admin.home'))->assertOk()->assertSee('data-bs-theme="dark"', false);
});

test('only light and dark are accepted', function () {
    $this->actingAs($this->admin)->putJson(route('admin.preferences.theme'), ['theme' => 'pink'])->assertUnprocessable();

    expect($this->admin->preferences()->count())->toBe(0);
});

test('the theme switch leaves the menu layout alone', function () {
    $this->admin->preferences()->create(['key' => 'menu_layout', 'value' => 'horizontal']);

    $this->actingAs($this->admin)->putJson(route('admin.preferences.theme'), ['theme' => 'dark'])->assertOk();

    $this->actingAs($this->admin->fresh())->get(route('admin.home'))->assertOk()
        ->assertSee('theme-toggle', false)->assertDontSee('sidebar-user', false);
});
