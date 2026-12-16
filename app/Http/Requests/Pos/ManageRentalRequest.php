<?php

namespace App\Http\Requests\Pos;

use App\Support\RentalManagementData;
use Illuminate\Foundation\Http\FormRequest;

class ManageRentalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin);
    }

    public function rules(): array
    {
        return RentalManagementData::rules($this->routeIs('pos.rentals.cancel'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(RentalManagementData::normalize($this->all()));
    }
}
