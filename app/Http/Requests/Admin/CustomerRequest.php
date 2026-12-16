<?php

namespace App\Http\Requests\Admin;

use App\Support\CustomerData;
use Illuminate\Foundation\Http\FormRequest;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin);
    }

    public function rules(): array
    {
        return $this->routeIs('admin.customers.status') ? CustomerData::statusRules() : CustomerData::identityRules();
    }

    public function messages(): array
    {
        return CustomerData::messages();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CustomerData::normalize($this->only(['name', 'phone', 'address', 'notes', 'reason'])));
    }
}
