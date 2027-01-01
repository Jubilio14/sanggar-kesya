<?php

namespace App\Services;

use App\Models\User;
use App\Support\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read the authoritative append-only histories, rather than recording business
 * requests a second time. Rejected writes, rollbacks and checkout retries do
 * not create extra events. Session events are the only new history source.
 */
final class ActivityLogQueryService
{
    private const SOURCES = [
        'session' => ['session_activity_logs', 'Akun', ['login' => 'Masuk ke Sanggar Kesya', 'logout' => 'Keluar dari Sanggar Kesya']],
        'rental' => ['rental_histories', 'Transaksi', [
            'created' => 'Membuat transaksi sewa', 'settled' => 'Mencatat pelunasan',
            'returned' => 'Menyelesaikan pengembalian', 'updated' => 'Mengubah transaksi', 'cancelled' => 'Membatalkan transaksi',
        ]],
        'customer' => ['customer_histories', 'Pelanggan', [
            'created' => 'Menambah pelanggan', 'updated' => 'Mengubah pelanggan',
            'activated' => 'Mengaktifkan pelanggan', 'deactivated' => 'Menonaktifkan pelanggan',
        ]],
        'institution' => ['institution_histories', 'Instansi', [
            'institution_saved' => 'Menyimpan instansi', 'group_saved' => 'Menyimpan unit / bagian',
        ]],
        'product' => ['product_histories', 'Master barang', [
            'created' => 'Menambah barang', 'updated' => 'Mengubah barang',
            'activated' => 'Mengaktifkan barang', 'deactivated' => 'Menonaktifkan barang',
        ]],
        'user' => ['user_histories', 'Pengguna', [
            'created' => 'Membuat akun pengguna', 'profile_updated' => 'Mengubah profil akun',
            'password_changed' => 'Mengganti password', 'password_reset' => 'Mereset password',
            'access_updated' => 'Mengubah akses pengguna', 'superadmin_bootstrapped' => 'Menyiapkan superadmin',
            'foundation_initialized' => 'Menginisialisasi akun pengguna',
        ]],
        'payment' => ['payment_method_histories', 'Metode pembayaran', [
            'created' => 'Menambah metode pembayaran', 'updated' => 'Mengubah metode pembayaran',
            'activated' => 'Mengaktifkan metode pembayaran', 'deactivated' => 'Menonaktifkan metode pembayaran',
        ]],
        'setting' => ['rental_setting_histories', 'Tarif dan pengaturan', [
            'created' => 'Menginisialisasi pengaturan sewa', 'updated' => 'Mengubah pengaturan sewa',
        ]],
        'receipt' => ['receipt_template_histories', 'Template nota', [
            'created' => 'Menginisialisasi template nota', 'updated' => 'Mengubah template nota',
        ]],
        'category' => ['category_histories', 'Kategori lama', [
            'created' => 'Menambah kategori barang', 'updated' => 'Mengubah kategori barang',
            'activated' => 'Mengaktifkan kategori barang', 'deactivated' => 'Menonaktifkan kategori barang',
        ]],
    ];

    public static function types(): array
    {
        $types = ['' => 'Semua aktivitas', 'session:login' => 'Login', 'session:logout' => 'Logout',
            'rental' => 'Semua transaksi', 'rental:created' => 'Transaksi baru', 'rental:settled' => 'Pelunasan',
            'rental:returned' => 'Pengembalian', 'rental:updated' => 'Edit transaksi', 'rental:cancelled' => 'Pembatalan'];
        foreach (self::SOURCES as $source => [, $category]) {
            if (! in_array($source, ['session', 'rental'], true)) $types[$source] = $category;
        }
        return $types;
    }

    public function listing(array $filters): array
    {
        $users = User::query()->orderBy('name')->orderBy('id')->get(['ulid', 'name', 'username', 'is_active']);
        return [
            'filters' => $filters,
            'types' => collect(self::types())->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'users' => $users,
            'rows' => $this->query($filters)->paginate(PageSize::resolve())->withQueryString()->through($this->row(...)),
            'export_url' => route('admin.activity-log.export', $filters),
        ];
    }

