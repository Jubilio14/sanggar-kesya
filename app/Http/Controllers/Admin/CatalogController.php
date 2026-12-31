<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CatalogRequest;
use App\Models\Product;
use App\Models\RentalSetting;
use App\Services\CatalogService;
use App\Services\CatalogQueryService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function index(Request $request, CatalogQueryService $queries): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? '';
        $setting = RentalSetting::query()->findOrFail(RentalSetting::SINGLETON_ID);
        return Inertia::render('admin/catalog/Index', [
            'rows' => $queries->listing($search, $status),
            'filters' => compact('search', 'status'),
            'default_daily_rate' => $setting->daily_rate,
            'default_daily_rate_revision' => $setting->revision,
        ]);
    }

    public function storeProduct(CatalogRequest $request, CatalogService $service): RedirectResponse
    {
        return $this->save(fn () => $service->saveProduct($request->user(), $request->validated()), 'Barang berhasil dibuat.');
    }

    public function updateProduct(CatalogRequest $request, Product $product, CatalogService $service): RedirectResponse
    {
        return $this->save(fn () => $service->saveProduct($request->user(), $request->validated(), $product), 'Barang berhasil diperbarui.');
    }

    public function productHistory(Product $product, CatalogQueryService $queries): Response
    {
        return Inertia::render('admin/catalog/History', [
            'item' => $queries->present($product),
            'histories' => $queries->history($product),
        ]);
    }

    private function save(callable $operation, string $message): RedirectResponse
    {
        try {
            $operation();
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['name' => 'Nama sudah digunakan.']);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        return to_route('admin.catalog.index');
    }
}
