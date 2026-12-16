<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\RentalMonitoringRequest;
use App\Services\RentalMonitoringQueryService;
use Inertia\Inertia;
use Inertia\Response;

class RentalMonitoringController extends Controller
{
    public function index(RentalMonitoringRequest $request, RentalMonitoringQueryService $queries): Response
    {
        $data = $request->validated();

        return Inertia::render('pos/rentals/Monitoring', $queries->dashboard(
            trim($data['search'] ?? ''), $data['period'] ?? 'all'
        ));
    }
}
