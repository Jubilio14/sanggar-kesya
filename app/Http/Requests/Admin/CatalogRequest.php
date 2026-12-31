<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use App\Support\CatalogData;

class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin);
    }

    public function rules(): array
    {
        return CatalogData::rules();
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
