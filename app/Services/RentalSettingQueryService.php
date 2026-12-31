<?php

namespace App\Services;

use App\Support\PageSize;
use App\Models\RentalSetting;
use App\Models\RentalSettingHistory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class RentalSettingQueryService
{
    public function current(): array
    {
        return RentalSetting::query()->findOrFail(RentalSetting::SINGLETON_ID)->snapshot();
    }

    public function history(): LengthAwarePaginator
    {
        return RentalSettingHistory::query()->where('rental_setting_id', RentalSetting::SINGLETON_ID)->latest('id')->paginate(PageSize::resolve(20))->withQueryString()
            ->through(fn (RentalSettingHistory $entry) => [
                'id' => $entry->id, 'action' => $entry->action, 'before' => $entry->before, 'after' => $entry->after,
                'actor' => $entry->actor_snapshot ? array_intersect_key($entry->actor_snapshot, array_flip(['name', 'username'])) : null,
                'reason' => $entry->reason, 'created_at' => $entry->created_at?->toIso8601String(),
            ]);
    }
}
