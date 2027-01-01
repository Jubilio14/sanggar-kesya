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
    \App\Models\RentalSetting::query()->update(['daily_rate' => 50000]); // Test fixture only.
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan Nota', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya Nota', 'is_active' => true]);
    $rental = app(RentalService::class)->create($cashier, ['request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid, 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18', 'items' => [['product_ulid' => $product->ulid, 'quantity' => 4]], 'payment_method' => 'cash']);
    return compact('owner', 'cashier', 'customer', 'product', 'rental');
}

test('receipt template starts with an audited default and only superadmins can manage it', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create();
    expect(ReceiptTemplateHistory::latest('id')->first()->after)->toEqual(ReceiptTemplate::sole()->snapshot());
    $this->actingAs($cashier)->get(route('admin.receipt-template.show'))->assertForbidden();
    $this->patchJson(route('admin.receipt-template.update'), receiptInput())->assertForbidden();
    $this->actingAs($owner)->get(route('admin.receipt-template.show'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/receipt-template/Index')->where('settings.paper_width', 58)->where('settings.layout_mode', 'visual')->where('sample.reference', 'SK-000001')->where('histories.total', 2));
});

test('receipt template changes preserve complete history and reject stale revisions', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $service = app(ReceiptTemplateService::class);
    $service->update($owner, receiptInput(['store_name' => 'Nama pertama']));
    $service->update($owner, receiptInput(['store_name' => 'Nama kedua', 'paper_width' => 80]));
    expect(ReceiptTemplateHistory::count())->toBe(4)->and(ReceiptTemplateHistory::orderBy('id')->get()[2]->after['store_name'])->toBe('Nama pertama');
    expect(fn () => $service->update($owner, receiptInput(['revision' => 1])))->toThrow(ValidationException::class);
    expect(ReceiptTemplate::sole()->revision)->toBe(4);
    expect(fn () => ReceiptTemplateHistory::first()->delete())->toThrow(LogicException::class);
});

test('receipt template rejects unknown variables and missing essential receipt values', function () {
    $owner = User::factory()->create(['is_superadmin' => true]);
    $this->actingAs($owner)->patchJson(route('admin.receipt-template.update'), receiptInput(['body' => '{{ unknown }}']))->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->patchJson(route('admin.receipt-template.update'), receiptInput(['body' => '{{ store_name }}']))->assertUnprocessable()->assertJsonValidationErrors('body');
    expect(ReceiptTemplateHistory::count())->toBe(2);
});

test('receipt uses transaction snapshots and current template with safe escaped text and no mutation', function () {
    $f = receiptFixture();
    $original = $f['rental']->histories()->count();
    app(CustomerService::class)->save($f['owner'], ['name' => 'Nama terbaru', 'phone' => '085555555555'], $f['customer']);
    app(ReceiptTemplateService::class)->update($f['owner'], receiptInput(['store_name' => '<script>alert(1)</script>']));
    $this->actingAs($f['cashier'])->get(route('pos.rentals.receipt', ['rental' => $f['rental'], 'width' => 80]))->assertOk()
        ->assertSee('Pelanggan Nota')->assertDontSee('Nama terbaru')->assertSee('Kebaya Nota')->assertSee('Rp200.000')->assertSee($f['rental']->receiptNumber())->assertDontSee('Template v3')->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)->assertSee('width: 80mm', false)->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('data-reference="'.$f['rental']->ulid.'"', false)->assertSee('receipt-logo', false)->assertSee('receipt-item-name', false)->assertSee('receipt-total', false)->assertDontSee('Denda dibayar')->assertDontSee('Refund');
    expect($f['rental']->histories()->count())->toBe($original)->and($f['product']->refresh()->rented_quantity)->toBe(0);
});

test('receipt requires authentication and rejects unsupported paper widths', function () {
    $f = receiptFixture();
    $url = route('pos.rentals.receipt', ['rental' => $f['rental']]);
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($f['cashier'])->getJson($url.'?width=100')->assertUnprocessable()->assertJsonValidationErrors('width');
});

test('visual receipt preserves the legacy template and saves changes without an audit note', function () {
    $f = receiptFixture();
    $template = ReceiptTemplate::sole();
    $body = $template->body;
    expect($template->layout_mode)->toBe('visual')->and(ReceiptTemplateHistory::oldest('id')->first()->after['body'])->toBe($body);
    $input = receiptInput(['layout_mode' => 'text', 'store_name' => 'Nama Toko']);
    unset($input['reason']);
    $this->actingAs($f['owner'])->patch(route('admin.receipt-template.update'), $input)->assertSessionHasNoErrors();
    expect($template->refresh()->body)->toBe($body)->and($template->layout_mode)->toBe('text')
        ->and($template->histories()->latest('id')->first()->reason)->toBeNull();
    $this->actingAs($f['cashier'])->get(route('pos.rentals.receipt', $f['rental']))
        ->assertSee('Nama Toko')->assertSee($f['rental']->receiptNumber())->assertDontSee('Template v')->assertSee('receipt-legacy', false)->assertDontSee('<img class="receipt-logo"', false);
    $this->actingAs($f['owner'])->patch(route('admin.receipt-template.update'), receiptInput(['layout_mode' => 'visual', 'reason' => '  ']))->assertSessionHasNoErrors();
    expect($template->refresh()->body)->toBe($body)->and($template->histories()->latest('id')->first()->reason)->toBeNull();
    $this->patchJson(route('admin.receipt-template.update'), receiptInput(['layout_mode' => 'invalid']))->assertUnprocessable()->assertJsonValidationErrors('layout_mode');
});

test('visual receipts show actual correction refunds and mark cancelled transactions without inventing a balance', function () {
    $f = receiptFixture();
    $rental = $f['rental'];
    $service = app(\App\Services\RentalManagementService::class);
    $service->update($f['owner'], $rental, [
        'revision' => $rental->histories()->max('id'), 'pickup_date' => '2026-12-16', 'due_date' => '2026-12-18',
        'items' => [['product_ulid' => $f['product']->ulid, 'quantity' => 2]], 'discount' => 0,
        'stock_confirmed' => true, 'expected_total' => 100000, 'payment_confirmed' => true, 'payment_method' => 'cash',
    ]);
    $this->actingAs($f['cashier'])->get(route('pos.rentals.receipt', $rental))->assertOk()->assertSee('Refund')->assertSee('-Rp100.000')->assertSee('Total diterima')->assertSee('Rp100.000')->assertDontSee('Denda dibayar');
    $service->cancel($f['owner'], $rental, ['revision' => $rental->histories()->max('id'), 'stock_confirmed' => true, 'no_refund_confirmed' => true]);
    $this->get(route('pos.rentals.receipt', $rental))->assertOk()->assertSee('TRANSAKSI DIBATALKAN')->assertSee('DIBATALKAN')->assertSee('Rp100.000');
    expect((int) $rental->payments()->sum('amount'))->toBe(100000);
});
