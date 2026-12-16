<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RevenueReportRequest;
use App\Services\RevenueReportExportService;
use App\Services\RevenueReportQueryService;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RevenueReportController extends Controller
{
    public function index(RevenueReportRequest $request, RevenueReportQueryService $queries): Response
    {
        return Inertia::render('admin/revenue-report/Index', $queries->report($request->validated()));
    }

    public function export(RevenueReportRequest $request, RevenueReportExportService $exports): StreamedResponse
    {
        return $exports->csv($request->validated());
    }
}
