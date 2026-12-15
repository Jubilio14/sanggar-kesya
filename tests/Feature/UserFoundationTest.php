<?php

use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function kesyaAccounts(): UserAccountService
{
    return app(UserAccountService::class);
}

test('new accounts have distinct public ulids and no superadmin privilege by default', function () {
    $first = kesyaAccounts()->create('Kasir', 'kasir01', 'password');
    $second = User::factory()->create();

    expect(Str::isUlid($first->ulid))->toBeTrue()
        ->and($first->ulid)->not->toBe($second->ulid)
        ->and($first->getRouteKey())->toBe($first->ulid)
        ->and($first->is_active)->toBeTrue()
        ->and($first->is_superadmin)->toBeFalse();
    expect($first->histories()->sole()->action)->toBe('created');
});

test('bootstrap promotes an existing account without replacing its password or identity', function () {
    $user = User::factory()->create(['username' => 'owner']);
    $hash = $user->password;
    $ulid = $user->ulid;

    $this->artisan('kesya:bootstrap-superadmin', ['--existing' => true])
        ->expectsQuestion('Username', 'OWNER')
        ->expectsConfirmation('Promote this existing account to superadmin?', 'yes')
        ->assertSuccessful();

    expect($user->refresh()->is_superadmin)->toBeTrue()
        ->and($user->password)->toBe($hash)
        ->and($user->ulid)->toBe($ulid);
    expect($user->histories()->sole()->action)->toBe('superadmin_bootstrapped');
    $this->artisan('kesya:bootstrap-superadmin')->assertFailed();
});

test('bootstrap can create the first superadmin when no account exists', function () {
    $user = kesyaAccounts()->bootstrapSuperadmin('owner', 'Owner', 'password');
    expect($user->is_active)->toBeTrue()
        ->and($user->is_superadmin)->toBeTrue()
        ->and($user->histories()->count())->toBe(2);
});

test('inactive users cannot log in with a correct password', function () {
    $user = User::factory()->create(['is_active' => false]);
    $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
        ->assertSessionHasErrors('username');
    $this->assertGuest();
});

test('an inactive account with a session is logged out', function () {
    $user = User::factory()->create(['is_active' => false]);
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('normal users cannot grant themselves superadmin privileges', function () {
    $user = User::factory()->create();
    expect(fn () => kesyaAccounts()->setAccess($user, $user, true, true))->toThrow(AuthorizationException::class);
    expect($user->refresh()->is_superadmin)->toBeFalse();
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name, 'username' => $user->username, 'is_superadmin' => true,
    ])->assertSessionHasNoErrors();
    expect($user->refresh()->is_superadmin)->toBeFalse();
});

test('last active superadmin cannot be disabled or demoted', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    User::factory()->create(['is_superadmin' => true, 'is_active' => false]);
    expect(fn () => kesyaAccounts()->setAccess($owner, $owner, false, true))->toThrow(ValidationException::class);
    expect(fn () => kesyaAccounts()->setAccess($owner, $owner, true, false))->toThrow(ValidationException::class);
    expect($owner->refresh()->is_active)->toBeTrue()->and($owner->is_superadmin)->toBeTrue();
    expect($owner->histories()->count())->toBe(0);
});

test('superadmin can change access and revoke old database sessions', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $oldToken = $cashier->remember_token;
    DB::table('sessions')->insert([
        'id' => 'old-cashier-session', 'user_id' => $cashier->id, 'payload' => '', 'last_activity' => time(),
    ]);
    kesyaAccounts()->setAccess($owner, $cashier, false, false);

    expect($cashier->refresh()->is_active)->toBeFalse()
        ->and($cashier->remember_token)->not->toBe($oldToken);
    $this->assertDatabaseMissing('sessions', ['id' => 'old-cashier-session']);
    $history = $cashier->histories()->sole();
    expect($history->actor_id)->toBe($owner->id)
        ->and($history->before['is_active'])->toBeTrue()
        ->and($history->after['is_active'])->toBeFalse();
    kesyaAccounts()->setAccess($owner, $cashier, true, true);
    kesyaAccounts()->setAccess($owner, $owner, true, false);
    expect($owner->refresh()->is_superadmin)->toBeFalse();
});

test('profile changes create a safe history record', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'New Name', 'username' => $user->username,
    ])->assertSessionHasNoErrors();
    $history = $user->histories()->sole();
    expect($history->action)->toBe('profile_updated')
        ->and($history->actor_id)->toBe($user->id)
        ->and($history->before['name'])->toBe($user->name)
        ->and($history->after['name'])->toBe('New Name');
    expect($history->after)->not->toHaveKey('password')->not->toHaveKey('remember_token');
});

test('password changes and superadmin resets record actions without secrets', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $this->actingAs($cashier)->put(route('user-password.update'), [
        'current_password' => 'password', 'password' => 'changed-password', 'password_confirmation' => 'changed-password',
    ])->assertSessionHasNoErrors();
    expect(Hash::check('changed-password', $cashier->refresh()->password))->toBeTrue();
    $first = $cashier->histories()->sole();
    expect($first->action)->toBe('password_changed')->and($first->before)->toBeNull()->and($first->after)->toBeNull();
    expect(fn () => kesyaAccounts()->resetPassword($cashier, $owner, 'reset-password'))->toThrow(AuthorizationException::class);
    kesyaAccounts()->resetPassword($owner, $cashier, 'reset-password');
    expect(Hash::check('reset-password', $cashier->refresh()->password))->toBeTrue();
    $last = $cashier->histories()->latest('id')->firstOrFail();
    expect($last->action)->toBe('password_reset')->and($last->actor_id)->toBe($owner->id)
        ->and($last->before)->toBeNull()->and($last->after)->toBeNull();
    expect(fn () => $last->update(['action' => 'modified']))->toThrow(LogicException::class);
    expect(fn () => $last->delete())->toThrow(LogicException::class);
});
