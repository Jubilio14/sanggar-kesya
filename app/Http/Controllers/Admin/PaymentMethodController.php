<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Services\PaymentMethodQueryService;
use App\Services\PaymentMethodService;
use App\Support\PageSize;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PaymentMethodController extends Controller
{
    public function index(PaymentMethodQueryService $queries): Response
    {
        return Inertia::render('admin/payment-methods/Index', [...$queries->listing(), 'method' => null]);
    }

    public function show(PaymentMethod $paymentMethod, PaymentMethodQueryService $queries): Response
    {
        return Inertia::render('admin/payment-methods/Index', [...$queries->listing(), ...$queries->detail($paymentMethod)]);
    }

    public function store(PaymentMethodRequest $request, PaymentMethodService $service): RedirectResponse
    {
        return $this->saved($request, $service->save($request->user(), $request->validated()));
    }

    public function update(PaymentMethodRequest $request, PaymentMethod $paymentMethod, PaymentMethodService $service): RedirectResponse
    {
        return $this->saved($request, $service->save($request->user(), $request->validated(), $paymentMethod));
    }

    public function status(PaymentMethodRequest $request, PaymentMethod $paymentMethod, PaymentMethodService $service): RedirectResponse
    {
        return $this->saved($request, $service->setStatus($request->user(), $paymentMethod, $request->validated()));
    }

    private function saved(PaymentMethodRequest $request, PaymentMethod $method): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Metode pembayaran berhasil disimpan.']);
        $size = PageSize::resolve();
        $page = intdiv($method->sort_order - 1, $size) + 1;
        $query = [];
        if ($request->query('per_page') !== null) $query['per_page'] = $size;
        if ($page > 1) $query['page'] = $page;
        return to_route('admin.payment-methods.index', $query);
    }
}
