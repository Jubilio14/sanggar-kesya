<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\ReturnRentalRequest;
use App\Models\Rental;
use App\Services\RentalReturnService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class RentalReturnController extends Controller
{
    public function store(ReturnRentalRequest $request, Rental $rental, RentalReturnService $service): RedirectResponse
    {
        $service->complete($request->user(), $rental, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Barang berhasil dikembalikan. Transaksi selesai.']);
        return to_route('pos.rentals.show', $rental);
    }
}
