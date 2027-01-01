<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\InstitutionGroup;
use App\Models\User;
use App\Support\ActorAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InstitutionService
{
    public static function present(Institution $institution): array
    {
        return [...$institution->only(['ulid', 'name', 'is_active']), 'groups' => $institution->groups->map(fn ($group) => $group->only(['ulid', 'name', 'is_active']))->values()->all()];
    }

    public function save(User $actor, array $data, ?Institution $target = null): Institution
    {
        return DB::transaction(function () use ($actor, $data, $target) {
            $actor = $this->authorize($actor, $target !== null);
            $target = $target ? Institution::query()->lockForUpdate()->findOrFail($target->id) : new Institution;
            $data = $this->validate($data, Rule::unique('institutions', 'name')->ignore($target->id), $target->exists);
            $before = $target->exists ? $target->only(['ulid', 'name', 'is_active']) : null;
            $target->fill($data)->save();
            $target->refresh();
            $this->record($target, $actor, 'institution_saved', $before, $target->only(['ulid', 'name', 'is_active']));
            return $target->load('groups');
        }, 3);
    }

    public function saveGroup(User $actor, Institution $institution, array $data, ?InstitutionGroup $target = null): InstitutionGroup
    {
        return DB::transaction(function () use ($actor, $institution, $data, $target) {
            $actor = $this->authorize($actor, $target !== null);
            $institution = Institution::query()->lockForUpdate()->findOrFail($institution->id);
            if (! $institution->is_active && ! $target) throw ValidationException::withMessages(['name' => 'Instansi nonaktif.']);
            $target = $target ? $institution->groups()->lockForUpdate()->findOrFail($target->id) : $institution->groups()->make();
            $data = $this->validate($data, Rule::unique('institution_groups', 'name')->where('institution_id', $institution->id)->ignore($target->id), $target->exists);
            $before = $target->exists ? $target->only(['ulid', 'name', 'is_active']) : null;
            $target->fill($data)->save();
            $target->refresh();
            $this->record($institution, $actor, 'group_saved', $before, $target->only(['ulid', 'name', 'is_active']));
            return $target;
        }, 3);
    }

    /** Resolve and lock selectable master rows. No cross-institution group assignments. */
    public static function resolve(?string $institutionUlid, ?string $groupUlid): array
    {
        $institution = $institutionUlid ? Institution::query()->where('ulid', $institutionUlid)->sharedLock()->first() : null;
        if ($institutionUlid && (! $institution || ! $institution->is_active)) {
            throw ValidationException::withMessages(['institution_ulid' => 'Pilih instansi yang masih aktif.']);
        }
        $group = $institution && $groupUlid ? $institution->groups()->where('ulid', $groupUlid)->sharedLock()->first() : null;
        if ($groupUlid && (! $group || ! $group->is_active)) {
            throw ValidationException::withMessages(['institution_group_ulid' => 'Unit / bagian tidak aktif atau tidak terdaftar pada instansi tersebut.']);
        }
        return [$institution, $group];
    }

    private function authorize(User $actor, bool $admin): User
    {
        $actor = ActorAuthorization::lock($actor);
        if (! $actor->is_active || ($admin && ! $actor->is_superadmin)) throw new AuthorizationException;
        return $actor;
    }

    private function validate(array $data, $unique, bool $editing): array
    {
        if (is_string($data['name'] ?? null)) $data['name'] = trim($data['name']);
        return Validator::make($data, [
            'name' => ['required', 'string', 'max:160', $unique],
            'is_active' => $editing ? ['required', 'boolean'] : ['missing'],
        ])->validate();
    }

    private function record(Institution $institution, User $actor, string $action, ?array $before, array $after): void
    {
        if ($before === $after) return;
        DB::table('institution_histories')->insert([
            'institution_id' => $institution->id, 'actor_id' => $actor->id,
            'actor_snapshot' => json_encode($actor->only(['ulid', 'name', 'username']), JSON_THROW_ON_ERROR),
            'action' => $action, 'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
