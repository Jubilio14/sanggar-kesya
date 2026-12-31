<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\ReceiptTemplateData;

class ReceiptTemplate extends Model
{
    protected $fillable = ['store_name', 'store_address', 'store_phone', 'footer', 'body', 'paper_width', 'font_size', 'alignment', 'layout_mode', 'revision'];

    protected function casts(): array
    {
        return ['paper_width' => 'integer', 'font_size' => 'integer', 'revision' => 'integer'];
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ReceiptTemplateHistory::class);
    }

    public function snapshot(): array
    {
        return $this->only(array_keys(ReceiptTemplateData::defaults()));
    }
}
