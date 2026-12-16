<?php

use App\Models\ReceiptTemplate;
use App\Models\ReceiptTemplateHistory;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\ReceiptTemplateService;
use App\Services\RentalService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function receiptInput(array $overrides = []): array
{
    return array_replace(ReceiptTemplate::sole()->snapshot(), ['reason' => 'Penyesuaian nota'], $overrides);
}

function receiptFixture(): array
{
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan Nota', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya Nota', 'rental_price' => 50000, 'total_quantity' => 5, 'is_active' => true]);
    $rental = app(RentalService::class)->create($cashier, ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => [['product_ulid' => $product->ulid, 'quantity' => 2]], 'payment_method' => 'cash']);
    return compact('owner', 'cashier', 'customer', 'product', 'rental');
}

test('receipt template starts with an audited default and only superadmins can manage it', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    expect(ReceiptTemplateHistory::sole()->after)->toEqual(ReceiptTemplate::sole()->snapshot());
    $this->actingAs($cashier)->get(route('admin.receipt-template.show'))->assertForbidden();
    $this->patchJson(route('admin.receipt-template.update'), receiptInput())->assertForbidden();
    $this->actingAs($owner)->get(route('admin.receipt-template.show'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/receipt-template/Index')->where('settings.paper_width', 58)->where('histories.total', 1));
});

test('receipt template changes preserve complete history and reject stale revisions', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $service = app(ReceiptTemplateService::class);
    $service->update($owner, receiptInput(['store_name' => 'Nama pertama']));
    $service->update($owner, receiptInput(['store_name' => 'Nama kedua', 'paper_width' => 80]));
    expect(ReceiptTemplateHistory::count())->toBe(3)->and(ReceiptTemplateHistory::orderBy('id')->get()[1]->after['store_name'])->toBe('Nama pertama');
    expect(fn () => $service->update($owner, receiptInput(['revision' => 1])))->toThrow(ValidationException::class);
    expect(ReceiptTemplate::sole()->revision)->toBe(3);
    expect(fn () => ReceiptTemplateHistory::first()->delete())->toThrow(LogicException::class);
});

test('receipt template rejects unknown variables and missing essential receipt values', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner)->patchJson(route('admin.receipt-template.update'), receiptInput(['body' => '{{ unknown }}']))->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->patchJson(route('admin.receipt-template.update'), receiptInput(['body' => '{{ store_name }}']))->assertUnprocessable()->assertJsonValidationErrors('body');
    expect(ReceiptTemplateHistory::count())->toBe(1);
});

test('receipt uses transaction snapshots and current template with safe escaped text and no mutation', function () {
    $f = receiptFixture();
    $original = $f['rental']->histories()->count();
    app(CustomerService::class)->save($f['owner'], ['name' => 'Nama terbaru', 'phone' => '085555555555'], $f['customer']);
    app(ReceiptTemplateService::class)->update($f['owner'], receiptInput(['store_name' => '<script>alert(1)</script>']));
    $this->actingAs($f['cashier'])->get(route('pos.rentals.receipt', ['rental' => $f['rental'], 'width' => 80]))->assertOk()
        ->assertSee('Pelanggan Nota')->assertDontSee('Nama terbaru')->assertSee('Kebaya Nota')->assertSee('Rp200.000')->assertSee('Template v2')->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)->assertSee('width: 80mm', false)->assertHeader('Referrer-Policy', 'no-referrer');
    expect($f['rental']->histories()->count())->toBe($original)->and($f['product']->refresh()->rented_quantity)->toBe(2);
});

test('receipt requires authentication and rejects unsupported paper widths', function () {
    $f = receiptFixture();
    $url = route('pos.rentals.receipt', ['rental' => $f['rental']]);
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($f['cashier'])->getJson($url.'?width=100')->assertUnprocessable()->assertJsonValidationErrors('width');
});
