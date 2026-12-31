<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\RentalMonitoringRequest;
use App\Services\RentalMonitoringQueryService;
use App\Services\RentalManagementQueryService;
use Inertia\Inertia;
use Inertia\Response;

class RentalMonitoringController extends Controller
{
    public function index(RentalMonitoringRequest $request, RentalMonitoringQueryService $queries, RentalManagementQueryService $details): Response
    {
        $data = $request->validated();

        return Inertia::render('pos/rentals/Monitoring', [
            ...$queries->dashboard(trim($data['search'] ?? ''), $data['period'] ?? 'all'),
            'selected_detail' => $details->selectedDetail($data['detail'] ?? null),
            'detail_mode' => $data['mode'] ?? 'detail',
        ]);
    }
}
