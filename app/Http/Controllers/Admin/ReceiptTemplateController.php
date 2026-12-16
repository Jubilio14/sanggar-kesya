<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReceiptTemplateRequest;
use App\Services\ReceiptQueryService;
use App\Services\ReceiptTemplateService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ReceiptTemplateController extends Controller
{
    public function show(ReceiptQueryService $queries): Response
    {
        return Inertia::render('admin/receipt-template/Index', $queries->settings());
    }

    public function update(ReceiptTemplateRequest $request, ReceiptTemplateService $service): RedirectResponse
    {
        $service->update($request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Template nota berhasil disimpan.']);
        return to_route('admin.receipt-template.show');
    }
}
