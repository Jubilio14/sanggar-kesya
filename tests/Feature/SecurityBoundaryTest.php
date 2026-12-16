<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Inertia\Support\SessionKey;
use Illuminate\Support\Str;

function assertPrivateWebResponse($response): void
{
    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'no-referrer');
}

test('all dynamic pages and pos json responses prohibit caching', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner);
    foreach (['admin.dashboard', 'admin.users.index', 'pos.dashboard', 'pos.printer.show', 'profile.edit'] as $name) {
        assertPrivateWebResponse($this->get(route($name))->assertOk());
    }
    foreach (['pos.customers.index', 'pos.products.index', 'pos.payment-methods.index'] as $name) {
        assertPrivateWebResponse($this->getJson(route($name))->assertOk());
    }
});

test('shared inertia identity is explicitly allowlisted and history is encrypted', function () {
    $user = User::factory()->create();
    $response = $this->actingAs($user)->get(route('pos.dashboard'));
    $response->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.ulid', $user->ulid)
        ->where('auth.user.is_superadmin', false)
        ->missing('auth.user.id')->missing('auth.user.password')->missing('auth.user.remember_token')
        ->missing('auth.user.created_at')->missing('auth.user.updated_at'));
    $props = $response->viewData('page');
    expect($props['encryptHistory'])->toBeTrue();
    expect(array_keys($props['props']['auth']['user']))->toBe(['ulid', 'name', 'username', 'is_active', 'is_superadmin']);
});

test('cashier is forbidden before resource lookup on admin and privileged pos routes', function () {
    $cashier = User::factory()->create();
    $missing = (string) Str::ulid();
    $this->actingAs($cashier);
    foreach (['admin.dashboard', 'admin.users.index', 'admin.catalog.index', 'admin.customers.index', 'admin.payment-methods.index', 'admin.receipt-template.show', 'admin.rental-settings.show', 'admin.revenue-report.index', 'admin.revenue-report.export'] as $name) {
        assertPrivateWebResponse($this->getJson(route($name))->assertForbidden());
    }
    foreach ([$cashier->ulid, $missing] as $key) {
        assertPrivateWebResponse($this->getJson(route('admin.users.show', $key))->assertForbidden());
        $this->patchJson(route('admin.users.access', $key), ['is_superadmin' => true])->assertForbidden();
    }
    $this->patchJson(route('pos.rentals.update', $missing), [])->assertForbidden();
    $this->postJson(route('pos.rentals.cancel', $missing), [])->assertForbidden();
    expect($cashier->fresh()->is_superadmin)->toBeFalse();
});

test('logout invalidates session and old urls require login including json', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('pos.dashboard'))->assertOk();
    $response = $this->post(route('logout'))->assertRedirect(route('home'));
    $response->assertSessionHas(SessionKey::CLEAR_HISTORY, true);
    assertPrivateWebResponse($response);
    $this->assertGuest();
    assertPrivateWebResponse($this->get(route('pos.dashboard'))->assertRedirect(route('login')));
    assertPrivateWebResponse($this->getJson(route('pos.customers.index'))->assertUnauthorized());
    $login = $this->get(route('login'))->assertOk();
    expect($login->viewData('page')['clearHistory'])->toBeTrue();
    expect($login->viewData('page')['props']['auth']['user'])->toBeNull();
});

test('login also requests a history rotation before the next workspace page', function () {
    $user = User::factory()->create();
    $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
        ->assertRedirect(route('pos.dashboard'))->assertSessionHas(SessionKey::CLEAR_HISTORY, true);
    $response = $this->get(route('pos.dashboard'))->assertOk();
    expect($response->viewData('page')['clearHistory'])->toBeTrue();
});

test('inactive account cannot look up protected data and its session is cleared', function () {
    $user = User::factory()->create(['is_active' => false]);
    $this->actingAs($user);
    assertPrivateWebResponse($this->getJson(route('pos.rentals.show', (string) Str::ulid()))->assertUnauthorized());
    $this->assertGuest();
});
