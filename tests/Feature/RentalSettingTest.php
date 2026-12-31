<?php

use App\Models\RentalSetting;
use App\Models\RentalSettingHistory;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\RentalService;
use App\Services\RentalSettingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function rentalPolicyInput(array $overrides = []): array
{
    return array_replace(['late_fee_enabled' => true, 'late_fee_mode' => 'transaction', 'late_fee_rate' => 10000, 'revision' => 1, 'reason' => 'Kebijakan awal pemilik'], $overrides);
}

function rentalPolicyFixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    \App\Models\RentalSetting::query()->update(['daily_rate' => 50000]); // Test fixture only.
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'is_active' => true]);
    return compact('owner', 'cashier', 'customer', 'product');
}

function rentalPolicyPayload(array $fixture): array
{
    return [
        'request_id' => (string) Str::uuid(), 'customer_ulid' => $fixture['customer']->ulid,
        'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18',
        'items' => [['product_ulid' => $fixture['product']->ulid, 'quantity' => 2]], 'payment_method' => 'cash',
    ];
}

test('rental policy starts disabled with a system audit record', function () {
    $setting = RentalSetting::sole();
    expect($setting->snapshot())->toBe(['late_fee_enabled' => false, 'late_fee_mode' => 'transaction', 'late_fee_rate' => 0, 'revision' => 1, 'daily_rate' => null]);
    $history = $setting->histories()->sole();
    expect($history->actor_id)->toBeNull()->and($history->action)->toBe('created')->and($history->after)->toEqual(array_diff_key($setting->snapshot(), ['daily_rate' => true]));
});

test('only active superadmins can manage settings while cashier can read policy in POS', function () {
    $cashier = User::factory()->create();
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->getJson(route('pos.late-fee-policy.show'))->assertUnauthorized();
    $this->actingAs($cashier)->get(route('admin.rental-settings.show'))->assertForbidden();
    $this->patchJson(route('admin.rental-settings.update'), ['daily_rate' => 40000, 'revision' => 1])->assertForbidden();
    $this->getJson(route('pos.late-fee-policy.show'))->assertOk()->assertJsonPath('data.late_fee_enabled', false)->assertJsonMissingPath('data.actor_id');
    expect(fn () => app(RentalSettingService::class)->update($cashier, rentalPolicyInput()))->toThrow(AuthorizationException::class);
    $this->actingAs($owner)->get(route('admin.rental-settings.show'))->assertRedirect(route('admin.catalog.index'));
    $this->get(route('admin.catalog.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/catalog/Index')->where('default_daily_rate_revision', 1)->where('default_daily_rate', null)->missing('histories'));
    User::whereKey($owner->id)->update(['is_active' => false]);
    expect(fn () => app(RentalSettingService::class)->update($owner, rentalPolicyInput()))->toThrow(AuthorizationException::class);
});

test('repeated policy changes preserve original history and actor snapshots', function () {
    $owner = User::factory()->create(['is_superadmin' => true, 'name' => 'Owner Awal']);
    app(RentalSettingService::class)->update($owner, rentalPolicyInput());
    $owner->update(['name' => 'Owner Baru']);
    $service = app(RentalSettingService::class);
    $service->update($owner, rentalPolicyInput(['revision' => 2, 'late_fee_rate' => 20000, 'late_fee_mode' => 'item']));
    $service->update($owner, rentalPolicyInput(['revision' => 3, 'late_fee_enabled' => false, 'late_fee_rate' => 20000, 'late_fee_mode' => 'item']));
    $entries = RentalSettingHistory::orderBy('id')->get();
    expect($entries)->toHaveCount(4)->and($entries[1]->actor_snapshot['name'])->toBe('Owner Awal')->and($entries[1]->after['late_fee_rate'])->toBe(10000)
        ->and($entries[2]->before['late_fee_rate'])->toBe(10000)->and($entries[2]->after['late_fee_rate'])->toBe(20000)->and($entries[3]->after['late_fee_enabled'])->toBeFalse();
});