    public function query(array $filters): Builder
    {
        [$selectedSource, $selectedAction] = array_pad(explode(':', $filters['type'], 2), 2, null);
        // UTC storage, inclusive WIB calendar dates.
        $from = $filters['from'] ? CarbonImmutable::parse($filters['from'], 'Asia/Jakarta')->startOfDay()->utc() : null;
        $until = $filters['to'] ? CarbonImmutable::parse($filters['to'], 'Asia/Jakarta')->addDay()->startOfDay()->utc() : null;
        $union = null;

        foreach (self::SOURCES as $source => [$table, $category, $actions]) {
            if ($selectedSource !== '' && $selectedSource !== $source) continue;

            // Names come from the historical snapshot when available. Old records
            // without one are explicitly marked as using the account's current name.
            // MySQL JSON_VALUE returns binary-collated UTF-8 by default; normalize
            // it to the same text collation across all historical sources.
            $jsonName = static fn (string $column, string $key): string =>
                "CONVERT(JSON_VALUE(h.`$column`, '$.$key') USING utf8mb4) COLLATE utf8mb4_unicode_ci";
            $name = $source === 'category' ? 'NULL' : $jsonName('actor_snapshot', 'name');
            $username = $source === 'category' ? 'NULL' : $jsonName('actor_snapshot', 'username');
            $afterName = $jsonName('after', 'name');
            $beforeName = $jsonName('before', 'name');
            $actorName = "COALESCE($name, CASE WHEN h.actor_id IS NULL THEN 'Sistem' ELSE CONCAT(COALESCE(a.name, 'Pengguna'), ' (nama saat ini)') END)";
            $actorUsername = "COALESCE($username, a.username, '')";

            $query = DB::table($table.' as h')->leftJoin('users as a', 'a.id', '=', 'h.actor_id');
            $subject = match ($source) {
                'session', 'setting', 'receipt' => "''",
                // LPAD truncates long IDs, so pad only IDs shorter than six digits.
                'rental' => "CONCAT('SK-', LPAD(CAST(h.rental_id AS CHAR), GREATEST(6, CHAR_LENGTH(CAST(h.rental_id AS CHAR))), '0'))",
                default => "COALESCE($afterName, $beforeName, '')",
            };
            $related = 'NULL';
            if ($source === 'rental') {
                $query->join('rentals as r', 'r.id', '=', 'h.rental_id');
                $related = 'r.ulid';
            } elseif ($source === 'user') {
                // Password/access events may have no target snapshot. No credential
                // fields are selected; the current account name is explicitly marked.
                $query->join('users as target', 'target.id', '=', 'h.user_id');
                $subject = "COALESCE($afterName, $beforeName, CONCAT(target.name, ' (nama saat ini)'))";
            }
            $reason = in_array($source, ['session', 'user', 'institution'], true) ? 'NULL' : 'h.reason';
            $labelSql = 'CASE h.action';
            $labelBindings = [];
            foreach ($actions as $code => $label) {
                $labelSql .= ' WHEN ? THEN ?';
                array_push($labelBindings, $code, $label);
            }
            $labelSql .= ' ELSE ? END';
            $labelBindings[] = 'Aktivitas '.$category;

            $query->selectRaw("h.id as event_id, h.created_at, h.action, ? as event_source, ? as category,
                $actorName as actor_name, $actorUsername as actor_username, $subject as subject,
                $related as related_ulid, $reason as reason, $labelSql as event_label",
                [$source, $category, ...$labelBindings]);
            if ($selectedAction !== null) $query->where('h.action', $selectedAction);
            if ($filters['user'] === 'system') $query->whereNull('h.actor_id');
            elseif ($filters['user'] !== '') $query->where('a.ulid', $filters['user']);
            if ($from !== null) $query->where('h.created_at', '>=', $from);
            if ($until !== null) $query->where('h.created_at', '<', $until);

            $union = $union === null ? $query : $union->unionAll($query);
        }

        $feed = DB::query()->fromSub($union, 'activity');
        if ($filters['search'] !== '') {
            // Literal substring search, not a user-provided SQL wildcard pattern.
            $feed->where(function (Builder $query) use ($filters) {
                foreach (['actor_name', 'actor_username', 'subject', 'event_label', 'category'] as $column) {
                    $query->orWhereRaw("LOCATE(LOWER(CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci), LOWER(CONVERT($column USING utf8mb4) COLLATE utf8mb4_unicode_ci)) > 0", [$filters['search']]);
                }
            });
        }
        return $feed->orderByDesc('created_at')
            ->orderByDesc('event_id')->orderBy('event_source');
    }

    public function row(object $entry): array
    {
        $date = CarbonImmutable::parse($entry->created_at, 'UTC')->timezone('Asia/Jakarta');
        return [
            'key' => $entry->event_source.':'.$entry->event_id,
            'source' => $entry->event_source, 'action' => $entry->action, 'category' => $entry->category,
            'actor_name' => $entry->actor_name, 'actor_username' => $entry->actor_username,
            'label' => $entry->event_label, 'subject' => $entry->subject, 'reason' => $entry->reason,
            'date' => $date->toDateString(), 'time' => $date->format('H:i:s'),
            'occurred_at' => $date->format('Y-m-d H:i:s'),
            'detail_url' => $entry->event_source === 'rental' && $entry->related_ulid
                ? route('admin.rentals.index', ['search' => $entry->subject, 'detail' => $entry->related_ulid]) : null,
        ];
    }
}
