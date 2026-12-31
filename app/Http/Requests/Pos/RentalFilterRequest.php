<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class RentalFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_active;
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:active,cancelled,completed'], 'view' => ['nullable', 'in:returns,history'], 'detail' => ['nullable', 'ulid'], 'mode' => ['nullable', 'in:return,detail']];
    }
}
