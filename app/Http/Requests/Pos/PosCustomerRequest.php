<?php

namespace App\Http\Requests\Pos;

use App\Support\CustomerData;
use Illuminate\Foundation\Http\FormRequest;

class PosCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return CustomerData::identityRules();
    }

    public function messages(): array
    {
        return CustomerData::messages();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CustomerData::normalize($this->only(['name', 'phone', 'address', 'notes'])));
    }
}
