<?php

namespace App\Console\Commands;

use App\Concerns\ProfileValidationRules;
use App\Services\UserAccountService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateLocalUser extends Command
{
    use ProfileValidationRules;

    protected $signature = 'kesya:create-local-user';

    protected $description = 'Create a temporary local development account';

    public function handle(UserAccountService $accounts): int
    {
        if (! app()->isLocal()) {
            $this->error('This command is available only in the local environment.');

            return self::FAILURE;
        }

        $data = [
            'name' => $this->ask('Name'),
            'username' => Str::lower(trim((string) $this->ask('Username'))),
            'password' => $this->secret('Password (minimum 8 characters)'),
            'password_confirmation' => $this->secret('Confirm password'),
        ];

        $validator = Validator::make($data, [
            ...$this->profileRules(),
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $accounts->create($data['name'], $data['username'], $data['password']);
        $this->info('Local account created.');

        return self::SUCCESS;
    }
}
