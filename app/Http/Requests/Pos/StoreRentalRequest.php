<?php

namespace App\Http\Requests\Pos;

use App\Support\RentalData;
use Illuminate\Foundation\Http\FormRequest;

class StoreRentalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return RentalData::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(RentalData::normalize($this->all()));
    }
}
