<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Services\PaymentMethodQueryService;
use App\Services\PaymentMethodService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PaymentMethodController extends Controller
{
    public function index(PaymentMethodQueryService $queries): Response
    {
        return Inertia::render('admin/payment-methods/Index', $queries->listing());
    }

    public function show(PaymentMethod $paymentMethod, PaymentMethodQueryService $queries): Response
    {
        return Inertia::render('admin/payment-methods/Show', $queries->detail($paymentMethod));
    }

    public function store(PaymentMethodRequest $request, PaymentMethodService $service): RedirectResponse
    {
        return $this->saved($service->save($request->user(), $request->validated()));
    }

    public function update(PaymentMethodRequest $request, PaymentMethod $paymentMethod, PaymentMethodService $service): RedirectResponse
    {
        return $this->saved($service->save($request->user(), $request->validated(), $paymentMethod));
    }

    public function status(PaymentMethodRequest $request, PaymentMethod $paymentMethod, PaymentMethodService $service): RedirectResponse
    {
        return $this->saved($service->setStatus($request->user(), $paymentMethod, $request->validated()));
    }

    private function saved(PaymentMethod $method): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Metode pembayaran berhasil disimpan.']);
        return to_route('admin.payment-methods.show', $method);
    }
}
