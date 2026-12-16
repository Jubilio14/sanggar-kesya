<?php

namespace App\Http\Requests\Pos;

use App\Support\RentalReturnData;
use Illuminate\Foundation\Http\FormRequest;

class ReturnRentalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return RentalReturnData::rules();
    }
}
