<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\ManageRentalRequest;
use App\Models\Rental;
use App\Support\RentalWorkspaceRedirect;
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
        return $this->listing($request, $queries, false);
    }

    public function adminIndex(RentalFilterRequest $request, RentalManagementQueryService $queries): Response
    {
        return $this->listing($request, $queries, true);
    }

    private function listing(RentalFilterRequest $request, RentalManagementQueryService $queries, bool $admin): Response
    {
        $data = $request->validated();
        $search = trim($data['search'] ?? '');
        $status = $data['status'] ?? '';
        $view = $admin ? 'history' : ($data['view'] ?? ($status === 'active' ? 'returns' : 'history'));
        if ($view === 'returns') $status = 'active';
        return Inertia::render($admin ? 'admin/rentals/Index' : 'pos/rentals/Index', [
            'rows' => $queries->listing($search, $status),
            'filters' => compact('search', 'status', 'view'),
            'as_of_date' => now('Asia/Jakarta')->toDateString(),
            'selected_detail' => $queries->selectedDetail($data['detail'] ?? null),
            'detail_mode' => $admin ? 'detail' : ($data['mode'] ?? ($view === 'returns' ? 'return' : 'detail')),
        ]);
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
        return $this->saved($rental, 'Transaksi dibatalkan.');
    }

    private function saved(Rental $rental, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        return RentalWorkspaceRedirect::afterMutation(request(), $rental);
    }
}
