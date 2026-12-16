<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin);
    }

    public function rules(): array
    {
        if ($this->routeIs('admin.products.stock')) {
            return ['delta' => ['required', 'integer', 'between:-1000000,1000000', 'not_in:0'], 'reason' => ['required', 'string', 'max:500']];
        }
        return [
            'name' => ['required', 'string', 'max:160'],
            'rental_price' => ['required', 'integer', 'between:0,1000000000'],
            'is_active' => ['required', 'boolean'],
            // Existing stock can ONLY be changed through the stock action.
            'total_quantity' => $this->routeIs('admin.products.store') ? ['required', 'integer', 'between:0,1000000'] : ['prohibited'],
            'rented_quantity' => ['prohibited'],
            'available_quantity' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'reason'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }
}
