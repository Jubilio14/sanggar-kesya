<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\PosSearchRequest;
use App\Http\Requests\Pos\StoreRentalRequest;
use App\Services\RentalQueryService;
use App\Services\RentalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RentalController extends Controller
{
    public function products(PosSearchRequest $request, RentalQueryService $queries): JsonResponse
    {
        return response()->json(['data' => $queries->products(trim($request->validated('search') ?? ''))])->header('Cache-Control', 'no-store');
    }

    public function paymentMethods(Request $request, RentalQueryService $queries): JsonResponse
    {
        abort_unless($request->user()?->is_active, 403);
        return response()->json(['data' => $queries->paymentMethods()])->header('Cache-Control', 'no-store');
    }

    public function store(StoreRentalRequest $request, RentalService $service): JsonResponse
    {
        $rental = $service->create($request->user(), $request->validated());
        return response()->json(['data' => RentalQueryService::present($rental)], $rental->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'no-store');
    }
}
