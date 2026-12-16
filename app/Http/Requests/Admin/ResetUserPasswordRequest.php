<?php

namespace App\Http\Requests\Admin;

use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class ResetUserPasswordRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin
            && ! $this->user()->is($this->route('user')));
    }

    public function rules(): array
    {
        return [
            'password' => $this->passwordRules(),
            'current_password' => $this->currentPasswordRules(),
        ];
    }
}
