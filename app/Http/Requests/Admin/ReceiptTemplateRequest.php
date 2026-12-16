<?php

namespace App\Http\Requests\Admin;

use App\Support\ReceiptTemplateData;
use Illuminate\Foundation\Http\FormRequest;

class ReceiptTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin);
    }

    public function rules(): array
    {
        return ReceiptTemplateData::rules();
    }
}
