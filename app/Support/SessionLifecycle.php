<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/** Server-only session version and timestamps; context is a non-credential tab marker. */
class SessionLifecycle
{
    public const KEY = 'kesya.session';

    public static function start(Session $session, User $user): void
    {
        $session->put(self::KEY, self::state($user));
    }

    public static function state(User $user): array
    {
        return [
            'user_id' => $user->getAuthIdentifier(),
            'version' => (int) $user->session_version,
            'context' => Str::random(48),
            'issued_at' => now()->timestamp,
            'last_activity' => now()->timestamp,
        ];
    }

    public static function valid(mixed $state, User $user): bool
    {
        $now = now()->timestamp;

        return is_array($state)
            && ($state['user_id'] ?? null) === $user->getAuthIdentifier()
            && ($state['version'] ?? null) === (int) $user->session_version
            && is_string($state['context'] ?? null)
            && is_int($state['issued_at'] ?? null)
            && is_int($state['last_activity'] ?? null)
            && $now >= $state['issued_at']
            && $now >= $state['last_activity']
            && $now - $state['last_activity'] < max(1, (int) config('session.lifetime')) * 60
            && $now - $state['issued_at'] < max(1, (int) config('session.absolute_lifetime', 720)) * 60;
    }
}
