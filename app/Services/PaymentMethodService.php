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
                // All method mutations serialize on the permanent first method, then lock
                // the full list. This also covers inserts by different superadmins.
                PaymentMethod::query()->orderBy('id')->lockForUpdate()->firstOrFail();
                $ordered = PaymentMethod::query()->orderBy('sort_order')->orderBy('name')->orderBy('id')->lockForUpdate()->get();
                $method = $target ? $ordered->firstOrFail(fn (PaymentMethod $entry) => $entry->is($target)) : new PaymentMethod;
                $data = Validator::make(PaymentMethodData::normalize($input), PaymentMethodData::rules($target ? $method : null, $status))->validate();
                if ($target && (int) $data['revision'] !== (int) $method->histories()->max('id')) {
                    throw ValidationException::withMessages(['revision' => 'Metode pembayaran berubah. Muat ulang halaman.']);
                }

                if ($status) {
                    $before = $this->snapshot($method);
                    $method->is_active = (bool) $data['is_active'];
                    $this->saveAndAudit($method, $actor, $before, $method->is_active ? 'activated' : 'deactivated', ($data['reason'] ?? null));
                    return $method;
                }

                $maxPosition = $ordered->count() + ($target ? 0 : 1);
                $position = (int) ($data['sort_order'] ?? $maxPosition);
                if ($maxPosition > PaymentMethodData::MAX_POSITION || $position > $maxPosition) {
                    throw ValidationException::withMessages(['sort_order' => "Pilih urutan antara 1 dan ".min($maxPosition, PaymentMethodData::MAX_POSITION).'.']);
                }

                if (! $target) {
                    $ulid = (string) Str::ulid();
                    $method->fill(['ulid' => $ulid, 'code' => 'pm_'.strtolower($ulid), 'is_active' => true]);
                }

                // Insert/move a method, compacting ranks without changing the relative
                // order of the others (including inactive methods).
                $remaining = $ordered->reject(fn (PaymentMethod $entry) => $entry->is($method))->values()->all();
                array_splice($remaining, $position - 1, 0, [$method]);
                foreach ($remaining as $i => $entry) {
                    $before = $entry->exists ? $this->snapshot($entry) : null;
                    $isTarget = $entry === $method;
                    if ($isTarget) $entry->name = $data['name'];
                    $entry->sort_order = $i + 1;
                    $this->saveAndAudit($entry, $actor, $before, $before === null ? 'created' : 'updated',
                        $isTarget ? ($data['reason'] ?? null) : 'Urutan disesuaikan otomatis untuk metode '.$data['name'].'.');
                }
                return $method;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // The database unique index closes the concurrent name-validation race.
            if (! str_contains($e->getMessage(), 'payment_methods_name_unique')) throw $e;
            throw ValidationException::withMessages(['name' => 'Nama metode pembayaran sudah digunakan.']);
        }
    }

    private function saveAndAudit(PaymentMethod $method, User $actor, ?array $before, string $action, ?string $reason): void
    {
        if (! $method->isDirty()) return;
        $method->save();
        $method->histories()->create([
            'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
            'action' => $action, 'before' => $before, 'after' => $this->snapshot($method), 'reason' => $reason,
        ]);
    }

    private function snapshot(PaymentMethod $method): array
    {
        return $method->only(['ulid', 'code', 'name', 'is_active', 'sort_order']);
    }
}
