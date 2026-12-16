<?php

use App\Models\User;
use App\Models\RentalHistory;
use App\Services\CatalogService;
use App\Services\CustomerService;
use Illuminate\Support\Str;
use App\Services\RentalManagementService;
use App\Services\RentalService;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function managementFixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'rental_price' => 50000, 'total_quantity' => 5, 'is_active' => true]);
    $payload = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => [['product_ulid' => $product->ulid, 'quantity' => 2]], 'payment_method' => 'cash', 'expected_subtotal' => 200000, 'expected_policy_revision' => 1];
    $rental = app(RentalService::class)->create($cashier, $payload);
    return compact('owner', 'cashier', 'customer', 'product', 'payload', 'rental');
}
function managementEdit(array $f): array
{
    return ['revision' => $f['rental']->histories()->max('id'), 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => $f['payload']['items'], 'discount' => 0, 'notes' => 'Koreksi', 'reason' => 'Koreksi data', 'stock_confirmed' => true];
}
function managementCancel(array $f): array
{
    return ['revision' => $f['rental']->histories()->max('id'), 'reason' => 'Batal', 'refund_confirmed' => true, 'stock_confirmed' => true];
}

test('cashier can search and open transaction details but cannot edit or cancel', function () {
    $f = managementFixture();
    $this->actingAs($f['cashier'])->get(route('pos.rentals.index', ['search' => 'Pelanggan']))->assertOk()->assertInertia(fn (Assert $p) => $p->component('pos/rentals/Index')->where('rows.total', 1));
    $this->get(route('pos.rentals.show', $f['rental']))->assertOk()->assertInertia(fn (Assert $p) => $p->component('pos/rentals/Show')->where('rental.total_amount', 200000));
    $this->patchJson(route('pos.rentals.update', $f['rental']), managementEdit($f))->assertForbidden();
    $this->postJson(route('pos.rentals.cancel', $f['rental']), managementCancel($f))->assertForbidden();
});

test('repeated corrections append independent history and reject stale revisions', function () {
    $f = managementFixture(); $service = app(RentalManagementService::class);
    $old = managementEdit($f); $service->update($f['owner'], $f['rental'], $old);
    $service->update($f['owner'], $f['rental'], [...managementEdit($f), 'notes' => 'Koreksi kedua']);
    expect($f['rental']->histories()->count())->toBe(3)->and($f['rental']->histories()->oldest('id')->first()->after['notes'])->toBeNull()->and($f['rental']->histories()->latest('id')->first()->before['notes'])->toBe('Koreksi');
    expect(fn () => $service->update($f['owner'], $f['rental'], $old))->toThrow(ValidationException::class);
});

test('editing quantity and dates reconciles stock and preserves original unit price and policy', function () {
    $f = managementFixture();
    app(CatalogService::class)->saveProduct($f['owner'], ['name' => 'Kebaya baru', 'rental_price' => 90000, 'is_active' => true], $f['product']);
    $payload = [...managementEdit($f), 'due_date' => '2026-12-20', 'items' => [['product_ulid' => $f['product']->ulid, 'quantity' => 1]]];
    $updated = app(RentalManagementService::class)->update($f['owner'], $f['rental'], $payload);
    expect($updated->items->sole()->unit_price)->toBe(50000)->and($updated->items->sole()->product_snapshot['name'])->toBe('Kebaya')->and($updated->billable_days)->toBe(4)->and($updated->total_amount)->toBe(200000)->and($updated->late_fee_snapshot)->toEqual($f['rental']->late_fee_snapshot)->and($f['product']->refresh()->rented_quantity)->toBe(1);
});

test('edit that changes the paid amount rolls back stock and all audit records', function () {
    $f = managementFixture(); $count = $f['product']->histories()->count();
    $payload = [...managementEdit($f), 'items' => [['product_ulid' => $f['product']->ulid, 'quantity' => 1]]];
    expect(fn () => app(RentalManagementService::class)->update($f['owner'], $f['rental'], $payload))->toThrow(ValidationException::class);
    expect($f['product']->refresh()->rented_quantity)->toBe(2)->and($f['product']->histories()->count())->toBe($count)->and($f['rental']->histories()->count())->toBe(1);
});

test('paid cancellation requires physical stock and refund confirmation and releases allocation once', function () {
    $f = managementFixture(); $service = app(RentalManagementService::class); $payload = managementCancel($f);
    expect(fn () => $service->cancel($f['owner'], $f['rental'], [...$payload, 'refund_confirmed' => false]))->toThrow(ValidationException::class);
    expect(fn () => $service->cancel($f['owner'], $f['rental'], [...$payload, 'stock_confirmed' => false]))->toThrow(ValidationException::class);
    $r = $service->cancel($f['owner'], $f['rental'], $payload);
    expect($r->status)->toBe('cancelled')->and($r->items->count())->toBe(1)->and($r->total_amount)->toBe(200000)->and($r->histories()->latest('id')->first()->after['refund_amount'])->toBe(200000)->and($f['product']->refresh()->rented_quantity)->toBe(0);
    expect(fn () => $service->cancel($f['owner'], $r, managementCancel($f)))->toThrow(ValidationException::class);
    expect($f['product']->refresh()->rented_quantity)->toBe(0)->and($r->histories()->count())->toBe(2);
});

test('cancellation rolls back stock and status if rental history insert fails', function () {
    $f = managementFixture(); $count = $f['product']->histories()->count();
    RentalHistory::creating(fn () => throw new RuntimeException('Audit failure'));
    expect(fn () => app(RentalManagementService::class)->cancel($f['owner'], $f['rental'], managementCancel($f)))->toThrow(RuntimeException::class);
    expect($f['rental']->refresh()->status)->toBe('active')->and($f['product']->refresh()->rented_quantity)->toBe(2)->and($f['product']->histories()->count())->toBe($count);
});
