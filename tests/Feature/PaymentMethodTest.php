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
    \App\Models\RentalSetting::query()->update(['daily_rate' => 50000]); // Test fixture only.
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan pembayaran', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya pembayaran', 'is_active' => true]);
    $payload = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => [['product_ulid' => $product->ulid, 'quantity' => 2]], 'payment_method' => $method->code];
    return compact('owner', 'cashier', 'method', 'customer', 'product', 'payload');
}

test('superadmin creates edits deactivates and reactivates methods with independent immutable histories', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner)->post(route('admin.payment-methods.store'), ['name' => ' Bank BCA ', 'sort_order' => 4, 'reason' => 'Tambah']);
    $method = PaymentMethod::where('name', 'Bank BCA')->sole();
    $code = $method->code;
    $this->get(route('admin.payment-methods.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/payment-methods/Index')->where('rows.data.3.ulid', $method->ulid)->where('rows.data.3.sort_order', 4)->where('method', null)->missing('histories'));
    $this->patch(route('admin.payment-methods.update', $method), ['name' => 'BCA', 'sort_order' => 2, 'reason' => 'Ubah nama', 'revision' => paymentMethodRevision($method)])->assertRedirect(route('admin.payment-methods.index'));
    foreach ([false, true] as $active) {
        $this->patch(route('admin.payment-methods.status', $method), ['is_active' => $active, 'reason' => 'Ubah status', 'revision' => paymentMethodRevision($method)])->assertRedirect(route('admin.payment-methods.index'));
    }
    $entries = $method->histories()->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe(['created', 'updated', 'deactivated', 'activated']);
    expect($entries[0]->after['name'])->toBe('Bank BCA')->and($entries[1]->before['sort_order'])->toBe(4)->and($entries[1]->actor_snapshot['username'])->toBe($owner->username)->and($method->refresh()->code)->toBe($code);
    expect(fn () => $entries[0]->delete())->toThrow(LogicException::class);
    $this->get(route('admin.payment-methods.show', $method))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/payment-methods/Index')->where('method.ulid', $method->ulid)->where('method.sort_order', 2)->missing('histories'));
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
    expect($rental->refresh()->payment_method_snapshot['name'])->toBe('Transfer BCA')->and($rental->payments()->sole()->payment_method_snapshot['name'])->toBe('Transfer BCA')->and($f['product']->refresh()->rented_quantity)->toBe(0);
});

