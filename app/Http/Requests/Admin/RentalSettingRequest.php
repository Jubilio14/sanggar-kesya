<?php

namespace App\Http\Requests\Admin;

use App\Support\RentalSettingData;
use Illuminate\Foundation\Http\FormRequest;

class RentalSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin);
    }

    public function rules(): array
    {
        return RentalSettingData::dailyRateRules();
    }
}
