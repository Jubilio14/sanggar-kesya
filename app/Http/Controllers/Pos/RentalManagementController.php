<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\ManageRentalRequest;
use App\Models\Rental;
use App\Services\RentalManagementQueryService;
use App\Services\RentalManagementService;
use Illuminate\Http\RedirectResponse;
use App\Http\Requests\Pos\RentalFilterRequest;
use Inertia\Inertia;
use Inertia\Response;

class RentalManagementController extends Controller
{
    public function index(RentalFilterRequest $request, RentalManagementQueryService $queries): Response
    {
        $data = $request->validated();
        $search = trim($data['search'] ?? '');
        $status = $data['status'] ?? '';
        return Inertia::render('pos/rentals/Index', ['rows' => $queries->listing($search, $status), 'filters' => compact('search', 'status')]);
    }

    public function show(Rental $rental, RentalManagementQueryService $queries): Response
    {
        return Inertia::render('pos/rentals/Show', $queries->detail($rental));
    }

    public function update(ManageRentalRequest $request, Rental $rental, RentalManagementService $service): RedirectResponse
    {
        $service->update($request->user(), $rental, $request->validated());
        return $this->saved($rental, 'Transaksi berhasil diperbarui.');
    }

    public function cancel(ManageRentalRequest $request, Rental $rental, RentalManagementService $service): RedirectResponse
    {
        $service->cancel($request->user(), $rental, $request->validated());
        return $this->saved($rental, 'Transaksi dibatalkan dan alokasi stok dilepas.');
    }

    private function saved(Rental $rental, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        return to_route('pos.rentals.show', $rental);
    }
}
