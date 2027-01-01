<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogQueryService;
use App\Services\RevenueReportExportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ActivityLogController extends Controller
{
    public function index(Request $request, ActivityLogQueryService $queries): Response
    {
        return Inertia::render('admin/activity-log/Index', $queries->listing($this->filters($request)));
    }

    public function export(Request $request, ActivityLogQueryService $queries): StreamedResponse
    {
        $feed = $queries->query($this->filters($request));

        return response()->streamDownload(function () use ($feed, $queries) {
            $output = fopen('php://output', 'w');
            try {
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['Waktu (WIB)', 'Pengguna', 'Username', 'Jenis aktivitas', 'Aktivitas', 'Referensi', 'Catatan'], ',', '"', '');
                foreach ($feed->cursor() as $entry) {
                    $row = $queries->row($entry);
                    $values = array_map(
                        fn ($value) => RevenueReportExportService::safeText((string) ($value ?? '')),
                        [$row['occurred_at'], $row['actor_name'], $row['actor_username'], $row['category'], $row['label'], $row['subject'], $row['reason']],
                    );
                    fputcsv($output, $values, ',', '"', '');
                }
            } finally {
                fclose($output);
            }
        }, 'log-aktivitas-'.now('Asia/Jakarta')->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:160'],
            'type' => ['bail', 'nullable', 'string', Rule::in(array_keys(ActivityLogQueryService::types()))],
            'user' => ['bail', 'nullable', 'string', 'max:26', ...($request->input('user') === 'system' ? [] : ['ulid', Rule::exists('users', 'ulid')])],
            'from' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-02', 'before_or_equal:9999-12-30'],
            'to' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-02', 'before_or_equal:9999-12-30', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);

        return [
            'search' => trim($data['search'] ?? ''), 'type' => $data['type'] ?? '',
            'user' => $data['user'] ?? '', 'from' => $data['from'] ?? '', 'to' => $data['to'] ?? '',
        ];
    }
}
