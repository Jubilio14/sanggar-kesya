<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

test('profile page is displayed', function () {
    $this->actingAs(User::factory()->create())->get(route('profile.edit'))->assertOk();
});

test('profile information can be updated and username normalized', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Test User',
        'username' => 'Kasir01',
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

    expect($user->refresh()->name)->toBe('Test User');
    expect($user->username)->toBe('kasir01');
});

test('username must be unique regardless of case', function () {
    User::factory()->create(['username' => 'taken']);
    $this->actingAs(User::factory()->create())->patch(route('profile.update'), [
        'name' => 'Test User',
        'username' => 'TAKEN',
    ])->assertSessionHasErrors('username');
});

test('username cannot be an email address', function () {
    $this->actingAs(User::factory()->create())->patch(route('profile.update'), [
        'name' => 'Test User',
        'username' => 'test@example.com',
    ])->assertSessionHasErrors('username');
});

test('users cannot delete their own account', function () {
    expect(Route::has('profile.destroy'))->toBeFalse();
    $this->actingAs(User::factory()->create())->delete('/settings/profile')->assertStatus(405);
});
