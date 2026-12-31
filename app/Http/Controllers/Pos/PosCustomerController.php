<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\PosCustomerRequest;
use App\Http\Requests\Pos\PosSearchRequest;
use App\Services\CustomerQueryService;
use App\Services\CustomerService;
use Illuminate\Http\JsonResponse;

class PosCustomerController extends Controller
{
    public function index(PosSearchRequest $request, CustomerQueryService $queries): JsonResponse
    {
        return response()->json(['data' => $queries->posListing(trim($request->validated('search') ?? ''), $request->boolean('paginate'))])->header('Cache-Control', 'no-store');
    }

    public function store(PosCustomerRequest $request, CustomerService $service, CustomerQueryService $queries): JsonResponse
    {
        $customer = $service->createFromPos($request->user(), $request->validated());

        return response()->json(['data' => $queries->posPresent($customer)], 201)->header('Cache-Control', 'no-store');
    }
}
