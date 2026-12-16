<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class ReceiptTemplateData
{
    public const DEFAULT_BODY = <<<'TEXT'
{{ store_name }}
{{ store_address }}
{{ store_phone }}
--------------------------------
NOTA PENYEWAAN
No: {{ reference }}
Status: {{ status }}
Customer: {{ customer_name }}
HP: {{ customer_phone }}
Ambil: {{ pickup_date }}
Kembali: {{ due_date }}
Durasi: {{ days }}
--------------------------------
{{ items }}
--------------------------------
Subtotal: {{ subtotal }}
Diskon: {{ discount }}
Total sewa: {{ total }}
Metode awal: {{ payment_method }}
Denda dibayar: {{ late_fee }}
Refund: {{ refunded }}
Penerimaan bersih: {{ net }}
{{ returned_at }}
{{ footer }}
TEXT;

    public const VARIABLES = ['store_name', 'store_address', 'store_phone', 'footer', 'reference', 'status', 'customer_name', 'customer_phone', 'pickup_date', 'due_date', 'days', 'items', 'subtotal', 'discount', 'total', 'payment_method', 'late_fee', 'refunded', 'net', 'returned_at'];

    public const REQUIRED = ['reference', 'status', 'customer_name', 'pickup_date', 'due_date', 'items', 'subtotal', 'discount', 'total', 'late_fee', 'refunded', 'net'];

    public static function defaults(): array
    {
        return ['store_name' => 'Sanggar Kesya', 'store_address' => '', 'store_phone' => '', 'footer' => 'Terima kasih telah menyewa di Sanggar Kesya.', 'body' => self::DEFAULT_BODY, 'paper_width' => 58, 'font_size' => 11, 'alignment' => 'left', 'revision' => 1];
    }

    public static function rules(): array
    {
        return ['store_name' => ['required', 'string', 'max:100'], 'store_address' => ['nullable', 'string', 'max:250'], 'store_phone' => ['nullable', 'string', 'max:50'], 'footer' => ['nullable', 'string', 'max:500'], 'body' => ['required', 'string', 'max:4000'], 'paper_width' => ['required', 'integer', 'in:58,80'], 'font_size' => ['required', 'integer', 'between:9,14'], 'alignment' => ['required', 'in:left,center'], 'revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500']];
    }

    /** Defense in depth for legacy or externally modified stored settings. */
    public static function printStyle(array $settings, ?int $width = null): array
    {
        $paper = $width ?? ($settings['paper_width'] ?? 58);
        $font = $settings['font_size'] ?? 11;
        return [
            'width' => in_array($paper, [58, 80], true) ? $paper : 58,
            'fontSize' => is_int($font) && $font >= 9 && $font <= 14 ? $font : 11,
            'alignment' => ($settings['alignment'] ?? null) === 'center' ? 'center' : 'left',
        ];
    }

    public static function validateBody(string $body): void
    {
        preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $body, $matches);
        $tokens = $matches[1];
        $remaining = preg_replace('/\{\{\s*[a-z_]+\s*\}\}/', '', $body);
        if (array_diff($tokens, self::VARIABLES) || str_contains($remaining, '{{') || str_contains($remaining, '}}')) {
            throw ValidationException::withMessages(['body' => 'Gunakan variabel nota yang tersedia saja.']);
        }
        if ($missing = array_diff(self::REQUIRED, $tokens)) {
            throw ValidationException::withMessages(['body' => 'Variabel wajib belum ada: '.implode(', ', $missing)]);
        }
    }

    public static function render(string $body, array $values): string
    {
        // One pass only: user data is never evaluated as a template.
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn ($match) => (string) ($values[$match[1]] ?? ''), $body);
    }
}
