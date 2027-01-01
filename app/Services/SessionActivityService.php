<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Authentication events only. Never store passwords, cookies, session tokens or request bodies. */
final class SessionActivityService
{
    public function record(User $user, string $action): void
    {
        if (! in_array($action, ['login', 'logout'], true)) {
            throw new InvalidArgumentException('Unsupported session activity.');
        }

        DB::table('session_activity_logs')->insert([
            'actor_id' => $user->getKey(),
            'actor_snapshot' => json_encode($user->only(['ulid', 'name', 'username']), JSON_THROW_ON_ERROR),
            'action' => $action,
            'created_at' => now(),
        ]);
    }
}
