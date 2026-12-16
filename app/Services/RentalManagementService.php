<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\User;
use App\Support\RentalAuditSnapshot;
use App\Support\RentalManagementData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RentalManagementService
{
    public function __construct(private RentalStockService $stock, private RentalPricingService $pricing) {}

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
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            if (! $actor->is_active || ! $actor->is_superadmin) {
                throw new AuthorizationException;
            }
            $rental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            if ($rental->status !== 'active' || (int) $rental->histories()->max('id') !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Transaksi telah berubah atau tidak aktif. Muat ulang detail.']);
            }
            $rental->load('items');
            $before = RentalAuditSnapshot::capture($rental);
            if ($cancel) {
                if ($rental->total_amount > 0 && ! $data['refund_confirmed']) {
                    throw ValidationException::withMessages(['refund_confirmed' => 'Konfirmasi bahwa pengembalian dana telah dilakukan secara manual.']);
                }
                $this->stock->reconcile($rental, $actor, [], $data['reason']);
                $rental->forceFill(['status' => 'cancelled'])->save();
            } else {
                $this->edit($rental, $actor, $data);
            }
            $after = RentalAuditSnapshot::capture($rental->load('items'));
            if ($cancel) {
                $after['stock_confirmed'] = true;
                $after['refund_confirmed'] = $rental->total_amount > 0;
                $after['refund_amount'] = $rental->total_amount;
            }
            if ($before !== $after) {
                $after['stock_confirmed'] = true;
                $rental->histories()->create([
                    'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
                    'action' => $cancel ? 'cancelled' : 'updated', 'before' => $before, 'after' => $after, 'reason' => $data['reason'],
                ]);
            }
            return $rental;
        }, 3);
    }

    private function edit(Rental $rental, User $actor, array $data): void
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
        if ($price['total_amount'] !== $rental->total_amount) {
            throw ValidationException::withMessages(['discount' => 'Total pembayaran harus tetap sama. Koreksi yang memerlukan tambahan pembayaran atau refund belum tersedia.']);
        }
        $rental->fill([
            'pickup_date' => $data['pickup_date'], 'due_date' => $data['due_date'], 'billable_days' => $price['billable_days'],
            'subtotal' => $price['subtotal'], 'discount' => $data['discount'], 'discount_reason' => $data['discount_reason'], 'notes' => $data['notes'],
        ])->save();
        $rental->items()->whereNotIn('product_id', array_column($price['lines'], 'product_id'))->delete();
        foreach ($price['lines'] as $line) {
            $rental->items()->updateOrCreate(['product_id' => $line['product_id']], $line);
        }
    }
}
