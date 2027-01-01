<?php

use App\Models\User;
use App\Support\SessionLifecycle;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('security page requires password confirmation', function () {
    $this->actingAs(User::factory()->create())->get(route('security.edit'))
        ->assertRedirect(route('password.confirm'));
});

test('security page renders password settings', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Security')->has('passwordRules'));
});

test('password can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('security.edit'));
});

test('own password change through Inertia invalidates the old password and allows a fresh login', function (bool $superadmin) {
    $user = User::factory()->create(['is_superadmin' => $superadmin]);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $old = session(SessionLifecycle::KEY);

    $this->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ], [
        'X-Inertia' => 'true',
        'X-Kesya-Session-Context' => $old['context'],
    ])->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('security.edit'))
        ->assertSessionHasNoErrors();

    $fresh = $user->fresh();
    expect(Hash::check('new-password', $fresh->password))->toBeTrue()
        ->and(Hash::check('password', $fresh->password))->toBeFalse()
        ->and($fresh->session_version)->toBe($old['version'] + 1)
        ->and(session(SessionLifecycle::KEY.'.context'))->not->toBe($old['context']);

    expect($fresh->histories()->where('action', 'password_changed')->count())->toBe(1);

    $this->get(route('security.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Security')
            ->where('passwordChanged', true)
            ->where('strictPasswordPolicy', false));
    $this->get(route('security.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('passwordChanged', false));

    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->assertGuest();

    $this->from(route('login'))->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ])->assertSessionHasErrors('username');
    $this->assertGuest();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'new-password',
    ])->assertRedirect(route($user->defaultWorkspaceRoute()));
    $this->assertAuthenticatedAs($fresh);
})->with(['superadmin' => [true], 'kasir' => [false]]);

test('rejects an unchanged password without recording a change or rotating sessions', function () {
    $user = User::factory()->create();
    $oldHash = $user->password;
    $this->actingAs($user)->from(route('security.edit'))->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('password');

    $fresh = $user->fresh();
    expect($fresh->password)->toBe($oldHash)
        ->and($fresh->session_version)->toBe($user->session_version)
        ->and($fresh->histories()->where('action', 'password_changed')->exists())->toBeFalse();
});

test('rejects mismatched password confirmation without changing credentials', function () {
    $user = User::factory()->create();
    $oldHash = $user->password;
    $this->actingAs($user)->from(route('security.edit'))->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'not-the-new-password',
    ])->assertSessionHasErrors('password');

    expect($user->fresh()->password)->toBe($oldHash)
        ->and($user->histories()->where('action', 'password_changed')->exists())->toBeFalse();
});