test('policy validates amount mode reason and rejects stale revisions without changing history', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner);
    foreach ([['late_fee_rate' => 0], ['late_fee_rate' => -1], ['late_fee_rate' => 1000000001], ['late_fee_mode' => 'invalid'], ['reason' => str_repeat('a', 501)]] as $overrides) {
        expect(fn () => app(RentalSettingService::class)->update($owner, rentalPolicyInput($overrides)))->toThrow(ValidationException::class);
    }
    $service = app(RentalSettingService::class);
    $service->update($owner, rentalPolicyInput(['reason' => '  ']));
    expect(RentalSettingHistory::latest('id')->first()->reason)->toBeNull();
    $this->patchJson(route('admin.rental-settings.update'), ['daily_rate' => 40000, 'revision' => 1])->assertUnprocessable()->assertJsonValidationErrors('revision');
    expect(fn () => $service->update($owner, rentalPolicyInput(['revision' => 2, 'late_fee_rate' => 0])))->toThrow(ValidationException::class);
    $service->update($owner, rentalPolicyInput(['revision' => 2]));
    expect(RentalSettingHistory::count())->toBe(2)->and(RentalSetting::sole()->late_fee_rate)->toBe(10000);
});

test('rentals snapshot policy at creation and retries retain the original policy', function () {
    $f = rentalPolicyFixture();
    $settings = app(RentalSettingService::class);
    $settings->update($f['owner'], rentalPolicyInput());
    $payload = rentalPolicyPayload($f);
    $first = app(RentalService::class)->create($f['cashier'], $payload);
    $settings->update($f['owner'], rentalPolicyInput(['revision' => 2, 'late_fee_rate' => 20000, 'late_fee_mode' => 'item']));
    $retry = app(RentalService::class)->create($f['cashier'], $payload);
    $second = app(RentalService::class)->create($f['cashier'], rentalPolicyPayload($f));
    expect($first->refresh()->late_fee_snapshot['late_fee_rate'])->toBe(10000)->and($retry->id)->toBe($first->id)
        ->and($retry->late_fee_snapshot['revision'])->toBe(2)->and($second->late_fee_snapshot['late_fee_rate'])->toBe(20000)
        ->and($second->late_fee_snapshot['revision'])->toBe(3)->and($first->histories()->sole()->after['late_fee_snapshot'])->toEqual($first->late_fee_snapshot);
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), [...rentalPolicyPayload($f), 'late_fee_snapshot' => ['late_fee_rate' => 1]])->assertUnprocessable()->assertJsonValidationErrors('late_fee_snapshot');
});

test('initial disabled policy is captured in new rentals without altering existing history', function () {
    $f = rentalPolicyFixture();
    $rental = app(RentalService::class)->create($f['cashier'], rentalPolicyPayload($f));
    expect($rental->late_fee_snapshot['late_fee_enabled'])->toBeFalse()->and($rental->histories()->sole()->after['late_fee_snapshot']['revision'])->toBe(1);
});

test('policy history cannot be changed through model events or deleted with the parent', function () {
    $setting = RentalSetting::sole();
    $history = $setting->histories()->sole();
    expect(fn () => $history->update(['reason' => 'Changed']))->toThrow(LogicException::class);
    expect(fn () => $history->delete())->toThrow(LogicException::class);
    expect(fn () => $setting->delete())->toThrow(QueryException::class);
    expect(RentalSettingHistory::count())->toBe(1);
});

test('policy changes roll back when audit write fails', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    Event::listen('eloquent.creating: '.RentalSettingHistory::class, function () { throw new RuntimeException('Policy audit failure'); });
    try {
        expect(fn () => app(RentalSettingService::class)->update($owner, rentalPolicyInput()))->toThrow(RuntimeException::class, 'Policy audit failure');
    } finally {
        Event::forget('eloquent.creating: '.RentalSettingHistory::class);
    }
    expect(RentalSetting::sole()->revision)->toBe(1)->and(RentalSettingHistory::count())->toBe(1);
});

