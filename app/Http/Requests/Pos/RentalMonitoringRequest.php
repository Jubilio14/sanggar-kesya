<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class RentalMonitoringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'detail' => ['nullable', 'ulid'],
            'mode' => ['nullable', 'in:return,detail'],
            'period' => ['nullable', 'in:all,overdue,today,tomorrow,upcoming'],
        ];
    }
}
