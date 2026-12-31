<?php

namespace App\Support;

final class CatalogData
{
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'daily_rate_override' => ['sometimes', 'nullable', 'integer', 'between:1,'.RentalSettingData::MAX_RATE],
            'image' => ['sometimes', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:max_width=4000,max_height=4000'],
            'remove_image' => ['sometimes', 'boolean'],
            'image_path' => ['missing'],
            'image_url' => ['missing'],
            'rental_price' => ['missing'],
            'is_active' => ['required', 'boolean'],
            'total_quantity' => ['missing'],
            'rented_quantity' => ['missing'],
            'available_quantity' => ['missing'],
        ];
    }
}
