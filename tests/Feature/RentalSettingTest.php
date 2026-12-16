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
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'rental_price' => 50000, 'total_quantity' => 5, 'is_active' => true]);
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
    expect($setting->snapshot())->toBe(['late_fee_enabled' => false, 'late_fee_mode' => 'transaction', 'late_fee_rate' => 0, 'revision' => 1]);
    $history = $setting->histories()->sole();
    expect($history->actor_id)->toBeNull()->and($history->action)->toBe('created')->and($history->after)->toEqual($setting->snapshot());
});

test('only active superadmins can manage settings while cashier can read policy in POS', function () {
    $cashier = User::factory()->create();
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->getJson(route('pos.late-fee-policy.show'))->assertUnauthorized();
    $this->actingAs($cashier)->get(route('admin.rental-settings.show'))->assertForbidden();
    $this->patchJson(route('admin.rental-settings.update'), rentalPolicyInput())->assertForbidden();
    $this->getJson(route('pos.late-fee-policy.show'))->assertOk()->assertJsonPath('data.late_fee_enabled', false)->assertJsonMissingPath('data.actor_id');
    expect(fn () => app(RentalSettingService::class)->update($cashier, rentalPolicyInput()))->toThrow(AuthorizationException::class);
    $this->actingAs($owner)->get(route('admin.rental-settings.show'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/rental-settings/Index')->where('settings.revision', 1)->where('histories.total', 1));
    User::whereKey($owner->id)->update(['is_active' => false]);
    expect(fn () => app(RentalSettingService::class)->update($owner, rentalPolicyInput()))->toThrow(AuthorizationException::class);
});

test('repeated policy changes preserve original history and actor snapshots', function () {
    $owner = User::factory()->create(['is_superadmin' => true, 'name' => 'Owner Awal']);
    $this->actingAs($owner)->patch(route('admin.rental-settings.update'), rentalPolicyInput())->assertRedirect(route('admin.rental-settings.show'));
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
    foreach ([['late_fee_rate' => 0], ['late_fee_rate' => -1], ['late_fee_rate' => 1000000001], ['late_fee_mode' => 'invalid'], ['reason' => '  ']] as $overrides) {
        $this->patchJson(route('admin.rental-settings.update'), rentalPolicyInput($overrides))->assertUnprocessable();
    }
    $service = app(RentalSettingService::class);
    $service->update($owner, rentalPolicyInput());
    $this->patchJson(route('admin.rental-settings.update'), rentalPolicyInput(['late_fee_rate' => 20000]))->assertUnprocessable()->assertJsonValidationErrors('revision');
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
