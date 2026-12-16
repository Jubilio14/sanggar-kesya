<?php

use App\Http\Middleware\RequireCsrfToken;
use App\Models\User;
use App\Services\CatalogService;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Inertia\Testing\AssertableInertia as Assert;

test('web routes use the mandatory csrf middleware and reject foreign origin writes', function () {
    // Middleware groups are registered when Laravel resolves the HTTP kernel.
    app(HttpKernel::class);
    $router = app('router');
    $route = $router->getRoutes()->getByName('pos.customers.store');
    expect($route)->not->toBeNull();
    expect($router->gatherRouteMiddleware($route))
        ->toContain(RequireCsrfToken::class)
        ->not->toContain(PreventRequestForgery::class);
    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('pos.customers.store'), ['name' => 'Tidak boleh tersimpan', 'phone' => '081234567890'], ['Origin' => 'https://foreign.test', 'Sec-Fetch-Site' => 'cross-site'])->assertForbidden();
    $this->assertDatabaseMissing('customers', ['name' => 'Tidak boleh tersimpan']);
});

test('built application returns enforced script policy with a fresh nonce and printer has no inline click handler', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $first = $this->get(route('pos.dashboard'))->assertOk();
    $second = $this->get(route('pos.dashboard'))->assertOk();
    $policy = $first->headers->get('Content-Security-Policy');
    expect($policy)->toContain("script-src-attr 'none'");
    preg_match("/'nonce-([^']+)'/", $policy, $match);
    expect($match[1] ?? '')->not->toBe('');
    $first->assertSee('nonce="'.$match[1].'"', false);
    expect($second->headers->get('Content-Security-Policy'))->not->toBe($policy);
    $this->get(route('pos.printer.show'))->assertOk()->assertDontSee('onclick=', false)->assertSee('printer-page.js');
});

test('catalog treats wildcard and sql-like search input as literal text', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $service = app(CatalogService::class);
    foreach (['Kebaya 100%', 'Kebaya biasa'] as $name) {
        $service->saveProduct($owner, ['name' => $name, 'rental_price' => 50000, 'total_quantity' => 5, 'is_active' => true]);
    }
    $this->actingAs($owner)->get(route('admin.catalog.index', ['search' => '%']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.total', 1));
    $this->get(route('admin.catalog.index', ['search' => "' OR 1=1 --"]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.total', 0));
});


test('stored markup stays inert in the inertia document and remains literal data', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $name = '</script><script>alert(1)</script>';
    app(CatalogService::class)->saveProduct($owner, ['name' => $name, 'rental_price' => 50000, 'total_quantity' => 1, 'is_active' => true]);
    $this->actingAs($owner)->get(route('admin.catalog.index'))->assertOk()
        ->assertDontSee($name, false)
        ->assertInertia(fn (Assert $page) => $page->where('rows.data.0.name', $name));
});
