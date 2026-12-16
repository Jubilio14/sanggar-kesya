<?php

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductHistory;
use App\Models\Rental;
use App\Models\RentalHistory;
use App\Models\RentalItem;
use App\Models\RentalSetting;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\RentalService;
use App\Services\RentalStockService;
use App\Support\RentalAuditSnapshot;
use App\Support\RentalData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function rentalFoundationFixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create(['name' => 'Kasir Awal']);
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Putri', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya', 'rental_price' => 50000, 'total_quantity' => 5, 'is_active' => true]);
    return compact('owner', 'cashier', 'customer', 'product');
}

function rentalFoundationPayload(array $fixture, array $overrides = []): array
{
    return array_replace([
        'request_id' => (string) Str::uuid(), 'customer_ulid' => $fixture['customer']->ulid,
        'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18',
        'items' => [['product_ulid' => $fixture['product']->ulid, 'quantity' => 2]],
        'payment_method' => 'cash',
    ], $overrides);
}

test('active cashier can create a customer in POS with history but cannot edit admin master', function () {
    $cashier = User::factory()->create();
    $data = ['name' => 'Pelanggan Kasir', 'phone' => '+62 812-3456-7890', 'notes' => 'Internal'];
    $this->actingAs($cashier)->postJson(route('pos.customers.store'), $data)->assertCreated()
        ->assertJsonPath('data.phone', '081234567890')->assertJsonMissingPath('data.id')->assertJsonMissingPath('data.notes');
    $customer = Customer::where('name', 'Pelanggan Kasir')->sole();
    expect($customer->histories()->sole()->actor_id)->toBe($cashier->id);
    $this->patchJson(route('admin.customers.update', $customer), $data)->assertForbidden();
    $this->postJson(route('pos.customers.store'), [...$data, 'is_active' => false])->assertUnprocessable();
});

test('POS customer search only exposes minimal active customer identities', function () {
    $f = rentalFoundationFixture();
    $inactive = app(CustomerService::class)->save($f['owner'], ['name' => 'Putri Lama', 'phone' => '081234567890']);
    app(CustomerService::class)->setStatus($f['owner'], $inactive, ['is_active' => false, 'reason' => 'Uji']);
    $this->actingAs($f['cashier'])->getJson(route('pos.customers.index', ['search' => '+62 812-3456']))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.ulid', $f['customer']->ulid)
        ->assertJsonMissingPath('data.0.notes')->assertJsonMissingPath('data.0.address');
});

test('POS lookup endpoints require active authentication', function () {
    $this->getJson(route('pos.customers.index'))->assertUnauthorized();
    $this->getJson(route('pos.products.index'))->assertUnauthorized();
    $this->getJson(route('pos.payment-methods.index'))->assertUnauthorized();
    $this->postJson(route('pos.rentals.store'), [])->assertUnauthorized();
    $this->actingAs(User::factory()->create(['is_active' => false]))->getJson(route('pos.customers.index'))->assertUnauthorized();
});

test('default payment methods have system creation history and product lookup excludes unavailable items', function () {
    $f = rentalFoundationFixture();
    $catalog = app(CatalogService::class);
    $catalog->saveProduct($f['owner'], ['name' => 'Kosong', 'rental_price' => 10000, 'total_quantity' => 0, 'is_active' => true]);
    $catalog->saveProduct($f['owner'], ['name' => 'Nonaktif', 'rental_price' => 10000, 'total_quantity' => 3, 'is_active' => false]);
    $this->actingAs($f['cashier'])->getJson(route('pos.products.index'))->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.available_quantity', 5)->assertJsonMissingPath('data.0.id');
    $this->getJson(route('pos.payment-methods.index'))->assertOk()->assertJsonCount(3, 'data');
    expect(PaymentMethod::count())->toBe(3);
    $history = PaymentMethod::where('code', 'cash')->sole()->histories()->sole();
    expect($history->action)->toBe('created')->and($history->actor_id)->toBeNull();
    expect(fn () => $history->delete())->toThrow(LogicException::class);
});

