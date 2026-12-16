<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\PaymentMethodHistory;
use Illuminate\Support\Facades\DB;

class PaymentMethodQueryService
{
    public function listing(): array
    {
        return ['rows' => PaymentMethod::query()->orderBy('sort_order')->orderBy('name')->orderBy('id')
            ->paginate(25)->withQueryString()->through(fn (PaymentMethod $method) => $method->only(['ulid', 'name', 'is_active', 'sort_order'])),
            'active_count' => PaymentMethod::query()->where('is_active', true)->count()];
    }

    public function detail(PaymentMethod $target): array
    {
        return DB::transaction(function () use ($target) {
            $method = PaymentMethod::query()->sharedLock()->findOrFail($target->id);
            return [
                'method' => [...$method->only(['ulid', 'name', 'is_active', 'sort_order']), 'revision' => (int) $method->histories()->max('id')],
                'histories' => $method->histories()->latest('id')->paginate(20)->withQueryString()->through(fn (PaymentMethodHistory $h) => [
                    'id' => $h->id, 'action' => $h->action, 'actor' => $h->actor_snapshot, 'before' => $h->before, 'after' => $h->after,
                    'reason' => $h->reason, 'created_at' => $h->created_at?->toIso8601String(),
                ]),
            ];
        });
    }
}
