<?php

namespace App\Console\Commands;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class BootstrapSuperadmin extends Command
{
    use ProfileValidationRules;

    protected $signature = 'kesya:bootstrap-superadmin {--existing : Promote an existing username without changing its password}';

    protected $description = 'Provision the first superadmin (trusted console only)';

    public function handle(UserAccountService $accounts): int
    {
        if (User::query()->where('is_superadmin', true)->exists()) {
            $this->error('A superadmin already exists.');

            return self::FAILURE;
        }

        $username = Str::lower(trim((string) $this->ask('Username')));
        $name = null;
        $password = null;
        if ($this->option('existing')) {
            if (! User::query()->where('username', $username)->exists()) {
                $this->error('Account not found.');

                return self::FAILURE;
            }
            if (! $this->confirm('Promote this existing account to superadmin?')) {
                return self::FAILURE;
            }
        } else {
            $name = $this->ask('Name');
            $password = $this->secret('Password');
            $validator = Validator::make([
                'name' => $name,
                'username' => $username,
                'password' => $password,
                'password_confirmation' => $this->secret('Confirm password'),
            ], [
                ...$this->profileRules(),
                'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            ]);
            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $this->error($message);
                }

                return self::FAILURE;
            }
        }

        try {
            $accounts->bootstrapSuperadmin($username, $name, $password);
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('First superadmin provisioned. Sign in again.');

        return self::SUCCESS;
    }
}
