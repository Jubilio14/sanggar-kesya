<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\PosSearchRequest;
use App\Http\Requests\Pos\StoreRentalRequest;
use App\Services\RentalQueryService;
use App\Services\RentalService;
use App\Services\RentalSettingQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RentalController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('pos/rentals/Create', ['today' => now('Asia/Jakarta')->toDateString()]);
    }

    public function products(PosSearchRequest $request, RentalQueryService $queries): JsonResponse
    {
        $quote = $request->validate([
            'product_ulids' => ['sometimes', 'array', 'min:1', 'max:100'],
            'product_ulids.*' => ['required', 'ulid', 'distinct:ignore_case'],
        ]);
        return response()->json(['data' => $queries->products(trim($request->validated('search') ?? ''), $quote['product_ulids'] ?? null, $request->boolean('paginate'))])->header('Cache-Control', 'no-store');
    }

    public function paymentMethods(Request $request, RentalQueryService $queries): JsonResponse
    {
        abort_unless($request->user()?->is_active, 403);
        return response()->json(['data' => $queries->paymentMethods()])->header('Cache-Control', 'no-store');
    }

    public function lateFeePolicy(Request $request, RentalSettingQueryService $queries): JsonResponse
    {
        abort_unless($request->user()?->is_active, 403);
        return response()->json(['data' => $queries->current()])->header('Cache-Control', 'no-store');
    }

    public function store(StoreRentalRequest $request, RentalService $service): JsonResponse
    {
        $rental = $service->create($request->user(), $request->validated());
        return response()->json(['data' => RentalQueryService::present($rental)], $rental->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'no-store');
    }
}
