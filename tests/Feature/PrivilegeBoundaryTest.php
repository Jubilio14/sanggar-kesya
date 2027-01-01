<?php

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Rental;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\InstitutionService;
use App\Services\RentalService;
use App\Services\UserAccountService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function privilegeFixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    \App\Models\RentalSetting::query()->update(['daily_rate' => 50000]); // Test fixture only.
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Customer security', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya security', 'is_active' => true]);
    $payload = ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid,
        'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18',
        'items' => [['product_ulid' => $product->ulid, 'quantity' => 2]], 'payment_method' => 'cash'];
    return compact('owner', 'cashier', 'customer', 'product', 'payload');
}

test('every privileged route denies cashier requests for existing and unknown public identifiers', function () {
    $f = privilegeFixture();
    $rental = app(RentalService::class)->create($f['owner'], $f['payload']);
    $method = PaymentMethod::where('code', 'cash')->sole();
    $institutions = app(InstitutionService::class);
    $institution = $institutions->save($f['owner'], ['name' => 'Instansi security']);
    $group = $institutions->saveGroup($f['owner'], $institution, ['name' => 'Kelas security']);
    $this->actingAs($f['cashier']);
    // Enumerate the actual route registry, so future admin routes also get tested.
    $keys = ['user' => $f['owner']->ulid, 'product' => $f['product']->ulid,
        'customer' => $f['customer']->ulid, 'paymentMethod' => $method->ulid, 'rental' => $rental->ulid,
        'institution' => $institution->ulid, 'group' => $group->ulid];
    foreach (app('router')->getRoutes() as $route) {
        $name = $route->getName();
        if (! str_starts_with($name ?? '', 'admin.') && ! in_array($name, ['pos.rentals.update', 'pos.rentals.cancel'], true)) continue;
        $parameters = array_intersect_key($keys, array_flip($route->parameterNames()));
        $verb = $route->methods()[0];
        $this->json($verb, route($name, $parameters), [])->assertForbidden();
        if ($parameters !== []) {
            $this->json($verb, route($name, array_map(fn () => (string) Str::ulid(), $parameters)), [])->assertForbidden();
        }
    }
    expect($f['cashier']->fresh()->is_superadmin)->toBeFalse()
        ->and($rental->fresh()->status)->toBe('active')
        ->and($rental->histories()->count())->toBe(1)
        ->and($rental->payments()->count())->toBe(1)
        ->and($f['product']->fresh()->rented_quantity)->toBe(0);
});

test('self profile cannot change another account or inject privileges or credentials', function () {
    $f = privilegeFixture();
    $before = $f['cashier']->getRawOriginal('password');
    $this->actingAs($f['cashier'])->patchJson(route('profile.update'), [
        'name' => 'New cashier name', 'username' => $f['cashier']->username,
        'id' => $f['owner']->id, 'ulid' => $f['owner']->ulid, 'is_superadmin' => true,
        'is_active' => false, 'session_version' => 100, 'password' => 'forged-password',
        'actor_id' => $f['owner']->id,
    ])->assertRedirect();
    $cashier = $f['cashier']->fresh();
    expect($cashier->name)->toBe('New cashier name')->and($cashier->is_superadmin)->toBeFalse()
        ->and($cashier->is_active)->toBeTrue()->and($cashier->session_version)->toBe(1)
        ->and($cashier->getRawOriginal('password'))->toBe($before)
        ->and($cashier->histories()->sole()->actor_id)->toBe($cashier->id)
        ->and($f['owner']->fresh()->name)->toBe($f['owner']->name);
});

