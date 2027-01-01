<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use App\Support\ActorAuthorization;
use App\Support\CustomerData;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CustomerService
{
    public function save(User $actor, array $data, ?Customer $target = null): Customer
    {
        return $this->persist($actor, $data, $target, true);
    }

    public function createFromPos(User $actor, array $data): Customer
    {
        return $this->persist($actor, $data, null, false);
    }

    private function persist(User $actor, array $data, ?Customer $target, bool $requireSuperadmin): Customer
    {
        return DB::transaction(function () use ($actor, $data, $target, $requireSuperadmin) {
            $actor = $this->authorize($actor, $requireSuperadmin);
            $data = Validator::make(CustomerData::normalize($data), CustomerData::identityRules(), CustomerData::messages())->validate();
            $customer = $target ? Customer::query()->lockForUpdate()->findOrFail($target->id) : new Customer;
            $before = $customer->exists ? $this->snapshot($customer) : null;
            // Omitted affiliation preserves it on older profile-edit clients.
            if (array_key_exists('institution_ulid', $data) || array_key_exists('institution_group_ulid', $data)) {
                [$institution, $group] = InstitutionService::resolve($data['institution_ulid'] ?? null, $data['institution_group_ulid'] ?? null);
                $customer->fill(['institution_id' => $institution?->id, 'institution_group_id' => $group?->id]);
            }
            $customer->fill([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'address' => $data['address'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            if (! $customer->exists || $customer->isDirty()) {
                $customer->save();
                $customer->refresh();
                $this->record($customer, $actor, $before === null ? 'created' : 'updated', $before);
            }
            return $customer;
        }, 3);
    }

    public function setStatus(User $actor, Customer $target, array $data): Customer
    {
        return DB::transaction(function () use ($actor, $target, $data) {
            $actor = $this->authorize($actor);
            $data = Validator::make(CustomerData::normalize($data), CustomerData::statusRules(), CustomerData::messages())->validate();
            $customer = Customer::query()->lockForUpdate()->findOrFail($target->id);
            $active = (bool) $data['is_active'];
            if ($customer->is_active !== $active) {
                $before = $this->snapshot($customer);
                $customer->forceFill(['is_active' => $active])->save();
                $this->record($customer, $actor, $active ? 'activated' : 'deactivated', $before, ($data['reason'] ?? null));
            }
            return $customer;
        }, 3);
    }

    private function authorize(User $actor, bool $requireSuperadmin = true): User
    {
        $current = ActorAuthorization::lock($actor);
        if (! $current->is_active || ($requireSuperadmin && ! $current->is_superadmin)) {
            throw new AuthorizationException;
        }
        return $current;
    }

    private function snapshot(Customer $customer): array
    {
        return [...$customer->only(['ulid', 'name', 'phone', 'address', 'notes', 'is_active']), ...array_filter($customer->affiliation(), fn ($value) => $value !== null)];
    }

    private function record(Customer $customer, User $actor, string $action, ?array $before, ?string $reason = null): void
    {
        $customer->histories()->create([
            'actor_id' => $actor->id,
            'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
            'action' => $action,
            'before' => $before,
            'after' => $this->snapshot($customer),
            'reason' => $reason,
        ]);
    }
}
