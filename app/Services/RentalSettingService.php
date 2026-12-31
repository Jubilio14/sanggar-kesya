<?php

namespace App\Services;

use App\Models\RentalSetting;
use App\Models\User;
use App\Support\ActorAuthorization;
use App\Support\RentalSettingData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RentalSettingService
{
    public function update(User $actor, array $input): RentalSetting
    {
        $data = Validator::make(RentalSettingData::normalize($input), RentalSettingData::rules())->validate();
        return $this->mutate($actor, $data);
    }

    public function updateDailyRate(User $actor, array $input): RentalSetting
    {
        $data = Validator::make($input, RentalSettingData::dailyRateRules())->validate();

        return $this->mutate($actor, [
            ...$data, 'late_fee_enabled' => false, 'late_fee_rate' => 0,
            'reason' => 'Tarif default harian diperbarui melalui Master Barang.',
        ]);
    }

    private function mutate(User $actor, array $data): RentalSetting
    {
        return DB::transaction(function () use ($actor, $data) {
            $actor = ActorAuthorization::lock($actor);
            if (! $actor->is_active || ! $actor->is_superadmin) {
                throw new AuthorizationException;
            }
            $setting = RentalSetting::query()->lockForUpdate()->findOrFail(RentalSetting::SINGLETON_ID);
            if ($setting->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Pengaturan telah diubah pengguna lain. Muat ulang sebelum menyimpan.']);
            }
            if ((bool) $data['late_fee_enabled'] && (int) $data['late_fee_rate'] === 0) {
                throw ValidationException::withMessages(['late_fee_rate' => 'Nominal denda harus lebih dari Rp0 saat denda aktif.']);
            }
            $before = $setting->snapshot();
            $setting->fill([
                'daily_rate' => $data['daily_rate'] ?? $setting->daily_rate,
                'late_fee_enabled' => (bool) $data['late_fee_enabled'],
                'late_fee_mode' => $data['late_fee_mode'] ?? $setting->late_fee_mode,
                'late_fee_rate' => (int) $data['late_fee_rate'],
            ]);
            if (! $setting->isDirty()) {
                return $setting;
            }
            $setting->revision++;
            $setting->save();
            $setting->histories()->create([
                'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
                'action' => 'updated', 'before' => $before, 'after' => $setting->snapshot(), 'reason' => ($data['reason'] ?? null),
            ]);
            return $setting;
        }, 3);
    }

    // Called inside the rental transaction, after idempotency lookup.
    public function snapshotForRental(): array
    {
        return RentalSetting::query()->sharedLock()->findOrFail(RentalSetting::SINGLETON_ID)->snapshot();
    }
}
