<?php

use App\Models\PaymentMethod;
use App\Models\PaymentMethodHistory;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\PaymentMethodService;
use App\Services\RentalManagementService;
use App\Services\RentalReturnService;
use App\Services\RentalService;
use App\Services\RentalSettingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function paymentMethodRevision(PaymentMethod $method): int
{
    return (int) $method->histories()->max('id');
}

function paymentMethodFixture(bool $lateFee = false): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    if ($lateFee) app(RentalSettingService::class)->update($owner, ['revision' => 1, 'late_fee_enabled' => true, 'late_fee_mode' => 'transaction', 'late_fee_rate' => 10000, 'reason' => 'Uji denda']);
    $method = app(PaymentMethodService::class)->save($owner, ['name' => 'Transfer BCA', 'sort_order' => 1, 'reason' => 'Metode baru']);
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan pembayaran', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya pembayaran', 'rental_price' => 50000, 'total_quantity' => 5, 'is_active' => true]);
    $payload = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => [['product_ulid' => $product->ulid, 'quantity' => 1]], 'payment_method' => $method->code];
    return compact('owner', 'cashier', 'method', 'customer', 'product', 'payload');
}

test('superadmin creates edits deactivates and reactivates methods with independent immutable histories', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner)->post(route('admin.payment-methods.store'), ['name' => ' Bank BCA ', 'sort_order' => 5, 'reason' => 'Tambah']);
    $method = PaymentMethod::where('name', 'Bank BCA')->sole();
    $code = $method->code;
    $this->get(route('admin.payment-methods.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/payment-methods/Index')->where('rows.data.0.ulid', $method->ulid));
    $this->patch(route('admin.payment-methods.update', $method), ['name' => 'BCA', 'sort_order' => 2, 'reason' => 'Ubah nama', 'revision' => paymentMethodRevision($method)])->assertRedirect(route('admin.payment-methods.show', $method));
    foreach ([false, true] as $active) {
        $this->patch(route('admin.payment-methods.status', $method), ['is_active' => $active, 'reason' => 'Ubah status', 'revision' => paymentMethodRevision($method)])->assertRedirect(route('admin.payment-methods.show', $method));
    }
    $entries = $method->histories()->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe(['created', 'updated', 'deactivated', 'activated']);
    expect($entries[0]->after['name'])->toBe('Bank BCA')->and($entries[1]->before['sort_order'])->toBe(5)->and($entries[1]->actor_snapshot['username'])->toBe($owner->username)->and($method->refresh()->code)->toBe($code);
    expect(fn () => $entries[0]->delete())->toThrow(LogicException::class);
    $this->get(route('admin.payment-methods.show', $method))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/payment-methods/Show')->where('histories.total', 4));
});

