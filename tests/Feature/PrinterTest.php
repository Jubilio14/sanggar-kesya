<?php

use App\Models\ReceiptTemplate;
use App\Models\ReceiptTemplateHistory;
use App\Models\User;

test('printer settings require an active authenticated user', function () {
    $url = route('pos.printer.show');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['is_active' => false]))->get($url)->assertRedirect(route('login'));
    $response = $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertSee('Pengaturan Printer')->assertSee('BUKAN TRANSAKSI')->assertSee('printer-page.js');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('printer test page uses template paper width without changing business records', function () {
    $before = ReceiptTemplate::sole()->snapshot();
    $histories = ReceiptTemplateHistory::count();
    $this->actingAs(User::factory()->create(['is_superadmin' => true]))->get(route('pos.printer.show'))->assertOk()->assertSee('data-width="'.$before['paper_width'].'"', false);
    expect(ReceiptTemplate::sole()->snapshot())->toEqual($before)->and(ReceiptTemplateHistory::count())->toBe($histories);
});
