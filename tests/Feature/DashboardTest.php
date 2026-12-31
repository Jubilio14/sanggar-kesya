<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated users are redirected from the legacy dashboard to the assigned workspace', function () {
    $cashier = User::factory()->create();
    $owner = User::factory()->create(['is_superadmin' => true]);

    $this->actingAs($cashier)->get(route('dashboard'))->assertRedirect(route('pos.dashboard'));
    $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
});

test('guests cannot open either workspace', function () {
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    $this->get(route('pos.dashboard'))->assertRedirect(route('login'));
});

test('superadmin can access admin and cashier workspaces using the same session', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner)->get(route('admin.dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Dashboard')->where('auth.user.is_superadmin', true));
    $this->get(route('pos.dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('pos/Dashboard')->where('today', now('Asia/Jakarta')->toDateString())->where('auth.user.is_superadmin', true));
    $this->assertAuthenticatedAs($owner);
});

test('cashier can open pos but cannot access admin by url or json request', function () {
    $cashier = User::factory()->create();
    $this->actingAs($cashier)->get(route('pos.dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('pos/Dashboard')->where('today', now('Asia/Jakarta')->toDateString())->where('auth.user.is_superadmin', false));
    $this->get(route('admin.dashboard'))->assertForbidden();
    $this->getJson(route('admin.dashboard'))->assertForbidden();
    $this->assertAuthenticatedAs($cashier);
});

test('superadmin login goes directly to admin panel', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->post(route('login.store'), ['username' => $owner->username, 'password' => 'password'])
        ->assertRedirect(route('admin.dashboard'));
    $this->assertAuthenticatedAs($owner);
});

test('cashier login ignores an intended admin url', function () {
    $cashier = User::factory()->create();
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['username' => $cashier->username, 'password' => 'password'])
        ->assertRedirect(route('pos.dashboard'))
        ->assertSessionMissing('url.intended');
    $this->assertAuthenticatedAs($cashier);
});

test('home redirects authenticated users to their default workspace', function () {
    $cashier = User::factory()->create();
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($cashier)->get(route('home'))->assertRedirect(route('pos.dashboard'));
    $this->actingAs($owner)->get(route('home'))->assertRedirect(route('admin.dashboard'));
});

test('inactive accounts cannot use either workspace', function () {
    $owner = User::factory()->create(['is_superadmin' => true, 'is_active' => false]);
    $cashier = User::factory()->create(['is_active' => false]);
    $this->actingAs($owner)->get(route('admin.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->actingAs($cashier)->get(route('pos.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('personal account settings remain available to both roles', function () {
    $cashier = User::factory()->create();
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($cashier)->get(route('profile.edit'))->assertOk();
    $this->actingAs($owner)->get(route('profile.edit'))->assertOk();
});
