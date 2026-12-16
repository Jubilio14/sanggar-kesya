<?php

use App\Models\User;
use App\Support\RequestRateLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

// Pre-fill the framework's real named-limiter buckets; no need to send hundreds of requests.
function exhaustKesyaLimit(string $scope, string $key, int $attempts, int $seconds = 60): void
{
    RateLimiter::increment(md5($scope.$key), $seconds, $attempts);
}

test('login limits a username across IPs and normalizes case', function () {
    $user = User::factory()->create();
    exhaustKesyaLimit('login', 'account:'.hash('sha256', strtolower($user->username)), 20, 600);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.42'])->postJson(route('login.store'), [
        'username' => strtoupper($user->username), 'password' => 'password',
    ])->assertTooManyRequests()->assertHeader('Retry-After');
    $this->assertGuest();
});

test('login IP quota applies even when username changes', function () {
    exhaustKesyaLimit('login', 'ip:127.0.0.1', 40);
    $this->postJson(route('login.store'), ['username' => 'other-user', 'password' => 'password'])
        ->assertTooManyRequests()->assertHeader('Retry-After');
    $this->assertGuest();
});

test('search quotas are shared between product and customer search but not checkout', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    exhaustKesyaLimit('pos-search', 'user:'.$user->id, 120);
    $response = $this->getJson(route('pos.products.index'))->assertTooManyRequests()->assertHeader('Retry-After');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->getJson(route('pos.customers.index'))->assertTooManyRequests();
    $this->postJson(route('pos.rentals.store'), [])->assertUnprocessable();
    $this->getJson(route('session.status'))->assertOk();
    $this->travel(61)->seconds();
    $this->getJson(route('pos.products.index'))->assertOk();
});

test('checkout quota is account scoped across IPs and independent of customer creation', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $this->actingAs($first);
    exhaustKesyaLimit('pos-checkout', 'user:'.$first->id, 30);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.43'])->postJson(route('pos.rentals.store'), [])->assertTooManyRequests();
    $this->postJson(route('pos.customers.store'), [])->assertUnprocessable();
    $this->actingAs($second)->postJson(route('pos.rentals.store'), [])->assertUnprocessable();
});

test('workspace write quota does not block reads or session status', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    exhaustKesyaLimit('workspace', 'write:user:'.$user->id, 60);
    $this->postJson(route('pos.customers.store'), [])->assertTooManyRequests();
    $this->getJson(route('pos.products.index'))->assertOk();
    $this->getJson(route('session.status'))->assertOk();
});

test('authorization precedes throttling and export has its own quota', function () {
    $cashier = User::factory()->create();
    $this->actingAs($cashier);
    exhaustKesyaLimit('workspace', 'user:'.$cashier->id, 300);
    $this->getJson(route('admin.revenue-report.export'))->assertForbidden();
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner);
    exhaustKesyaLimit('report-export', 'user:'.$owner->id, 10);
    $this->getJson(route('admin.revenue-report.export'))->assertTooManyRequests();
    $this->get(route('admin.revenue-report.index'))->assertOk();
});

test('all named scopes resolve independent user and IP budgets', function () {
    $user = User::factory()->create();
    $request = Request::create('http://localhost/pos', 'GET');
    $request->setUserResolver(fn () => $user);
    foreach (RequestRateLimits::SCOPES as $scope => [$account, $ip]) {
        $limits = RateLimiter::limiter($scope)($request);
        expect($limits[0]->key)->toBe('user:'.$user->id)
            ->and($limits[0]->maxAttempts)->toBe($account)
            ->and($limits[1]->key)->toBe('ip:127.0.0.1')
            ->and($limits[1]->maxAttempts)->toBe($ip);
    }
});
