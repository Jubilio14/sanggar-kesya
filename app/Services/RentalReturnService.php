<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\User;
use App\Support\ActorAuthorization;
use App\Support\AuditReason;
use App\Support\RentalAuditSnapshot;
use App\Support\RentalReturnData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RentalReturnService
{
    public function __construct(private RentalPaymentService $payments, private LateFeeService $fees) {}

    public function complete(User $actor, Rental $rental, array $input): Rental
    {
        $data = Validator::make(AuditReason::normalize($input), RentalReturnData::rules())->validate();
        return DB::transaction(function () use ($actor, $rental, $data) {
            $actor = ActorAuthorization::lock($actor);
            if (! $actor->is_active) throw new AuthorizationException;
            $rental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            if ((int) $rental->histories()->max('id') !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Transaksi telah berubah. Muat ulang detail.']);
            }
            $at = now();
            $today = $at->copy()->setTimezone('Asia/Jakarta')->toDateString();
            if ($message = RentalReturnData::blockedReason($rental, $today)) {
                throw ValidationException::withMessages(['revision' => $message]);
            }
            $this->payments->assertSettled($rental);
            $rental->load('items');
            $expected = $rental->items->mapWithKeys(fn ($line) => [strtoupper($line->ulid) => (int) $line->quantity])->all();
            $confirmed = [];
            foreach ($data['items'] as $item) {
                $key = isset($item['item_ulid']) ? strtoupper($item['item_ulid']) : null;
                if ($key === null) {
                    $matches = $rental->items->filter(fn ($line) => strtoupper($line->product_snapshot['ulid']) === strtoupper($item['product_ulid']));
                    if ($matches->count() === 1) $key = strtoupper($matches->first()->ulid);
                }
                if ($key === null || isset($confirmed[$key])) {
                    throw ValidationException::withMessages(['items' => 'Konfirmasi setiap baris barang tepat satu kali.']);
                }
                $confirmed[$key] = (int) $item['quantity'];
            }
            ksort($expected);
            ksort($confirmed);
            if ($expected === [] || $expected !== $confirmed) {
                throw ValidationException::withMessages(['items' => 'Seluruh barang dan jumlah harus dikonfirmasi sesuai transaksi.']);
            }
            $returnedBy = trim($data['returned_by_name'] ?? '');
            if ($rental->pricing_mode === 'unit' && $returnedBy === '') {
                throw ValidationException::withMessages(['returned_by_name' => 'Nama orang yang mengembalikan wajib diisi.']);
            }
            $fee = $this->fees->settle($rental, $actor, $data, $today);
            if ($rental->paymentState()['balance_due'] > 0) {
                $this->payments->settleLocked($rental, $actor, $data);
            } elseif (isset($data['expected_balance']) || isset($data['settlement_method']) || isset($data['settlement_cash_tendered']) || ($data['settlement_confirmed'] ?? false)) {
                throw ValidationException::withMessages(['expected_balance' => 'Transaksi sudah lunas. Muat ulang detail sebelum mengembalikan barang.']);
            }
            $before = RentalAuditSnapshot::capture($rental);
            $reason = $data['reason'] ?? null;
            $rental->forceFill(['status' => 'completed', 'returned_at' => $at, 'returned_by_name' => $returnedBy === '' ? null : $returnedBy, 'late_fee_settlement' => $fee['snapshot']])->save();
            $history = $rental->histories()->create([
                'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
                'action' => 'returned', 'before' => $before,
                'after' => [...RentalAuditSnapshot::capture($rental), 'stock_confirmed' => true],
                'reason' => $reason,
            ]);
            $this->payments->record($rental, $history, 'late_fee', $fee['snapshot']['paid'], $fee['method'], 'Pembayaran denda keterlambatan.');
            $this->payments->assertSettled($rental);
            return $rental;
        }, 3);
    }
}
