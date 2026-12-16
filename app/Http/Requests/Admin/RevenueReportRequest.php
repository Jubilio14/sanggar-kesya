<?php

namespace App\Http\Requests\Admin;

use App\Models\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RevenueReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->is_active && $this->user()?->is_superadmin);
    }

    protected function prepareForValidation(): void
    {
        $today = CarbonImmutable::now('Asia/Jakarta');
        $this->mergeIfMissing(['from' => $today->startOfMonth()->toDateString(), 'to' => $today->toDateString(), 'method' => 'all']);
    }

    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'method' => ['bail', 'required', 'string', 'max:26', function ($attribute, $value, $fail) {
                if (! in_array($value, ['all', 'unknown'], true) && ! PaymentMethod::query()->where('ulid', $value)->exists()) {
                    $fail('Metode pembayaran tidak ditemukan.');
                }
            }],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('from') || $validator->errors()->has('to')) return;
            $from = CarbonImmutable::parse($this->input('from'), 'Asia/Jakarta');
            $to = CarbonImmutable::parse($this->input('to'), 'Asia/Jakarta');
            if ($from->diffInDays($to) > 365) $validator->errors()->add('to', 'Periode maksimal 366 hari kalender.');
        }];
    }
}