test('checkout rejects server owned fields and nested forged prices without any side effects', function () {
    $f = privilegeFixture();
    $this->actingAs($f['cashier']);
    $this->postJson(route('pos.rentals.store'), [...$f['payload'], 'actor_id' => $f['owner']->id, 'request_hash' => null, 'status' => 'completed', 'total_amount' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors(['actor_id', 'request_hash', 'status', 'total_amount']);
    $this->postJson(route('pos.rentals.store'), [...$f['payload'], 'items' => [[...$f['payload']['items'][0], 'unit_price' => 1]]])
        ->assertUnprocessable()->assertJsonValidationErrors('items.0');
    expect(Rental::count())->toBe(0)->and($f['product']->fresh()->rented_quantity)->toBe(0);
    $this->postJson(route('pos.rentals.store'), $f['payload'])->assertCreated()->assertJsonPath('data.total_amount', 100000);
    $rental = Rental::sole();
    expect($rental->created_by)->toBe($f['cashier']->id)->and($rental->histories()->sole()->actor_id)->toBe($f['cashier']->id);
});

test('correction cancellation and return cannot accept fabricated server state or audit identities', function () {
    $f = privilegeFixture();
    $rental = app(RentalService::class)->create($f['cashier'], $f['payload']);
    $base = ['revision' => $rental->histories()->max('id'), 'reason' => 'Security test', 'stock_confirmed' => true];
    $edit = [...$base, 'pickup_date' => $f['payload']['pickup_date'], 'due_date' => $f['payload']['due_date'], 'items' => $f['payload']['items'], 'discount' => 0];
    $this->actingAs($f['owner'])->patchJson(route('pos.rentals.update', $rental), [...$edit, 'total_amount' => 1, 'customer_id' => $f['owner']->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['total_amount', 'customer_id']);
    $this->postJson(route('pos.rentals.cancel', $rental), [...$base, 'no_refund_confirmed' => true, 'refund_confirmed' => true, 'payment_method' => 'cash', 'refund_amount' => 1, 'retained_amount' => 1, 'actor_id' => $f['cashier']->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['refund_amount', 'retained_amount', 'refund_confirmed', 'payment_method', 'actor_id']);
    $this->actingAs($f['cashier'])->postJson(route('pos.rentals.return', $rental), [...$base, 'items' => $f['payload']['items'], 'returned_at' => null, 'late_fee_settlement' => []])
        ->assertUnprocessable()->assertJsonValidationErrors(['returned_at', 'late_fee_settlement']);
    expect($rental->fresh()->status)->toBe('active')->and($rental->histories()->count())->toBe(1)
        ->and($rental->payments()->count())->toBe(1)->and($f['product']->fresh()->rented_quantity)->toBe(0);
});

test('a stale actor cannot execute writes after password reset or promotion', function () {
    $f = privilegeFixture();
    $stale = $f['cashier']->fresh();
    app(UserAccountService::class)->resetPassword($f['owner'], $f['cashier'], 'new-password-security');
    expect(fn () => app(RentalService::class)->create($stale, $f['payload']))->toThrow(AuthorizationException::class);
    expect(fn () => app(CustomerService::class)->createFromPos($stale, ['name' => 'Stale', 'phone' => '081222222222']))->toThrow(AuthorizationException::class);
    app(UserAccountService::class)->setAccess($f['owner'], $f['cashier'], true, true);
    expect(fn () => app(CatalogService::class)->saveProduct($stale, ['name' => 'Stale privilege', 'is_active' => true], $f['product']))->toThrow(AuthorizationException::class);
    expect(Rental::count())->toBe(0)->and(Customer::count())->toBe(1)->and($f['product']->fresh()->total_quantity)->toBe(0);
    app(RentalService::class)->create($f['cashier']->fresh(), $f['payload']);
    expect(Rental::count())->toBe(1);
});

test('pos responses contain business fields but not credentials internal rental keys or request hashes', function () {
    $f = privilegeFixture();
    $rental = app(RentalService::class)->create($f['owner'], $f['payload']);
    $this->actingAs($f['cashier']);
    $customer = $this->getJson(route('pos.customers.index'))->assertOk()->json('data.0');
    expect(array_keys($customer))->toBe(['ulid', 'name', 'phone']);
    $product = $this->getJson(route('pos.products.index'))->assertOk()->json('data.0');
    expect(array_keys($product))->toBe(['ulid', 'name', 'daily_rate_override', 'image_url']);
    $this->get(route('pos.rentals.show', $rental))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('rental.ulid', $rental->ulid)->missing('rental.id')->missing('rental.customer_id')
        ->missing('rental.created_by')->missing('rental.request_hash')->missing('rental.request_id')
        ->missing('rental.items.0.product_id')->missing('auth.user.session_version')->missing('auth.user.password'));
    $this->getJson(route('pos.rentals.show', (string) $rental->id))->assertNotFound();
});
