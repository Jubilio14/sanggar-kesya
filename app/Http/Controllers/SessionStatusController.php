<?php

namespace App\Http\Controllers;

use App\Support\SessionLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionStatusController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'context' => $request->session()->get(SessionLifecycle::KEY.'.context'),
        ]);
    }
}
