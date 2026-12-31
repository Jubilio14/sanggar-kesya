<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\ReturnRentalRequest;
use App\Models\Rental;
use App\Support\RentalWorkspaceRedirect;
use App\Services\RentalReturnService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class RentalReturnController extends Controller
{
    public function settle(\Illuminate\Http\Request $request, Rental $rental, \App\Services\RentalPaymentService $service): RedirectResponse
    {
        $service->settle($request->user(), $rental, $request->all());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pembayaran berhasil dilunasi.']);
        return RentalWorkspaceRedirect::afterMutation($request, $rental);
    }

    public function store(ReturnRentalRequest $request, Rental $rental, RentalReturnService $service): RedirectResponse
    {
        $service->complete($request->user(), $rental, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Barang berhasil dikembalikan. Transaksi selesai.']);
        return RentalWorkspaceRedirect::afterMutation($request, $rental);
    }
}
