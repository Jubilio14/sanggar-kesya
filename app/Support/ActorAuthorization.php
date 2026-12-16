<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/** Recheck the authenticated actor after taking the write lock, not just at HTTP entry. */
final class ActorAuthorization
{
    public static function lock(User $actor): User
    {
        return self::current($actor, User::query()->lockForUpdate()->find($actor->getKey()));
    }

    /** For operations that acquire multiple user locks in a deterministic order. */
    public static function current(User $actor, ?User $current): User
    {
        if (! $current || ! $current->is($actor) || ! $current->is_active
            || (int) $current->session_version !== (int) $actor->session_version) {
            throw new AuthorizationException;
        }

        return $current;
    }
}
