<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\ActorAuthorization;
use App\Support\PaymentMethodData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentMethodService
{
    public function save(User $actor, array $input, ?PaymentMethod $target = null): PaymentMethod
    {
        return $this->persist($actor, $input, $target, false);
    }

    public function setStatus(User $actor, PaymentMethod $target, array $input): PaymentMethod
    {
        return $this->persist($actor, $input, $target, true);
    }

    private function persist(User $actor, array $input, ?PaymentMethod $target, bool $status): PaymentMethod
    {
        try {
            return DB::transaction(function () use ($actor, $input, $target, $status) {
                $actor = ActorAuthorization::lock($actor);
                if (! $actor->is_active || ! $actor->is_superadmin) throw new AuthorizationException;
                $method = $target ? PaymentMethod::query()->lockForUpdate()->findOrFail($target->id) : new PaymentMethod;
                $data = Validator::make(PaymentMethodData::normalize($input), PaymentMethodData::rules($target ? $method : null, $status))->validate();
                if ($target && (int) $data['revision'] !== (int) $method->histories()->max('id')) {
                    throw ValidationException::withMessages(['revision' => 'Metode pembayaran berubah. Muat ulang halaman.']);
                }
                $before = $target ? $this->snapshot($method) : null;
                if (! $target) {
                    $ulid = (string) Str::ulid();
                    $method->fill(['ulid' => $ulid, 'code' => 'pm_'.strtolower($ulid), 'is_active' => true]);
                }
                if ($status) $method->is_active = (bool) $data['is_active'];
                else $method->fill(['name' => $data['name'], 'sort_order' => (int) $data['sort_order']]);
                if ($method->isDirty()) {
                    $method->save();
                    $action = ! $target ? 'created' : ($status ? ($method->is_active ? 'activated' : 'deactivated') : 'updated');
                    $method->histories()->create([
                        'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
                        'action' => $action, 'before' => $before, 'after' => $this->snapshot($method), 'reason' => $data['reason'],
                    ]);
                }
                return $method;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // The database unique index closes the concurrent name-validation race.
            if (! str_contains($e->getMessage(), 'payment_methods_name_unique')) throw $e;
            throw ValidationException::withMessages(['name' => 'Nama metode pembayaran sudah digunakan.']);
        }
    }

    private function snapshot(PaymentMethod $method): array
    {
        return $method->only(['ulid', 'code', 'name', 'is_active', 'sort_order']);
    }
}
