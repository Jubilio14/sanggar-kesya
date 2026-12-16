<?php

use App\Models\User;
use App\Services\UserAccountService;
use App\Support\SessionLifecycle;
use Illuminate\Support\Facades\Hash;

it('establishes a fresh session on login and ignores forced remember me', function () {
    $user = User::factory()->create();
    $response = $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password', 'remember' => true]);
    $response->assertRedirect(route('pos.dashboard'))->assertSessionHas(SessionLifecycle::KEY.'.version', 1);
    expect(collect($response->headers->getCookies())->pluck('name')->contains(fn ($name) => str_starts_with($name, 'remember_')))->toBeFalse();
    $context = session(SessionLifecycle::KEY.'.context');
    $this->getJson(route('session.status'))->assertExactJson(['context' => $context]);
    $this->post(route('logout'))->assertSessionMissing(SessionLifecycle::KEY);
    $this->getJson(route('session.status'))->assertUnauthorized();
});

it('does not silently adopt legacy sessions that lack lifecycle state', function () {
    $this->actingAs(User::factory()->create());
    session()->forget(SessionLifecycle::KEY);
    $this->getJson(route('session.status'))->assertUnauthorized();
    $this->assertGuest();
});

it('rejects old tab context without logging out the current account', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $context = session(SessionLifecycle::KEY.'.context');
    $this->postJson(route('pos.customers.store'), [], ['X-Kesya-Session-Context' => 'obsolete'])
        ->assertStatus(409)->assertHeader('X-Kesya-Session-Changed', '1');
    $this->assertAuthenticatedAs($user);
    $this->getJson(route('session.status'), ['X-Kesya-Session-Context' => $context])->assertOk();
});

it('heartbeats do not extend idle time and activity does', function () {
    config(['session.lifetime' => 2]);
    $this->actingAs(User::factory()->create());
    $last = session(SessionLifecycle::KEY.'.last_activity');
    $this->travel(1)->minutes();
    $this->getJson(route('session.status'))->assertOk();
    expect(session(SessionLifecycle::KEY.'.last_activity'))->toBe($last);
    $this->getJson(route('pos.products.index'))->assertOk();
    expect(session(SessionLifecycle::KEY.'.last_activity'))->toBeGreaterThan($last);
    $this->travel(2)->minutes();
    $this->getJson(route('session.status'))->assertUnauthorized();
});

it('expires absolute lifetime even if recently active', function () {
    config(['session.lifetime' => 120, 'session.absolute_lifetime' => 5]);
    $this->actingAs(User::factory()->create());
    $this->travel(4)->minutes();
    $this->getJson(route('pos.products.index'))->assertOk();
    $this->travel(1)->minutes();
    $this->getJson(route('session.status'))->assertUnauthorized();
});

it('rejects restored session state after a password reset', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $old = SessionLifecycle::state($cashier);
    app(UserAccountService::class)->resetPassword($owner, $cashier, 'new-password');
    $cashier->refresh();
    $this->actingAs($cashier)->withSession([SessionLifecycle::KEY => $old]);
    $this->getJson(route('session.status'))->assertUnauthorized();
    expect($cashier->session_version)->toBe(2);
});

it('rejects restored session state even after access is disabled and reenabled', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $old = SessionLifecycle::state($cashier);
    $accounts = app(UserAccountService::class);
    $accounts->setAccess($owner, $cashier, false, false);
    $accounts->setAccess($owner, $cashier, true, false);
    $cashier->refresh();
    $this->actingAs($cashier)->withSession([SessionLifecycle::KEY => $old]);
    $this->getJson(route('session.status'))->assertUnauthorized();
    expect($cashier->session_version)->toBe(3);
});

it('rotates current session after own password change while revoking old versions', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $old = session(SessionLifecycle::KEY);
    $this->from(route('security.edit'))->put(route('user-password.update'), [
        'current_password' => 'password', 'password' => 'new-password', 'password_confirmation' => 'new-password',
    ])->assertRedirect(route('security.edit'));
    $new = session(SessionLifecycle::KEY);
    expect($new['version'])->toBe($old['version'] + 1)->and($new['context'])->not->toBe($old['context']);
    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
    $this->getJson(route('session.status'))->assertOk();
});
