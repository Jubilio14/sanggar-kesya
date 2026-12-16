<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateUserAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin
            && ! $this->user()->is($this->route('user')));
    }

    public function rules(): array
    {
        return [
            'is_active' => ['required', 'boolean'],
            'is_superadmin' => ['required', 'boolean'],
            'current_password' => ['required', 'string', 'current_password'],
        ];
    }
}
