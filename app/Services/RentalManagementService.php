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
    public function __construct(private RentalStockService $stock, private RentalPricingService $pricing, private RentalPaymentService $payments) {}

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
            $oldTotal = $rental->total_amount;
            $method = null;
            if ($cancel) {
                if ($rental->total_amount > 0 && ! $data['refund_confirmed']) {
                    throw ValidationException::withMessages(['refund_confirmed' => 'Konfirmasi bahwa pengembalian dana telah dilakukan secara manual.']);
                }
                if ($oldTotal > 0) $method = $this->payments->requiredMethod($data['payment_method'] ?? null);
                $this->stock->reconcile($rental, $actor, [], $data['reason']);
                $rental->forceFill(['status' => 'cancelled'])->save();
            } else {
                $method = $this->edit($rental, $actor, $data);
            }
            $after = RentalAuditSnapshot::capture($rental->load('items'));
            if ($cancel) {
                $after['stock_confirmed'] = true;
                $after['refund_confirmed'] = $rental->total_amount > 0;
                $after['refund_amount'] = $rental->total_amount;
            }
            $delta = $cancel ? -$oldTotal : $rental->total_amount - $oldTotal;
            if ($delta !== 0) {
                $after['payment_delta'] = $delta;
                $after['payment_adjustment_method'] = $method?->only(['ulid', 'code', 'name']);
            }
            if ($before !== $after) {
                $after['stock_confirmed'] = true;
                $history = $rental->histories()->create([
                    'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
                    'action' => $cancel ? 'cancelled' : 'updated', 'before' => $before, 'after' => $after, 'reason' => $data['reason'],
                ]);
                $this->payments->record($rental, $history, $cancel ? 'cancellation_refund' : ($delta > 0 ? 'additional' : 'refund'), $delta, $method, $data['reason']);
            }
            return $rental;
        }, 3);
    }

    private function edit(Rental $rental, User $actor, array $data): ?PaymentMethod
    {
        if ($rental->pricing_mode !== 'daily') {
            throw ValidationException::withMessages(['revision' => 'Transaksi tarif tetap lama tidak dapat dikoreksi melalui tarif harian.']);
        }
        $data['discount_reason'] ??= null;
        $data['notes'] ??= null;
        $data['discount'] = (int) $data['discount'];
        $products = $this->stock->reconcile($rental, $actor, $data['items'], $data['reason']);
        // Retain original price and product name for existing lines, even if master data changed.
        foreach ($rental->items as $line) {
            $product = $products->get($line->product_snapshot['ulid']);
            if ($product) {
                $product->forceFill(['rental_price' => $line->unit_price, 'name' => $line->product_snapshot['name']]);
            }
        }
        $price = $this->pricing->calculate($data, $products);
        $method = $this->payments->correction($rental, $price['total_amount'], $data);
        // Preserve initial payment metadata; the ledger records every subsequent method.
        if ($price['total_amount'] > 0 && $rental->paid_at === null) {
            $rental->fill(['paid_at' => now(), 'payment_method_id' => $method?->id, 'payment_method_snapshot' => $method?->only(['ulid', 'code', 'name'])]);
        }
        $rental->fill([
            'pickup_date' => $data['pickup_date'], 'due_date' => $data['due_date'], 'billable_days' => $price['billable_days'],
            'total_amount' => $price['total_amount'], 'subtotal' => $price['subtotal'], 'discount' => $data['discount'], 'discount_reason' => $data['discount_reason'], 'notes' => $data['notes'],
        ])->save();
        $rental->items()->whereNotIn('product_id', array_column($price['lines'], 'product_id'))->delete();
        foreach ($price['lines'] as $line) {
            $rental->items()->updateOrCreate(['product_id' => $line['product_id']], $line);
        }
        return $method;
    }
}
