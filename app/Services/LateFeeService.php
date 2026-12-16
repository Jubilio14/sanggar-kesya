<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class LateFeeService
{
    public const MAX_AMOUNT = 1000000000000;

    public function __construct(private RentalPaymentService $payments) {}

    public function quote(Rental $rental, string $today): array
    {
        $due = $rental->due_date->toDateString();
        $days = max(0, (int) (new DateTimeImmutable($due))->diff(new DateTimeImmutable($today))->format('%r%a'));
        $policy = $rental->late_fee_snapshot;
        $enabled = (bool) ($policy['late_fee_enabled'] ?? false);
        $mode = $policy['late_fee_mode'] ?? 'transaction';
        $rate = $enabled ? (int) $policy['late_fee_rate'] : 0;
        $units = $mode === 'item' ? (int) $rental->items->sum('quantity') : 1;
        $amount = 0;
        $error = null;
        if ($rate > 0 && $days > 0 && $units > 0) {
            if ($rate > intdiv(self::MAX_AMOUNT, $days) || $rate * $days > intdiv(self::MAX_AMOUNT, $units)) {
                $error = 'Denda melebihi batas pencatatan. Hubungi Superadmin.';
            } else {
                $amount = $rate * $days * $units;
            }
        }
        return ['as_of_date' => $today, 'days' => $days, 'enabled' => $enabled, 'mode' => $mode,
            'rate' => $rate, 'units' => $units, 'assessed' => $error ? null : $amount, 'error' => $error];
    }

    /** Only called inside the locked return transaction. No actual money transfer is performed. */
    public function settle(Rental $rental, User $actor, array $data, string $today): array
    {
        $quote = $this->quote($rental, $today);
        if ($quote['error']) throw ValidationException::withMessages(['expected_late_fee' => $quote['error']]);
        $amount = $quote['assessed'];
        $action = $data['late_fee_action'] ?? null;
        if ((isset($data['expected_late_fee']) && (int) $data['expected_late_fee'] !== $amount)
            || ($amount > 0 && ! isset($data['expected_late_fee']))) {
            throw ValidationException::withMessages(['expected_late_fee' => 'Nominal denda berubah. Muat ulang detail dan periksa kembali.']);
        }
        $method = null;
        $reason = null;
        $paid = 0;
        if ($amount > 0) {
            if ($action === 'waive') {
                if (! $actor->is_superadmin) throw new AuthorizationException;
                $reason = trim($data['late_fee_waiver_reason'] ?? '');
                if ($reason === '') throw ValidationException::withMessages(['late_fee_waiver_reason' => 'Alasan pembebasan denda wajib diisi.']);
            } elseif ($action === 'pay') {
                if (! ($data['payment_confirmed'] ?? false)) throw ValidationException::withMessages(['payment_confirmed' => 'Konfirmasi bahwa pembayaran denda telah diterima.']);
                $method = $this->payments->requiredMethod($data['payment_method'] ?? null);
                $paid = $amount;
            } else {
                throw ValidationException::withMessages(['late_fee_action' => 'Pilih bayar denda atau pembebasan denda.']);
            }
        } elseif ($action !== null) {
            throw ValidationException::withMessages(['late_fee_action' => 'Tidak ada denda yang perlu diselesaikan.']);
        }
        return [
            'snapshot' => [...$quote, 'paid' => $paid, 'waived' => $amount - $paid,
                'waiver_reason' => $reason, 'payment_method_snapshot' => $method?->only(['ulid', 'code', 'name'])],
            'method' => $method,
        ];
    }
}
