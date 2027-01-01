<?php

namespace App\Services;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\ActorAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Application entry point for account changes. Keep writes and history in one transaction. */
class UserAccountService
{
    use ProfileValidationRules;
    public function create(string $name, string $username, #[\SensitiveParameter] string $password, ?User $actor = null): User
    {
        return DB::transaction(function () use ($name, $username, $password, $actor) {
            if ($actor !== null) {
                $actor = ActorAuthorization::lock($actor);
                $this->requireSuperadmin($actor);
            }
            $username = Str::lower(trim($username));
            Validator::make(compact('name', 'username', 'password'), [
                ...$this->profileRules(),
                'password' => ['required', 'string', Password::defaults()],
            ])->validate();
            $user = User::create(compact('name', 'username', 'password'));
            $this->record($user, $actor, 'created', null, $this->snapshot($user));

            return $user;
        }, 3);
    }

    /** First superadmin only; trusted console operation, never an HTTP endpoint. */
    public function bootstrapSuperadmin(string $username, ?string $name = null, #[\SensitiveParameter] ?string $password = null): User
    {
        return DB::transaction(function () use ($username, $name, $password) {
            $users = User::query()->orderBy('id')->lockForUpdate()->get();
            if ($users->contains(fn (User $user) => $user->is_superadmin)) {
                throw ValidationException::withMessages(['username' => 'A superadmin already exists.']);
            }
            $user = $users->firstWhere('username', $username);
            if ($user === null) {
                if ($name === null || $password === null) {
                    throw ValidationException::withMessages(['username' => 'Account not found.']);
                }
                $user = $this->create($name, $username, $password);
            }
            $before = $this->snapshot($user);
            $user->forceFill(['is_superadmin' => true, 'is_active' => true])->save();
            $this->record($user, null, 'superadmin_bootstrapped', $before, $this->snapshot($user));
            $this->revokeSessions($user);

            return $user;
        }, 3);
    }

    public function updateProfile(User $actor, string $name, string $username): void
    {
        DB::transaction(function () use ($actor, $name, $username) {
            $user = ActorAuthorization::lock($actor);
            $this->requireActive($user);
            $name = trim($name);
            $username = Str::lower(trim($username));
            Validator::make(compact('name', 'username'), $this->profileRules($user->id))->validate();
            $before = $this->snapshot($user);
            $user->update(compact('name', 'username'));
            if ($before !== $this->snapshot($user)) {
                $this->record($user, $user, 'profile_updated', $before, $this->snapshot($user), $before);
            }
        }, 3);
    }

    /** Edit an account's identity without changing its password or privileges. */
    public function updateIdentity(User $actor, User $target, string $name, string $username): void
    {
        DB::transaction(function () use ($actor, $target, $name, $username) {
            $users = User::query()->whereIn('id', [$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = ActorAuthorization::current($actor, $users->get($actor->id));
            $this->requireSuperadmin($actor);
            $user = $users->get($target->id) ?? throw new AuthorizationException;
            $name = trim($name);
            $username = Str::lower(trim($username));
            Validator::make(compact('name', 'username'), $this->profileRules($user->id))->validate();
            $before = $this->snapshot($user);
            $user->update(compact('name', 'username'));
            if ($before !== $this->snapshot($user)) {
                $this->record($user, $actor, 'profile_updated', $before, $this->snapshot($user), $actor->is($user) ? $before : null);
            }
        }, 3);
    }

    public function changePassword(User $actor, #[\SensitiveParameter] string $current, #[\SensitiveParameter] string $password, string $sessionId): User
    {
        return DB::transaction(function () use ($actor, $current, $password, $sessionId) {
            $user = ActorAuthorization::lock($actor);
            $this->requireActive($user);
            if (! Hash::check($current, $user->password)) {
                throw ValidationException::withMessages(['current_password' => __('The password is incorrect.')]);
            }
            Validator::make(['password' => $password], [
                'password' => ['required', 'string', Password::defaults()],
            ])->validate();
            if (Hash::check($password, $user->password)) {
                throw ValidationException::withMessages(['password' => 'Password baru harus berbeda dari password saat ini.']);
            }
            $user->update(['password' => $password]);
            $this->revokeSessions($user, $sessionId);
            $this->record($user, $user, 'password_changed');

            return $user;
        }, 3);
    }

    /** Intended for the future admin panel; caller confirms the new password. */
    public function resetPassword(User $actor, User $target, #[\SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($actor, $target, $password) {
            $users = User::query()->whereIn('id', [$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = ActorAuthorization::current($actor, $users->get($actor->id));
            $this->requireSuperadmin($actor);
            $user = $users->get($target->id) ?? throw new AuthorizationException;
            Validator::make(['password' => $password], [
                'password' => ['required', 'string', Password::defaults()],
            ])->validate();
            $user->update(['password' => $password]);
            $this->revokeSessions($user);
            $this->record($user, $actor, 'password_reset');
        }, 3);
    }

    /** Serializes access changes so concurrent demotions cannot remove the last active superadmin. */
    public function setAccess(User $actor, User $target, bool $active, bool $superadmin): void
    {
        DB::transaction(function () use ($actor, $target, $active, $superadmin) {
            $users = User::query()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = ActorAuthorization::current($actor, $users->get($actor->id));
            $this->requireSuperadmin($actor);
            $user = $users->get($target->id) ?? throw new AuthorizationException;
            if ($user->is_active && $user->is_superadmin && (! $active || ! $superadmin)
                && ! $users->contains(fn (User $other) => $other->id !== $user->id && $other->is_active && $other->is_superadmin)) {
                throw ValidationException::withMessages(['is_superadmin' => 'At least one active superadmin must remain.']);
            }
            $before = $this->snapshot($user);
            $user->forceFill(['is_active' => $active, 'is_superadmin' => $superadmin]);
            if (! $user->isDirty()) {
                return;
            }
            $user->save();
            $this->revokeSessions($user);
            $this->record($user, $actor, 'access_updated', $before, $this->snapshot($user), $actor->is($user) ? $before : null);
        }, 3);
    }

    private function requireActive(?User $user): void
    {
        if (! $user?->is_active) {
            throw new AuthorizationException;
        }
    }

    private function requireSuperadmin(?User $user): void
    {
        $this->requireActive($user);
        if (! $user?->is_superadmin) {
            throw new AuthorizationException;
        }
    }

    private function revokeSessions(User $user, ?string $except = null): void
    {
        $user->forceFill([
            'remember_token' => Str::random(60),
            'session_version' => $user->session_version + 1,
        ])->save();
        $sessions = DB::table('sessions')->where('user_id', $user->id);
        if ($except !== null) {
            $sessions->where('id', '!=', $except);
        }
        $sessions->delete();
    }

    /** @return array<string, mixed> */
    private function snapshot(User $user): array
    {
        return $user->only(['ulid', 'name', 'username', 'is_active', 'is_superadmin']);
    }

    /** @param array<string, mixed>|null $before @param array<string, mixed>|null $after */
    private function record(User $user, ?User $actor, string $action, ?array $before = null, ?array $after = null, ?array $actorBefore = null): void
    {
        $user->histories()->create([
            'actor_id' => $actor?->id,
            'actor_snapshot' => $actor === null ? null : array_intersect_key(
                $actorBefore ?? $this->snapshot($actor), array_flip(['ulid', 'name', 'username'])
            ),
            'action' => $action,
            'before' => $before,
            'after' => $after,
        ]);
    }
}