test('master barang only accepts default daily price and retains internal audit', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $service = app(CatalogService::class);
    $custom = $service->saveProduct($owner, ['name' => 'Kebaya khusus', 'is_active' => true, 'daily_rate_override' => 20000]);
    $regular = $service->saveProduct($owner, ['name' => 'Kebaya reguler', 'is_active' => true]);
    $this->actingAs($owner);
    $url = route('admin.rental-settings.update');
    foreach ([0, -1, 1, 999, 1000.5, 1500, 1000000001, null] as $invalid) {
        $this->patchJson($url, ['daily_rate' => $invalid, 'revision' => 1])->assertUnprocessable()->assertJsonValidationErrors('daily_rate');
    }
    foreach (['late_fee_enabled' => true, 'late_fee_rate' => 10, 'late_fee_mode' => 'item', 'reason' => 'forged'] as $field => $value) {
        $this->patchJson($url, ['daily_rate' => 40000, 'revision' => 1, $field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
    }
    $filters = ['search' => 'Kebaya', 'status' => 'active', 'per_page' => 10, 'page' => 1];
    $this->patch(route('admin.rental-settings.update', $filters), ['daily_rate' => 40000, 'revision' => 1])
        ->assertRedirect(route('admin.catalog.index', $filters));
    $setting = RentalSetting::sole();
    expect($setting->daily_rate)->toBe(40000)->and($setting->revision)->toBe(2)
        ->and($setting->late_fee_enabled)->toBeFalse()
        ->and($custom->refresh()->daily_rate_override)->toBe(20000)
        ->and($regular->refresh()->daily_rate_override)->toBeNull();
    $entry = $setting->histories()->latest('id')->first();
    expect($entry->actor_id)->toBe($owner->id)->and($entry->after['daily_rate'])->toBe(40000);
    $this->patch($url, ['daily_rate' => 40000, 'revision' => 2])->assertRedirect(route('admin.catalog.index'));
    expect(RentalSettingHistory::count())->toBe(2);
    $this->get(route('admin.catalog.index'))->assertInertia(fn (Assert $page) => $page
        ->where('default_daily_rate', 40000)->where('default_daily_rate_revision', 2)->missing('histories'));
});

test('disabling old fee settings preserves agreed rental snapshots and is idempotent', function () {
    $f = rentalPolicyFixture();
    app(RentalSettingService::class)->update($f['owner'], rentalPolicyInput());
    $before = app(RentalService::class)->create($f['cashier'], rentalPolicyPayload($f));
    $migration = require database_path('migrations/2026_12_30_000017_disable_late_fee_for_new_rentals.php');
    $migration->up();
    $migration->up();
    $setting = RentalSetting::sole();
    expect($setting->daily_rate)->toBe(50000)->and($setting->revision)->toBe(3)
        ->and($setting->late_fee_enabled)->toBeFalse()->and($setting->late_fee_rate)->toBe(0)
        ->and($setting->histories()->count())->toBe(3);
    $entry = $setting->histories()->latest('id')->first();
    expect($entry->actor_id)->toBeNull()->and($entry->before['late_fee_enabled'])->toBeTrue()
        ->and($entry->after['late_fee_enabled'])->toBeFalse();
    $new = app(RentalService::class)->create($f['cashier'], rentalPolicyPayload($f));
    expect($new->late_fee_snapshot['late_fee_enabled'])->toBeFalse()
        ->and($before->refresh()->late_fee_snapshot['late_fee_enabled'])->toBeTrue()
        ->and($before->late_fee_snapshot['late_fee_rate'])->toBe(10000);
});

test('default daily price accepts the minimum and validates each thousand-rupiah increment', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner);
    $url = route('admin.rental-settings.update');
    $this->patch($url, ['daily_rate' => 1000, 'revision' => 1])->assertRedirect(route('admin.catalog.index'));
    expect(RentalSetting::sole()->daily_rate)->toBe(1000);
    $this->patchJson($url, ['daily_rate' => 1999, 'revision' => 2])->assertUnprocessable()->assertJsonValidationErrors('daily_rate');
    expect(RentalSetting::sole()->daily_rate)->toBe(1000)->and(RentalSettingHistory::count())->toBe(2);
    $this->patch($url, ['daily_rate' => 2000, 'revision' => 2])->assertRedirect(route('admin.catalog.index'));
    expect(RentalSetting::sole()->daily_rate)->toBe(2000)->and(RentalSettingHistory::count())->toBe(3);
});
