<?php

namespace App\Services;

use App\Support\PageSize;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;

class PaymentMethodQueryService
{
    public function listing(): array
    {
        return ['rows' => PaymentMethod::query()->orderBy('sort_order')->orderBy('name')->orderBy('id')
            ->paginate(PageSize::resolve())->withQueryString()->through(fn (PaymentMethod $method) => $method->only(['ulid', 'name', 'is_active', 'sort_order'])),
            'active_count' => PaymentMethod::query()->where('is_active', true)->count()];
    }

    public function detail(PaymentMethod $target): array
    {
        return DB::transaction(function () use ($target) {
            $method = PaymentMethod::query()->sharedLock()->findOrFail($target->id);
            return [
                'method' => [...$method->only(['ulid', 'name', 'is_active', 'sort_order']), 'revision' => (int) $method->histories()->max('id')],
            ];
        });
    }
}