test('rental creation calculates daily price and atomically records stock and transaction history', function () {
    $f = rentalFoundationFixture();
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), rentalFoundationPayload($f))
        ->assertCreated()->assertJsonPath('data.subtotal', 200000)->assertJsonPath('data.billable_days', 2)->assertJsonPath('data.pricing_mode', 'daily')
        ->assertJsonPath('data.total_amount', 200000)->assertJsonMissingPath('data.id')->assertJsonMissingPath('data.request_hash');
    $rental = Rental::sole();
    expect($f['product']->refresh()->rented_quantity)->toBe(2)->and($f['product']->available_quantity)->toBe(3);
    expect($rental->items()->sole()->unit_price)->toBe(50000)->and($rental->paid_at)->not->toBeNull();
    $entry = $rental->histories()->sole();
    expect($entry->action)->toBe('created')->and($entry->before)->toBeNull()->and($entry->after['items'][0]['unit_price'])->toBe(50000)
        ->and($entry->after['pricing_mode'])->toBe('daily')->and($entry->after['billable_days'])->toBe(2)->and($entry->after['subtotal'])->toBe(200000);
    $stock = $f['product']->histories()->latest('id')->first();
    expect($stock->rental_id)->toBe($rental->id)->and($stock->before['rented_quantity'])->toBe(0)->and($stock->after['rented_quantity'])->toBe(2);
});

test('daily rental and sponsor discount are computed on server and same day is one day', function () {
    $f = rentalFoundationFixture();
    $service = app(RentalService::class);
    $rental = $service->create($f['cashier'], rentalFoundationPayload($f, ['pricing_mode' => 'daily', 'discount' => 200000, 'discount_reason' => 'Sponsor', 'payment_method' => null]));
    expect($rental->billable_days)->toBe(2)->and($rental->subtotal)->toBe(200000)->and($rental->total_amount)->toBe(0)->and($rental->paid_at)->toBeNull();
    $sameDay = $service->create($f['cashier'], rentalFoundationPayload($f, ['pricing_mode' => 'daily', 'due_date' => '2026-12-16']));
    expect($sameDay->billable_days)->toBe(1)->and($sameDay->total_amount)->toBe(100000);
});

test('duplicate submission returns same rental without double allocating stock and rejects changed payload', function () {
    $f = rentalFoundationFixture();
    $payload = rentalFoundationPayload($f);
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), $payload)->assertCreated();
    $rental = Rental::sole();
    $this->postJson(route('pos.rentals.store'), $payload)->assertOk()->assertJsonPath('data.ulid', $rental->ulid);
    $this->postJson(route('pos.rentals.store'), [...$payload, 'notes' => 'Different'])->assertUnprocessable()->assertJsonValidationErrors('request_id');
    expect(Rental::count())->toBe(1)->and($f['product']->refresh()->rented_quantity)->toBe(2)->and($rental->histories()->count())->toBe(1);
});

