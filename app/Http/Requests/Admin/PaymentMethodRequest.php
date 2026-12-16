<?php

namespace App\Http\Requests\Admin;

use App\Support\PaymentMethodData;
use Illuminate\Foundation\Http\FormRequest;

class PaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin);
    }

    public function rules(): array
    {
        return PaymentMethodData::rules($this->route('paymentMethod'), $this->routeIs('admin.payment-methods.status'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(PaymentMethodData::normalize($this->only(['name', 'reason'])));
    }
}