test('payment method mutations reject cashier inactive actors duplicate names injected codes and stale revisions', function () {
    $f = paymentMethodFixture(); $method = $f['method']; $service = app(PaymentMethodService::class);
    $data = ['name' => 'Baru', 'sort_order' => 3, 'reason' => 'Uji'];
    $this->actingAs($f['cashier'])->get(route('admin.payment-methods.index'))->assertForbidden();
    $this->postJson(route('admin.payment-methods.store'), $data)->assertForbidden();
    expect(fn () => $service->save($f['cashier'], $data))->toThrow(AuthorizationException::class);
    expect(fn () => $service->save(User::factory()->create(['is_superadmin' => true, 'is_active' => false]), $data))->toThrow(AuthorizationException::class);
    $this->actingAs($f['owner'])->postJson(route('admin.payment-methods.store'), [...$data, 'name' => 'Tunai'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson(route('admin.payment-methods.store'), [...$data, 'code' => 'cash'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $rev = paymentMethodRevision($method);
    $service->save($f['owner'], [...$data, 'revision' => $rev], $method);
    expect(fn () => $service->setStatus($f['owner'], $method, ['is_active' => false, 'revision' => $rev, 'reason' => 'Stale']))->toThrow(ValidationException::class);
    expect($method->refresh()->is_active)->toBeTrue()->and($method->histories()->count())->toBe(2);
});

test('checkout and lookup use active sorted methods while exact retries preserve snapshots', function () {
    $f = paymentMethodFixture(); $method = $f['method']; $service = app(PaymentMethodService::class);
    $this->actingAs($f['cashier'])->getJson(route('pos.payment-methods.index'))->assertOk()->assertJsonPath('data.0.code', $method->code);
    $this->postJson(route('pos.rentals.store'), $f['payload'])->assertCreated();
    $rental = \App\Models\Rental::sole();
    $service->save($f['owner'], ['name' => 'BCA Baru', 'sort_order' => 2, 'reason' => 'Ubah', 'revision' => paymentMethodRevision($method)], $method);
    $service->setStatus($f['owner'], $method, ['is_active' => false, 'reason' => 'Tutup', 'revision' => paymentMethodRevision($method)]);
    $this->getJson(route('pos.payment-methods.index'))->assertOk()->assertJsonMissing(['code' => $method->code]);
    $this->postJson(route('pos.rentals.store'), [...$f['payload'], 'request_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    $this->postJson(route('pos.rentals.store'), $f['payload'])->assertOk();
    expect($rental->refresh()->payment_method_snapshot['name'])->toBe('Transfer BCA')->and($rental->payments()->sole()->payment_method_snapshot['name'])->toBe('Transfer BCA')->and($f['product']->refresh()->rented_quantity)->toBe(1);
});

test('inactive methods cannot fund adjustments or refunds but other active methods remain usable', function () {
    $f = paymentMethodFixture(); $method = $f['method'];
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    app(PaymentMethodService::class)->setStatus($f['owner'], $method, ['is_active' => false, 'reason' => 'Tutup', 'revision' => paymentMethodRevision($method)]);
    $manager = app(RentalManagementService::class);
    $base = ['revision' => $rental->histories()->max('id'), 'reason' => 'Koreksi', 'stock_confirmed' => true, 'payment_method' => $method->code];
    $edit = [...$base, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-19', 'items' => $f['payload']['items'], 'discount' => 0, 'expected_total' => 150000, 'payment_confirmed' => true];
    expect(fn () => $manager->update($f['owner'], $rental, $edit))->toThrow(ValidationException::class);
    $cancel = [...$base, 'refund_confirmed' => true];
    expect(fn () => $manager->cancel($f['owner'], $rental, $cancel))->toThrow(ValidationException::class);
    $manager->cancel($f['owner'], $rental, [...$cancel, 'payment_method' => 'cash']);
    expect($rental->refresh()->status)->toBe('cancelled')->and((int) $rental->payments()->sum('amount'))->toBe(0)->and($rental->payments()->oldest('id')->first()->payment_method_snapshot['name'])->toBe('Transfer BCA');
});

test('late fee settlement rejects inactive methods and uses a newly configured active method', function () {
    $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
    $f = paymentMethodFixture(true); $method = $f['method'];
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    $service = app(PaymentMethodService::class);
    $service->setStatus($f['owner'], $method, ['is_active' => false, 'reason' => 'Tutup', 'revision' => paymentMethodRevision($method)]);
    $new = $service->save($f['owner'], ['name' => 'Bank baru', 'sort_order' => 0, 'reason' => 'Ganti']);
    $payload = ['revision' => $rental->histories()->max('id'), 'items' => $f['payload']['items'], 'stock_confirmed' => true, 'expected_late_fee' => 20000, 'late_fee_action' => 'pay', 'payment_method' => $method->code, 'payment_confirmed' => true];
    $returns = app(RentalReturnService::class);
    expect(fn () => $returns->complete($f['cashier'], $rental, $payload))->toThrow(ValidationException::class);
    $returns->complete($f['cashier'], $rental, [...$payload, 'payment_method' => $new->code]);
    expect($rental->refresh()->status)->toBe('completed')->and($rental->payments()->where('kind', 'late_fee')->sole()->payment_method_snapshot['name'])->toBe('Bank baru');
});

test('method changes are rolled back if audit persistence fails', function () {
    $f = paymentMethodFixture(); $method = $f['method'];
    Event::listen('eloquent.creating: '.PaymentMethodHistory::class, fn () => throw new RuntimeException('Audit failed'));
    expect(fn () => app(PaymentMethodService::class)->save($f['owner'], ['name' => 'Gagal', 'sort_order' => 9, 'reason' => 'Uji', 'revision' => paymentMethodRevision($method)], $method))->toThrow(RuntimeException::class);
    expect($method->refresh()->name)->toBe('Transfer BCA')->and($method->histories()->count())->toBe(1);
});
