<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Rental;
use App\Models\User;
use App\Support\RentalData;
use App\Support\RentalAuditSnapshot;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RentalService
{
    public function __construct(private RentalPricingService $pricing, private RentalStockService $stock, private RentalSettingService $settings) {}

    public function create(User $actor, array $input): Rental
    {
        $validated = Validator::make(RentalData::normalize($input), RentalData::rules())->validate();
        $data = RentalData::canonical($validated);
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($actor, $validated, $data, $hash) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            if (! $actor->is_active) {
                throw new AuthorizationException;
            }
            // The actor row lock serializes retries for this actor; avoid locking an absent rental key.
            $existing = Rental::query()->where('created_by', $actor->id)->where('request_id', $validated['request_id'])->first();
            if ($existing) {
                if (! hash_equals($existing->request_hash, $hash)) {
                    throw ValidationException::withMessages(['request_id' => 'ID permintaan sudah digunakan dengan data berbeda.']);
                }
                return $existing->load('items');
            }
            // Only exact retries of existing legacy rentals may use fixed pricing.
            if ($data['pricing_mode'] !== 'daily') {
                throw ValidationException::withMessages(['pricing_mode' => 'Transaksi baru hanya menggunakan tarif harian.']);
            }
            $lateFee = $this->settings->snapshotForRental();
            if (isset($validated['expected_policy_revision']) && (int) $validated['expected_policy_revision'] !== $lateFee['revision']) {
                throw ValidationException::withMessages(['expected_policy_revision' => 'Kebijakan denda berubah. Muat ulang dan periksa sebelum menyimpan.']);
            }
            $customer = Customer::query()->where('ulid', $data['customer_ulid'])->sharedLock()->first();
            if (! $customer || ! $customer->is_active) {
                throw ValidationException::withMessages(['customer_ulid' => 'Pelanggan tidak ditemukan atau nonaktif.']);
            }
            $payment = $this->paymentMethod($data['payment_method']);
            $products = $this->stock->lockAvailable($data['items']);
            $price = $this->pricing->calculate($data, $products);
            if (isset($validated['expected_subtotal']) && (int) $validated['expected_subtotal'] !== $price['subtotal']) {
                throw ValidationException::withMessages(['expected_subtotal' => 'Harga barang berubah. Perbarui keranjang dan periksa total sebelum menyimpan.']);
            }
            if ($price['total_amount'] > 0 && ! $payment) {
                throw ValidationException::withMessages(['payment_method' => 'Metode pembayaran wajib dipilih.']);
            }
            $rental = Rental::create([
                'late_fee_snapshot' => $lateFee,
                'customer_id' => $customer->id, 'customer_snapshot' => $customer->only(['ulid', 'name', 'phone']),
                'created_by' => $actor->id, 'request_id' => $validated['request_id'], 'request_hash' => $hash,
                'pickup_date' => $data['pickup_date'], 'due_date' => $data['due_date'],
                'pricing_mode' => $data['pricing_mode'], 'billable_days' => $price['billable_days'], 'status' => 'active',
                'subtotal' => $price['subtotal'], 'discount' => $data['discount'], 'discount_reason' => $data['discount_reason'],
                'total_amount' => $price['total_amount'], 'payment_method_id' => $payment?->id,
                'payment_method_snapshot' => $payment?->only(['ulid', 'code', 'name']),
                'paid_at' => $price['total_amount'] > 0 ? now() : null, 'notes' => $data['notes'],
            ]);
            $rental->items()->createMany($price['lines']);
            $this->stock->allocate($rental, $actor, $price['lines'], $products);
            $rental->load('items');
            $rental->histories()->create([
                'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
                'action' => 'created', 'before' => null, 'after' => RentalAuditSnapshot::capture($rental),
                'reason' => $data['discount_reason'],
            ]);
            return $rental;
        }, 3);
    }

    private function paymentMethod(?string $code): ?PaymentMethod
    {
        if ($code === null) {
            return null;
        }
        $method = PaymentMethod::query()->where('code', $code)->sharedLock()->first();
        if (! $method || ! $method->is_active) {
            throw ValidationException::withMessages(['payment_method' => 'Metode pembayaran tidak tersedia.']);
        }
        return $method;
    }
}