test('inactive methods cannot fund adjustments but cancelling needs no payment method', function () {
    $f = paymentMethodFixture(); $method = $f['method'];
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    app(PaymentMethodService::class)->setStatus($f['owner'], $method, ['is_active' => false, 'reason' => 'Tutup', 'revision' => paymentMethodRevision($method)]);
    $manager = app(RentalManagementService::class);
    $base = ['revision' => $rental->histories()->max('id'), 'reason' => 'Koreksi', 'stock_confirmed' => true, 'payment_method' => $method->code];
    $edit = [...$base, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-19', 'items' => [[...$f['payload']['items'][0], 'quantity' => 3]], 'discount' => 0, 'expected_total' => 150000, 'payment_confirmed' => true];
    expect(fn () => $manager->update($f['owner'], $rental, $edit))->toThrow(ValidationException::class);
    $cancel = [...$base, 'no_refund_confirmed' => true];
    expect(fn () => $manager->cancel($f['owner'], $rental, $cancel))->toThrow(ValidationException::class);
    unset($cancel['payment_method']);
    $manager->cancel($f['owner'], $rental, $cancel);
    expect($rental->refresh()->status)->toBe('cancelled')->and((int) $rental->payments()->sum('amount'))->toBe($rental->total_amount)->and($rental->payments()->oldest('id')->first()->payment_method_snapshot['name'])->toBe('Transfer BCA');
});

test('late fee settlement rejects inactive methods and uses a newly configured active method', function () {
    $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
    $f = paymentMethodFixture(true); $method = $f['method'];
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    $service = app(PaymentMethodService::class);
    $service->setStatus($f['owner'], $method, ['is_active' => false, 'reason' => 'Tutup', 'revision' => paymentMethodRevision($method)]);
    $new = $service->save($f['owner'], ['name' => 'Bank baru', 'sort_order' => 1, 'reason' => 'Ganti']);
    $payload = ['revision' => $rental->histories()->max('id'), 'items' => $f['payload']['items'], 'stock_confirmed' => true, 'returned_by_name' => 'Pengembali', 'expected_late_fee' => 20000, 'late_fee_action' => 'pay', 'payment_method' => $method->code, 'payment_confirmed' => true];
    $returns = app(RentalReturnService::class);
    expect(fn () => $returns->complete($f['cashier'], $rental, $payload))->toThrow(ValidationException::class);
    $returns->complete($f['cashier'], $rental, [...$payload, 'payment_method' => $new->code]);
    expect($rental->refresh()->status)->toBe('completed')->and($rental->payments()->where('kind', 'late_fee')->sole()->payment_method_snapshot['name'])->toBe('Bank baru');
});

test('method changes are rolled back if audit persistence fails', function () {
    $f = paymentMethodFixture(); $method = $f['method'];
    $before = PaymentMethod::orderBy('sort_order')->pluck('id')->all();
    Event::listen('eloquent.creating: '.PaymentMethodHistory::class, fn () => throw new RuntimeException('Audit failed'));
    expect(fn () => app(PaymentMethodService::class)->save($f['owner'], ['name' => 'Gagal', 'sort_order' => 4, 'reason' => 'Uji', 'revision' => paymentMethodRevision($method)], $method))->toThrow(RuntimeException::class);
    expect($method->refresh()->name)->toBe('Transfer BCA')->and($method->histories()->count())->toBe(1)
        ->and(PaymentMethod::orderBy('sort_order')->pluck('id')->all())->toBe($before);
});

test('methods append automatically and moving to an occupied rank shifts all other methods', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $service = app(PaymentMethodService::class);
    $this->actingAs($owner);
    $this->get(route('admin.payment-methods.index'))->assertInertia(fn (Assert $p) => $p
        ->where('rows.total', 3)->where('rows.data.0.sort_order', 1)->where('rows.data.2.sort_order', 3));
    $original = PaymentMethod::orderBy('sort_order')->get();
    $this->post(route('admin.payment-methods.store'), ['name' => 'Transfer BCA'])
        ->assertRedirect(route('admin.payment-methods.index'));
    $appended = PaymentMethod::where('name', 'Transfer BCA')->sole();
    expect($appended->sort_order)->toBe(4)->and($appended->histories()->sole()->reason)->toBeNull();
    $oldRevision = paymentMethodRevision($original[0]);

    // An occupied position inserts before the original occupant, not a duplicate rank.
    $new = $service->save($owner, ['name' => 'Debit', 'sort_order' => 1, 'reason' => 'Sisipkan']);
    expect(PaymentMethod::orderBy('sort_order')->pluck('id')->all())->toBe([$new->id, ...$original->pluck('id')->all(), $appended->id])
        ->and(PaymentMethod::orderBy('sort_order')->pluck('sort_order')->all())->toBe([1, 2, 3, 4, 5]);
    $shift = $original[0]->histories()->latest('id')->first();
    expect($shift->actor_id)->toBe($owner->id)->and($shift->before['sort_order'])->toBe(1)->and($shift->after['sort_order'])->toBe(2);
    $this->patchJson(route('admin.payment-methods.update', $original[0]), ['name' => $original[0]->name, 'sort_order' => 3, 'reason' => 'Stale', 'revision' => $oldRevision])
        ->assertUnprocessable()->assertJsonValidationErrors('revision');

    $service->setStatus($owner, $original[1], ['is_active' => false, 'reason' => ' ', 'revision' => paymentMethodRevision($original[1])]);
    $this->patch(route('admin.payment-methods.update', $appended), ['name' => $appended->name, 'sort_order' => 1, 'reason' => 'Paling atas', 'revision' => paymentMethodRevision($appended)])
        ->assertRedirect(route('admin.payment-methods.index'));
    expect(PaymentMethod::orderBy('sort_order')->pluck('id')->all())->toBe([$appended->id, $new->id, ...$original->pluck('id')->all()])
        ->and(PaymentMethod::orderBy('sort_order')->pluck('sort_order')->all())->toBe([1, 2, 3, 4, 5])
        ->and($original[1]->refresh()->is_active)->toBeFalse();

    $service->save($owner, ['name' => $appended->name, 'sort_order' => 5, 'revision' => paymentMethodRevision($appended)], $appended);
    expect(PaymentMethod::orderBy('sort_order')->pluck('id')->all())->toBe([$new->id, ...$original->pluck('id')->all(), $appended->id]);
    $this->actingAs($cashier)->getJson(route('pos.payment-methods.index'))->assertOk()
        ->assertJsonPath('data.0.code', $new->code)->assertJsonCount(4, 'data')->assertJsonMissing(['code' => $original[1]->code]);
});

test('out of range ranks do not change methods or append audit entries', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner);
    $method = PaymentMethod::orderBy('sort_order')->first();
    $before = PaymentMethod::orderBy('sort_order')->pluck('id')->all();
    $count = PaymentMethodHistory::count();
    foreach ([0, -1, 1.5, 5, 10000] as $position) {
        $this->postJson(route('admin.payment-methods.store'), ['name' => 'Invalid', 'sort_order' => $position, 'reason' => 'Uji'])
            ->assertUnprocessable()->assertJsonValidationErrors('sort_order');
    }
    $this->patchJson(route('admin.payment-methods.update', $method), ['name' => 'Tidak berubah', 'sort_order' => 4, 'reason' => 'Uji', 'revision' => paymentMethodRevision($method)])
        ->assertUnprocessable()->assertJsonValidationErrors('sort_order');
    expect(PaymentMethod::orderBy('sort_order')->pluck('id')->all())->toBe($before)->and(PaymentMethodHistory::count())->toBe($count);
});

test('legacy duplicate payment positions normalize deterministically without removing prior audit', function () {
    PaymentMethod::query()->update(['sort_order' => 100]);
    $before = PaymentMethod::orderBy('sort_order')->orderBy('name')->orderBy('id')->pluck('id')->all();
    $oldHistory = PaymentMethodHistory::pluck('id')->all();
    $migration = require database_path('migrations/2026_12_30_000018_normalize_payment_method_positions.php');
    $migration->up();
    $migration->up();
    expect(PaymentMethod::orderBy('sort_order')->pluck('id')->all())->toBe($before)
        ->and(PaymentMethod::orderBy('sort_order')->pluck('sort_order')->all())->toBe([1, 2, 3])
        ->and(PaymentMethodHistory::count())->toBe(count($oldHistory) + 3)
        ->and(PaymentMethodHistory::whereIn('id', $oldHistory)->count())->toBe(count($oldHistory));
    $last = PaymentMethodHistory::latest('id')->first();
    expect($last->actor_id)->toBeNull()->and($last->before['sort_order'])->toBe(100)->and($last->after['sort_order'])->toBe(3);
});
