<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('user management is available to privileged roles', function (int $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)
        ->get('/admin/users')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Users/Index')
            ->has('users.data')
            ->has('roles'));
})->with([
    'super admin' => [7],
    'developer' => [8],
]);

test('user management forbids admin roles below privileged level', function (int $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get('/admin/users')->assertForbidden();
})->with([
    'supervisor' => [3],
    'manager' => [4],
    'admin' => [5],
    'senior admin' => [6],
]);

test('privileged user can create update and delete an internal user', function () {
    $this->seed(RoleSeeder::class);
    $developer = User::factory()->create(['role' => 8]);

    $this->actingAs($developer)
        ->post('/admin/users', [
            'name' => 'Internal Admin',
            'email' => 'internal@example.com',
            'username' => 7001,
            'role' => 5,
            'language' => 'Id',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])
        ->assertRedirect();

    $user = User::query()->where('email', 'internal@example.com')->firstOrFail();

    expect($user->role)->toBe(5)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->must_change_password)->toBeTrue();

    $this->actingAs($developer)
        ->put(route('admin.users.update', $user), [
            'name' => 'Internal Senior Admin',
            'email' => 'internal@example.com',
            'username' => 7001,
            'role' => 6,
            'language' => 'En',
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect();

    expect($user->refresh()->name)->toBe('Internal Senior Admin')
        ->and($user->role)->toBe(6)
        ->and($user->language)->toBe('En');

    $this->actingAs($developer)
        ->delete(route('admin.users.destroy', $user))
        ->assertRedirect();

    $this->assertModelMissing($user);
});

test('privileged user cannot delete their own account from user management', function () {
    $developer = User::factory()->create(['role' => 8]);

    $this->actingAs($developer)
        ->from('/admin/users')
        ->delete(route('admin.users.destroy', $developer))
        ->assertSessionHasErrors('user');

    $this->assertModelExists($developer);
});

test('super admin cannot create a developer account', function () {
    $this->seed(RoleSeeder::class);
    $superAdmin = User::factory()->create(['role' => 7]);

    $this->actingAs($superAdmin)
        ->from('/admin/users')
        ->post('/admin/users', [
            'name' => 'New Developer',
            'email' => 'new-developer@example.com',
            'username' => 7002,
            'role' => 8,
            'language' => 'Id',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])
        ->assertRedirect('/admin/users')
        ->assertSessionHasErrors('role');

    $this->assertDatabaseMissing('users', [
        'email' => 'new-developer@example.com',
    ]);
});

test('super admin cannot promote an account to developer', function () {
    $this->seed(RoleSeeder::class);
    $superAdmin = User::factory()->create(['role' => 7]);
    $admin = User::factory()->create(['role' => 5]);

    $this->actingAs($superAdmin)
        ->from('/admin/users')
        ->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'username' => $admin->username,
            'role' => 8,
            'language' => $admin->language,
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect('/admin/users')
        ->assertSessionHasErrors('role');

    expect($admin->refresh()->role)->toBe(5);
});

test('super admin cannot modify or delete a developer account', function () {
    $superAdmin = User::factory()->create(['role' => 7]);
    $developer = User::factory()->create(['role' => 8]);

    $this->actingAs($superAdmin)
        ->put(route('admin.users.update', $developer), [
            'name' => 'Changed Developer',
            'email' => $developer->email,
            'username' => $developer->username,
            'role' => 7,
            'language' => $developer->language,
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertForbidden();

    $this->actingAs($superAdmin)
        ->delete(route('admin.users.destroy', $developer))
        ->assertForbidden();

    expect($developer->refresh())
        ->name->not->toBe('Changed Developer')
        ->role->toBe(8);
});

test('developer can assign the developer role', function () {
    $this->seed(RoleSeeder::class);
    $developer = User::factory()->create(['role' => 8]);

    $this->actingAs($developer)
        ->post('/admin/users', [
            'name' => 'Second Developer',
            'email' => 'second-developer@example.com',
            'username' => 7003,
            'role' => 8,
            'language' => 'Id',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('users', [
        'email' => 'second-developer@example.com',
        'role' => 8,
    ]);
});

test('registration route remains removed', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [])->assertNotFound();
});
