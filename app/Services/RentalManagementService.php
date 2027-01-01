<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\ActorAuthorization;
use App\Support\RentalAuditSnapshot;
use App\Support\RentalManagementData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RentalManagementService
{
    public function __construct(private RentalProductService $catalog, private RentalPricingService $pricing, private RentalPaymentService $payments, private RentalSettingService $settings) {}

    public function update(User $actor, Rental $rental, array $input): Rental
    {
        $data = Validator::make(RentalManagementData::normalize($input), RentalManagementData::rules(false))->validate();
        return $this->mutate($actor, $rental, $data, false);
    }

    public function cancel(User $actor, Rental $rental, array $input): Rental
    {
        $data = Validator::make(RentalManagementData::normalize($input), RentalManagementData::rules(true))->validate();
        return $this->mutate($actor, $rental, $data, true);
    }

    private function mutate(User $actor, Rental $rental, array $data, bool $cancel): Rental
    {
        return DB::transaction(function () use ($actor, $rental, $data, $cancel) {
            $actor = ActorAuthorization::lock($actor);
            if (! $actor->is_active || ! $actor->is_superadmin) {
                throw new AuthorizationException;
            }
            $rental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            if ($rental->status !== 'active' || (int) $rental->histories()->max('id') !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Transaksi telah berubah atau tidak aktif. Muat ulang detail.']);
            }
            $this->payments->assertSettled($rental);
            $rental->load('items');
            $before = RentalAuditSnapshot::capture($rental);
            $oldPaid = (int) $rental->paid_amount;
            $method = null;
            if ($cancel) {
                // Cancellation changes the rental status only. Existing cash
                // receipts stay in the ledger; no cash-out event is created.
                $rental->forceFill(['status' => 'cancelled'])->save();
            } else {
                $method = $this->edit($rental, $actor, $data);
            }
            $after = RentalAuditSnapshot::capture($rental->load('items'));
            if ($cancel) {
                $after['stock_confirmed'] = true;
                $after['no_refund_confirmed'] = true;
                $after['retained_amount'] = $oldPaid;
            }
            $delta = $cancel ? 0 : $rental->paid_amount - $oldPaid;
            if ($delta !== 0) {
                $after['payment_delta'] = $delta;
                $after['payment_adjustment_method'] = $method?->only(['ulid', 'code', 'name']);
            }
            if ($before !== $after) {
                $after['stock_confirmed'] = true;
                $history = $rental->histories()->create([
                    'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
                    'action' => $cancel ? 'cancelled' : 'updated', 'before' => $before, 'after' => $after, 'reason' => ($data['reason'] ?? null),
                ]);
                if ($delta !== 0) {
                    $this->payments->record($rental, $history, $delta > 0 ? 'additional' : 'refund', $delta, $method, ($data['reason'] ?? null));
                }
            }
            $this->payments->assertSettled($rental);
            return $rental;
        }, 3);
    }

    private function edit(Rental $rental, User $actor, array $data): ?PaymentMethod
    {
        if (! in_array($rental->pricing_mode, ['daily', 'unit'], true)) {
            throw ValidationException::withMessages(['revision' => 'Transaksi tarif tetap lama tidak dapat dikoreksi melalui form ini.']);
        }
        $data['pricing_mode'] = $rental->pricing_mode;
        $data['discount_reason'] ??= null;
        $data['notes'] ??= null;
        $data['discount'] = (int) $data['discount'];
        $oldItems = $rental->items->keyBy('ulid');
        // Compatibility with older clients: only infer an omitted line ID when unambiguous.
        foreach ($data['items'] as &$item) {
            if (! array_key_exists('item_ulid', $item)) {
                $matches = $rental->items->filter(fn ($line) => $line->product_snapshot['ulid'] === $item['product_ulid']);
                if ($matches->count() > 1) {
                    throw ValidationException::withMessages(['items' => 'Muat ulang detail untuk mengoreksi barang dengan beberapa baris.']);
                }
                $item['item_ulid'] = $matches->first()?->ulid;
            }
        }
        unset($item);
        $ids = array_filter(array_column($data['items'], 'item_ulid'));
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['items' => 'Baris barang tidak boleh digunakan dua kali.']);
        }
        $products = $this->catalog->lockProducts($data['items']);
        $rate = $rental->daily_rate ?? $this->settings->snapshotForRental()['daily_rate'];
        $price = $this->pricing->calculate($data, $products, $rate, $oldItems);
        $method = $this->payments->correction($rental, $price['total_amount'], $data);
        $paid = (int) $rental->paid_amount + $this->payments->correctionDelta($rental, $price['total_amount']);
        // The ledger records each method; retain the first method when one already exists.
        if ($paid > 0 && $rental->payment_method_id === null && $method) {
            $rental->fill(['payment_method_id' => $method->id, 'payment_method_snapshot' => $method->only(['ulid', 'code', 'name'])]);
        }
        $rental->fill(['paid_amount' => $paid, 'paid_at' => $paid > 0 && $paid === $price['total_amount'] ? ($rental->paid_at ?? now()) : null]);
        $rental->fill([
            'pickup_date' => $data['pickup_date'], 'due_date' => $data['due_date'], 'billable_days' => $price['billable_days'],
            'total_amount' => $price['total_amount'], 'subtotal' => $price['subtotal'], 'discount' => $data['discount'], 'discount_reason' => $data['discount_reason'], 'notes' => $data['notes'],
        ])->save();
        $rental->items()->whereNotIn('ulid', array_column($price['lines'], 'ulid'))->delete();
        foreach ($price['lines'] as $line) {
            if (isset($line['ulid'])) {
                $rental->items()->where('ulid', $line['ulid'])->firstOrFail()->update(array_diff_key($line, ['ulid' => true]));
            } else {
                $rental->items()->create($line);
            }
        }
        return $method;
    }
}
