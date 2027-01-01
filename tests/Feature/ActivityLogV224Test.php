<?php

use App\Models\Rental;
use App\Models\RentalSetting;
use App\Models\User;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\InstitutionService;
use App\Services\SessionActivityService;
use App\Services\UserAccountService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('successful login and explicit logout are recorded once without credentials', function () {
    $cashier = User::factory()->create(['name' => 'Kasir awal']);
    $this->post(route('login.store'), ['username' => $cashier->username, 'password' => 'wrong-password']);
    $this->assertGuest();
    $this->assertDatabaseCount('session_activity_logs', 0);
    $this->post(route('login.store'), ['username' => $cashier->username, 'password' => 'password'])
        ->assertRedirect(route('pos.dashboard'));
    $this->assertAuthenticatedAs($cashier);
    $this->get(route('session.status'))->assertOk();
    $this->assertDatabaseCount('session_activity_logs', 1);
    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->assertGuest();
    expect(DB::table('session_activity_logs')->orderBy('id')->pluck('action')->all())->toBe(['login', 'logout']);
    foreach (DB::table('session_activity_logs')->get() as $entry) {
        expect($entry->actor_id)->toEqual($cashier->id)
            ->and(json_decode($entry->actor_snapshot, true))->toEqual($cashier->only(['ulid', 'name', 'username']));
    }
});

test('activity log combines successful checkout settlement and return with old history and WIB filters', function () {
    $this->travelTo(Carbon::parse('2027-01-01 23:59:00', 'Asia/Jakarta'));
    $owner = User::factory()->create(['is_superadmin' => true]);
    $cashier = User::factory()->create(['name' => 'Kasir A']);
    RentalSetting::query()->update(['daily_rate' => 40000]);
    $customer = app(CustomerService::class)->save($owner, ['name' => 'Pelanggan log', 'phone' => '081234567890']);
    $product = app(CatalogService::class)->saveProduct($owner, ['name' => 'Kebaya log', 'is_active' => true]);

    $this->actingAs($cashier);
    $payload = [
        'request_id' => (string) Str::uuid(), 'customer_ulid' => $customer->ulid,
        'pricing_mode' => 'unit', 'picked_up_by_name' => 'Ayu', 'transaction_rate' => 40000,
        'pickup_date' => '2027-01-01', 'due_date' => '2027-01-02',
        'items' => [['product_ulid' => $product->ulid, 'quantity' => 2]],
        'payment_mode' => 'dp', 'dp_amount' => 30000, 'payment_method' => 'transfer',
    ];
    $this->postJson(route('pos.rentals.store'), [...$payload, 'picked_up_by_name' => ''])->assertUnprocessable();
    $this->postJson(route('pos.rentals.store'), $payload)->assertCreated();
    $this->postJson(route('pos.rentals.store'), $payload)->assertOk();
    $rental = Rental::sole();
    $this->travelTo(Carbon::parse('2027-01-02 00:01:00', 'Asia/Jakarta'));
    $this->actingAs($cashier);
    $return = [
        'revision' => $rental->histories()->max('id'), 'stock_confirmed' => true,
        'items' => [['item_ulid' => $rental->items()->sole()->ulid, 'quantity' => 2]],
        'expected_balance' => 50000, 'settlement_method' => 'transfer', 'settlement_confirmed' => true,
    ];
    $this->postJson(route('pos.rentals.return', $rental), $return)->assertUnprocessable();
    $this->post(route('pos.rentals.return', $rental), [...$return, 'returned_by_name' => 'Bima'])->assertRedirect();
    $this->postJson(route('pos.rentals.return', $rental), [...$return, 'returned_by_name' => 'Bima'])->assertUnprocessable();
    // Changing a display name later does not change the historical actor.
    $cashier->update(['name' => 'Kasir B']);

    $this->actingAs($owner)->get(route('admin.activity-log.index', ['type' => 'rental', 'user' => $cashier->ulid]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/activity-log/Index')
            ->where('rows.total', 3)->where('rows.data.0.action', 'returned')->where('rows.data.1.action', 'settled')
            ->where('rows.data.2.action', 'created')->where('rows.data.0.actor_name', 'Kasir A')
            ->where('rows.data.0.subject', $rental->receiptNumber())
            ->where('rows.data.0.date', '2027-01-02')->where('rows.data.2.date', '2027-01-01')
            ->where('rows.data.0.detail_url', route('admin.rentals.index', ['search' => $rental->receiptNumber(), 'detail' => $rental->ulid]))
        );
    $this->get(route('admin.activity-log.index', ['type' => 'rental', 'from' => '2027-01-01', 'to' => '2027-01-01']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.total', 1)->where('rows.data.0.action', 'created'));
    $this->get(route('admin.activity-log.index', ['type' => 'rental:returned', 'search' => $rental->receiptNumber()]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.total', 1));
    $this->get(route('admin.activity-log.index', ['type' => 'product', 'search' => 'Kebaya log']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.total', 1)->where('rows.data.0.subject', 'Kebaya log'));
    // Exercise the complete SQL UNION and server-side pagination too.
    $this->get(route('admin.activity-log.index', ['per_page' => 10]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.per_page', 10)->has('rows.data', 10));
});

test('activity filter and CSV remain restricted to superadmin and never serialize credential snapshots', function () {
    $owner = User::factory()->create(['is_superadmin' => true, 'name' => '=1+1']);
    $cashier = User::factory()->create();
    $institution = app(InstitutionService::class)->save($cashier, ['name' => 'Bank contoh']);
    app(InstitutionService::class)->saveGroup($cashier, $institution, ['name' => 'Divisi umum']);
    app(UserAccountService::class)->resetPassword($owner, $cashier, 'NewPassword42!');
    app(SessionActivityService::class)->record($owner, 'login');

    $this->getJson(route('admin.activity-log.index'))->assertUnauthorized();
    $this->actingAs($cashier)->getJson(route('admin.activity-log.index'))->assertForbidden();
    $this->getJson(route('admin.activity-log.export'))->assertForbidden();

    $this->actingAs($owner)->get(route('admin.activity-log.index', ['type' => 'institution', 'user' => $cashier->ulid]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('rows.total', 2)->where('rows.data.0.subject', 'Divisi umum'));
    $this->getJson(route('admin.activity-log.index', ['type' => 'unknown']))->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->getJson(route('admin.activity-log.index', ['from' => '2027-01-05', 'to' => '2027-01-01']))->assertUnprocessable()->assertJsonValidationErrors('to');
    $this->getJson(route('admin.activity-log.index', ['user' => ['system']]))->assertUnprocessable()->assertJsonValidationErrors('user');
    $response = $this->get(route('admin.activity-log.export', ['user' => $owner->ulid]))->assertOk();
    $csv = $response->streamedContent();
    expect($csv)->toContain('Mereset password', 'Masuk ke Sanggar Kesya', "'=1+1")
        ->not->toContain('NewPassword42!', $cashier->fresh()->getRawOriginal('password'));
});

test('session activity rows are protected from raw modification and deletion', function () {
    $cashier = User::factory()->create();
    app(SessionActivityService::class)->record($cashier, 'login');
    $row = DB::table('session_activity_logs')->sole();
    expect(fn () => DB::table('session_activity_logs')->where('id', $row->id)->update(['action' => 'logout']))->toThrow(QueryException::class);
    expect(fn () => DB::table('session_activity_logs')->where('id', $row->id)->delete())->toThrow(QueryException::class);
    expect(DB::table('session_activity_logs')->sole()->action)->toBe('login');
});
