<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Rental;
use App\Models\User;
use App\Support\ActorAuthorization;
use App\Support\RentalData;
use App\Support\RentalAuditSnapshot;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RentalService
{
    public function __construct(private RentalPricingService $pricing, private RentalProductService $catalog, private RentalSettingService $settings, private RentalPaymentService $payments) {}

    public function create(User $actor, array $input): Rental
    {
        $validated = Validator::make(RentalData::normalize($input), RentalData::rules())->validate();
        $mode = $validated['payment_mode'] ?? 'full';
        $dp = (int) ($validated['dp_amount'] ?? 0);
        if (($mode === 'dp' && $dp <= 0) || ($mode !== 'dp' && $dp !== 0)) {
            throw ValidationException::withMessages(['dp_amount' => 'Nominal DP tidak sesuai pilihan pembayaran.']);
        }
        if ($mode === 'unpaid' && isset($validated['payment_method'])) {
            throw ValidationException::withMessages(['payment_method' => 'Belum lunas tidak menerima pembayaran.']);
        }
        $data = RentalData::canonical($validated);
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($actor, $validated, $data, $hash, $mode, $dp) {
            $actor = ActorAuthorization::lock($actor);
            if (! $actor->is_active) {
                throw new AuthorizationException;
            }
            // The actor row lock serializes retries for this actor; avoid locking an absent rental key.
            $existing = Rental::query()->where('created_by', $actor->id)->where('request_id', $validated['request_id'])->first();
            if ($existing) {
                // A request from V2.22 omitted the mode but was hashed as daily.
                $legacyHash = ! isset($validated['pricing_mode']) && $existing->pricing_mode === 'daily'
                    ? hash('sha256', json_encode(RentalData::canonical([...$validated, 'pricing_mode' => 'daily']), JSON_THROW_ON_ERROR))
                    : $hash;
                if (! hash_equals($existing->request_hash, $hash) && ! hash_equals($existing->request_hash, $legacyHash)) {
                    throw ValidationException::withMessages(['request_id' => 'ID permintaan sudah digunakan dengan data berbeda.']);
                }
                return $existing->load('items');
            }
            // Only exact retries of existing legacy rentals may use fixed pricing.
            if ($data['pricing_mode'] !== 'unit') {
                throw ValidationException::withMessages(['pricing_mode' => 'Transaksi baru menggunakan harga per barang per sewa. Muat ulang aplikasi.']);
            }
            if (($validated['pricing_mode'] ?? null) === 'unit' && empty($data['picked_up_by_name'])) {
                throw ValidationException::withMessages(['picked_up_by_name' => 'Nama orang yang menyewa atau mengambil wajib diisi.']);
            }
            $policy = $this->settings->snapshotForRental();
            $dailyRate = $data['transaction_rate'] ?? $policy['daily_rate'];
            $lateFee = array_diff_key($policy, ['daily_rate' => true]);
            if (isset($validated['expected_policy_revision']) && (int) $validated['expected_policy_revision'] !== $lateFee['revision']) {
                throw ValidationException::withMessages(['expected_policy_revision' => 'Pengaturan harga sewa berubah. Muat ulang dan periksa sebelum menyimpan.']);
            }
            $customer = Customer::query()->where('ulid', $data['customer_ulid'])->sharedLock()->first();
            if (! $customer || ! $customer->is_active) {
                throw ValidationException::withMessages(['customer_ulid' => 'Pelanggan tidak ditemukan atau nonaktif.']);
            }
            // Explicit transaction selection can differ from the customer's master affiliation.
            // Without it, use the active master affiliation, never invent a historical institution.
            if (array_key_exists('institution_ulid', $data)) {
                [$institution, $group] = InstitutionService::resolve($data['institution_ulid'], $data['institution_group_ulid'] ?? null);
            } else {
                [$institution, $group] = InstitutionService::resolve($customer->institution?->ulid, $customer->institutionGroup?->ulid);
            }
            $customerSnapshot = [
                ...$customer->only(['ulid', 'name', 'phone']),
                ...($institution ? ['institution_ulid' => $institution->ulid, 'institution_name' => $institution->name] : []),
                ...($group ? ['institution_group_ulid' => $group->ulid, 'institution_group_name' => $group->name] : []),
            ];
            $payment = $this->payments->method($data['payment_method']);
            $products = $this->catalog->lockProducts($data['items']);
            // Price quotes are comparison-only and excluded from the idempotency hash.
            foreach ($validated['items'] as $item) {
                $rate = $item['unit_price_override'] ?? $products->get($item['product_ulid'])->daily_rate_override ?? $dailyRate;
                if (isset($item['expected_unit_price']) && (int) $item['expected_unit_price'] !== (int) $rate) {
                    throw ValidationException::withMessages(['expected_subtotal' => 'Tarif barang berubah. Muat ulang katalog dan periksa harga sebelum menyimpan.']);
                }
            }
            $price = $this->pricing->calculate($data, $products, $dailyRate);
            if (isset($validated['expected_subtotal']) && (int) $validated['expected_subtotal'] !== $price['subtotal']) {
                throw ValidationException::withMessages(['expected_subtotal' => 'Harga barang berubah. Perbarui keranjang dan periksa total sebelum menyimpan.']);
            }
            $total = $price['total_amount'];
            if (($mode === 'dp' && $dp >= $total) || ($mode !== 'full' && $total === 0)) {
                throw ValidationException::withMessages(['dp_amount' => 'DP harus lebih kecil dari total sewa. Transaksi Rp0 otomatis lunas.']);
            }
            $paid = match ($mode) { 'dp' => $dp, 'unpaid' => 0, default => $total };
            if ($paid > 0 && ! $payment) {
                throw ValidationException::withMessages(['payment_method' => 'Metode pembayaran wajib dipilih.']);
            }
            $tendered = $this->payments->cashTender($payment, $paid, $validated['cash_tendered'] ?? null, isset($validated['payment_mode']));
            $rental = Rental::create([
                'late_fee_snapshot' => $lateFee, 'daily_rate' => $dailyRate,
                'customer_id' => $customer->id, 'customer_snapshot' => $customerSnapshot,
                'picked_up_by_name' => $data['picked_up_by_name'] ?? $customer->name,
                'created_by' => $actor->id, 'request_id' => $validated['request_id'], 'request_hash' => $hash,
                'pickup_date' => $data['pickup_date'], 'due_date' => $data['due_date'],
                'pricing_mode' => $data['pricing_mode'], 'billable_days' => $price['billable_days'], 'status' => 'active',
                'subtotal' => $price['subtotal'], 'discount' => $data['discount'], 'discount_reason' => $data['discount_reason'],
                'total_amount' => $total, 'paid_amount' => $paid, 'payment_method_id' => $payment?->id,
                'payment_method_snapshot' => $payment?->only(['ulid', 'code', 'name']),
                'paid_at' => $paid > 0 && $paid === $total ? now() : null, 'notes' => $data['notes'],
            ]);
            $rental->items()->createMany($price['lines']);
            $rental->load('items');
            $history = $rental->histories()->create([
                'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
                'action' => 'created', 'before' => null, 'after' => RentalAuditSnapshot::capture($rental),
                'reason' => $data['discount_reason'],
            ]);
            $this->payments->record($rental, $history, $mode === 'dp' ? 'deposit' : 'initial', $paid, $payment, $mode === 'dp' ? 'Uang muka.' : 'Lunas saat transaksi dibuat.', $tendered);
            $this->payments->assertSettled($rental);
            return $rental;
        }, 3);
    }

}
