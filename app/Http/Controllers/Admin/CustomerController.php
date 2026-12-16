<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomerFilterRequest;
use App\Http\Requests\Admin\CustomerRequest;
use App\Models\Customer;
use App\Services\CustomerQueryService;
use App\Services\CustomerService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(CustomerFilterRequest $request, CustomerQueryService $queries): Response
    {
        $search = trim($request->validated('search') ?? '');
        $status = $request->validated('status') ?? '';
        return Inertia::render('admin/customers/Index', [
            'rows' => $queries->listing($search, $status),
            'filters' => compact('search', 'status'),
        ]);
    }

    public function store(CustomerRequest $request, CustomerService $service): RedirectResponse
    {
        $customer = $service->save($request->user(), $request->validated());
        return $this->saved($customer, 'Pelanggan berhasil ditambahkan.');
    }

    public function show(Customer $customer, CustomerQueryService $queries): Response
    {
        return Inertia::render('admin/customers/Show', [
            'customer' => $queries->present($customer),
            'histories' => $queries->history($customer),
            'rentals' => $queries->rentals($customer),
        ]);
    }

    public function update(CustomerRequest $request, Customer $customer, CustomerService $service): RedirectResponse
    {
        return $this->saved($service->save($request->user(), $request->validated(), $customer), 'Pelanggan berhasil diperbarui.');
    }

    public function status(CustomerRequest $request, Customer $customer, CustomerService $service): RedirectResponse
    {
        return $this->saved($service->setStatus($request->user(), $customer, $request->validated()), 'Status pelanggan berhasil disimpan.');
    }

    private function saved(Customer $customer, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        return to_route('admin.customers.show', $customer);
    }
}
