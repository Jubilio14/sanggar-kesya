<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RentalSettingRequest;
use App\Services\RentalSettingService;
use App\Support\PageSize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class RentalSettingController extends Controller
{
    public function show(): RedirectResponse
    {
        return to_route('admin.catalog.index');
    }

    public function update(RentalSettingRequest $request, RentalSettingService $service): RedirectResponse
    {
        $filters = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'per_page' => ['nullable', Rule::in(PageSize::OPTIONS)],
            'page' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $service->updateDailyRate($request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Harga default berhasil disimpan.']);

        return to_route('admin.catalog.index', $filters);
    }
}