test('server rejects client prices duplicate lines invalid dates and invalid discounts', function () {
    $f = rentalFoundationFixture();
    $this->actingAs($f['cashier']);
    $base = rentalFoundationPayload($f);
    $this->postJson(route('pos.rentals.store'), [...$base, 'total_amount' => 1])->assertUnprocessable()->assertJsonValidationErrors('total_amount');
    $this->postJson(route('pos.rentals.store'), [...$base, 'items' => [[...$base['items'][0], 'unit_price' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('items.0');
    $this->postJson(route('pos.rentals.store'), [...$base, 'items' => [$base['items'][0], $base['items'][0]]])->assertUnprocessable();
    $this->postJson(route('pos.rentals.store'), [...$base, 'due_date' => '2026-12-15'])->assertUnprocessable()->assertJsonValidationErrors('due_date');
    $this->postJson(route('pos.rentals.store'), [...$base, 'due_date' => '2028-12-16'])->assertUnprocessable()->assertJsonValidationErrors('due_date');
    $this->postJson(route('pos.rentals.store'), [...$base, 'discount' => 200001])->assertUnprocessable()->assertJsonValidationErrors('discount');
    $this->postJson(route('pos.rentals.store'), [...$base, 'discount' => 500])->assertUnprocessable()->assertJsonValidationErrors('discount_reason');
    $this->postJson(route('pos.rentals.store'), [...$base, 'payment_method' => null])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    $this->postJson(route('pos.rentals.store'), [...$base, 'payment_method' => 'unknown'])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    expect(Rental::count())->toBe(0)->and($f['product']->refresh()->rented_quantity)->toBe(0);
});

test('rental service rejects overselling after earlier allocation', function () {
    $f = rentalFoundationFixture();
    $service = app(RentalService::class);
    $service->create($f['cashier'], rentalFoundationPayload($f, ['items' => [['product_ulid' => $f['product']->ulid, 'quantity' => 4]]]));
    expect(fn () => $service->create($f['cashier'], rentalFoundationPayload($f)))->toThrow(ValidationException::class);
    expect($f['product']->refresh()->rented_quantity)->toBe(4)->and(Rental::count())->toBe(1);
});

test('inactive customers products and stale inactive actors cannot create rentals', function () {
    $f = rentalFoundationFixture();
    $service = app(RentalService::class);
    app(CustomerService::class)->setStatus($f['owner'], $f['customer'], ['is_active' => false, 'reason' => 'Uji']);
    expect(fn () => $service->create($f['cashier'], rentalFoundationPayload($f)))->toThrow(ValidationException::class);
    app(CustomerService::class)->setStatus($f['owner'], $f['customer'], ['is_active' => true, 'reason' => 'Uji']);
    app(CatalogService::class)->saveProduct($f['owner'], ['name' => 'Kebaya', 'rental_price' => 50000, 'is_active' => false], $f['product']);
    expect(fn () => $service->create($f['cashier'], rentalFoundationPayload($f)))->toThrow(ValidationException::class);
    User::whereKey($f['cashier']->id)->update(['is_active' => false]);
    expect(fn () => $service->create($f['cashier'], rentalFoundationPayload($f)))->toThrow(AuthorizationException::class);
    expect(fn () => app(CustomerService::class)->createFromPos($f['cashier'], ['name' => 'Uji', 'phone' => '081234567890']))->toThrow(AuthorizationException::class);
    expect(Rental::count())->toBe(0);
});

test('rental preserves historical customer product price and actor identity when master changes', function () {
    $f = rentalFoundationFixture();
    $rental = app(RentalService::class)->create($f['cashier'], rentalFoundationPayload($f));
    app(CustomerService::class)->save($f['owner'], ['name' => 'Nama Baru', 'phone' => '081234567890'], $f['customer']);
    app(CatalogService::class)->saveProduct($f['owner'], ['name' => 'Kebaya Baru', 'rental_price' => 90000, 'is_active' => true], $f['product']);
    $f['cashier']->update(['name' => 'Kasir Baru']);
    expect($rental->refresh()->customer_snapshot['name'])->toBe('Putri')
        ->and($rental->items()->sole()->product_snapshot['name'])->toBe('Kebaya')
        ->and($rental->items()->sole()->unit_price)->toBe(50000)
        ->and($rental->histories()->sole()->actor_snapshot['name'])->toBe('Kasir Awal');
    expect($f['product']->histories()->count())->toBe(3);
});

test('rental history is append-only and rental hard delete cannot erase its history', function () {
    $f = rentalFoundationFixture();
    $rental = app(RentalService::class)->create($f['cashier'], rentalFoundationPayload($f));
    $entry = $rental->histories()->sole();
    expect(fn () => $entry->update(['action' => 'forged']))->toThrow(LogicException::class);
    expect(fn () => $entry->delete())->toThrow(LogicException::class);
    expect(fn () => $rental->delete())->toThrow(QueryException::class);
    expect($rental->histories()->count())->toBe(1);
});

test('failure to write final rental history rolls back rental items allocated stock and stock history', function () {
    $f = rentalFoundationFixture();
    Event::listen('eloquent.creating: '.RentalHistory::class, function () {
        throw new RuntimeException('Simulated rental audit failure');
    });
    try {
        expect(fn () => app(RentalService::class)->create($f['cashier'], rentalFoundationPayload($f)))->toThrow(RuntimeException::class, 'Simulated rental audit failure');
    } finally {
        Event::forget('eloquent.creating: '.RentalHistory::class);
    }
    expect(Rental::count())->toBe(0)->and(RentalItem::count())->toBe(0)->and(RentalHistory::count())->toBe(0)
        ->and($f['product']->refresh()->rented_quantity)->toBe(0)->and($f['product']->histories()->count())->toBe(1);
});

test('failure to write product allocation history rolls back all rental mutations', function () {
    $f = rentalFoundationFixture();
    Event::listen('eloquent.creating: '.ProductHistory::class, function () {
        throw new RuntimeException('Simulated stock audit failure');
    });
    try {
        expect(fn () => app(RentalService::class)->create($f['cashier'], rentalFoundationPayload($f)))->toThrow(RuntimeException::class, 'Simulated stock audit failure');
    } finally {
        Event::forget('eloquent.creating: '.ProductHistory::class);
    }
    expect(Rental::count())->toBe(0)->and(RentalItem::count())->toBe(0)->and($f['product']->refresh()->rented_quantity)->toBe(0);
});

test('new rental cannot use legacy fixed pricing through HTTP or direct service calls', function () {
    $f = rentalFoundationFixture();
    $payload = rentalFoundationPayload($f, ['pricing_mode' => 'fixed']);
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('pricing_mode');
    expect(fn () => app(RentalService::class)->create($f['cashier'], $payload))->toThrow(ValidationException::class);
    expect(Rental::count())->toBe(0)->and(RentalHistory::count())->toBe(0)
        ->and($f['product']->refresh()->rented_quantity)->toBe(0)->and($f['product']->histories()->count())->toBe(1);
});

test('exact legacy fixed request can be replayed without repricing or rewriting history', function () {
    $f = rentalFoundationFixture();
    $payload = rentalFoundationPayload($f, ['pricing_mode' => 'fixed']);
    // Seed a pre-upgrade transaction directly, bypassing the new creation policy.
    $rental = DB::transaction(function () use ($f, $payload) {
        $payment = PaymentMethod::where('code', 'cash')->sole();
        $data = RentalData::canonical($payload);
        $stock = app(RentalStockService::class);
        $products = $stock->lockAvailable($data['items']);
        $rental = Rental::create([
            'customer_id' => $f['customer']->id, 'customer_snapshot' => $f['customer']->only(['ulid', 'name', 'phone']),
            'created_by' => $f['cashier']->id, 'request_id' => $payload['request_id'],
            'request_hash' => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)),
            'pickup_date' => $data['pickup_date'], 'due_date' => $data['due_date'], 'pricing_mode' => 'fixed', 'billable_days' => 1,
            'status' => 'active', 'subtotal' => 100000, 'discount' => 0, 'total_amount' => 100000,
            'payment_method_id' => $payment->id, 'payment_method_snapshot' => $payment->only(['ulid', 'code', 'name']), 'paid_at' => now(),
            'late_fee_snapshot' => RentalSetting::sole()->snapshot(),
        ]);
        $lines = [['product_id' => $f['product']->id, 'product_snapshot' => $f['product']->only(['ulid', 'name']), 'quantity' => 2, 'unit_price' => 50000, 'line_total' => 100000]];
        $rental->items()->createMany($lines);
        $stock->allocate($rental, $f['cashier'], $lines, $products);
        $rental->load('items')->histories()->create([
            'actor_id' => $f['cashier']->id, 'actor_snapshot' => $f['cashier']->only(['ulid', 'name', 'username']),
            'action' => 'created', 'before' => null, 'after' => RentalAuditSnapshot::capture($rental),
        ]);
        return $rental;
    });
    $history = $rental->histories()->sole()->getRawOriginal('after');
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.store'), $payload)->assertOk()
        ->assertJsonPath('data.ulid', $rental->ulid)->assertJsonPath('data.pricing_mode', 'fixed')->assertJsonPath('data.total_amount', 100000);
    $this->postJson(route('pos.rentals.store'), [...$payload, 'notes' => 'Changed'])->assertUnprocessable()->assertJsonValidationErrors('request_id');
    expect($rental->refresh()->billable_days)->toBe(1)->and($rental->total_amount)->toBe(100000)
        ->and($rental->histories()->sole()->getRawOriginal('after'))->toBe($history)
        ->and($f['product']->refresh()->rented_quantity)->toBe(2)->and($f['product']->histories()->count())->toBe(2);
});
