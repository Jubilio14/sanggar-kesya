<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RentalSettingRequest;
use App\Services\RentalSettingQueryService;
use App\Services\RentalSettingService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class RentalSettingController extends Controller
{
    public function show(RentalSettingQueryService $queries): Response
    {
        return Inertia::render('admin/rental-settings/Index', [
            'settings' => $queries->current(), 'histories' => $queries->history(),
        ]);
    }

    public function update(RentalSettingRequest $request, RentalSettingService $service): RedirectResponse
    {
        $service->update($request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan penyewaan berhasil disimpan.']);
        return to_route('admin.rental-settings.show');
    }
}
