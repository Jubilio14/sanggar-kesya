<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $ulid
 * @property bool $is_superadmin
 * @property bool $is_active
 * @property string $name
 * @property string $username
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'username', 'password'])]
#[Hidden(['session_version', 'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'is_superadmin' => false,
        'is_active' => true,
        'session_version' => 1,
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->ulid = (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function defaultWorkspaceRoute(): string
    {
        return $this->is_superadmin ? 'admin.dashboard' : 'pos.dashboard';
    }

    /** @return HasMany<UserHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(UserHistory::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'session_version' => 'integer',
            'is_superadmin' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
