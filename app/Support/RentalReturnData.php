<?php

namespace App\Support;

use App\Models\Rental;

final class RentalReturnData
{
    public static function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:product_ulid,item_ulid,quantity'],
            'items.*.product_ulid' => ['required_without:items.*.item_ulid', 'prohibits:items.*.item_ulid', 'ulid'],
            'items.*.item_ulid' => ['required_without:items.*.product_ulid', 'prohibits:items.*.product_ulid', 'ulid'],
            'items.*.quantity' => ['required', 'integer', 'between:1,1000000'],
            'stock_confirmed' => ['required', 'accepted'],
            'reason' => ['nullable', 'string', 'max:500'],
            'returned_by_name' => ['nullable', 'string', 'max:160'],
            'expected_late_fee' => ['nullable', 'integer', 'between:0,1000000000000'],
            'late_fee_action' => ['nullable', 'in:pay,waive'],
            'late_fee_waiver_reason' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'payment_confirmed' => ['sometimes', 'boolean'],
            ...\App\Services\RentalPaymentService::settlementRules(),
            ...RentalData::serverOwnedRules(),
            'request_id' => ['missing'], 'customer_ulid' => ['missing'], 'pricing_mode' => ['missing'],
        ];
    }

    public static function blockedReason(Rental $rental, string $today): ?string
    {
        if ($rental->status !== 'active') return 'Transaksi sudah tidak aktif.';
        if ($today < $rental->pickup_date->toDateString()) return 'Tanggal ambil belum tiba.';
        return null;
    }
}
