<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Rental;
use App\Services\ReceiptQueryService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RentalReceiptController extends Controller
{
    public function show(Request $request, Rental $rental, ReceiptQueryService $queries): Response
    {
        $input = $request->validate(['width' => ['nullable', 'integer', 'in:58,80']]);
        return response()->view('pos.receipt', $queries->receipt($rental, isset($input['width']) ? (int) $input['width'] : null))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
