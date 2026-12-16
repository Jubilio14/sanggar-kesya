<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CatalogRequest;
use App\Models\Product;
use App\Services\CatalogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? '';
        $query = Product::query();
        $query->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))
            ->when($status !== '', fn ($q) => $q->where('is_active', $status === 'active'));
        $rows = $query->orderBy('name')->orderBy('id')->paginate(20)->withQueryString()->through(fn ($model) => $this->present($model));
        return Inertia::render('admin/catalog/Index', [
            'rows' => $rows,
            'filters' => compact('search', 'status'),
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

    public function stock(CatalogRequest $request, Product $product, CatalogService $service): RedirectResponse
    {
        return $this->save(fn () => $service->adjustStock($request->user(), $product, (int) $request->validated('delta'), $request->validated('reason')), 'Stok berhasil disesuaikan.');
    }

    public function productHistory(Product $product): Response
    {
        return $this->history($product);
    }

    private function history(Product $model): Response
    {
        $history = $model->histories()->with('actor:id,name,username')->latest('id')->paginate(20)->through(fn ($entry) => [
            'id' => $entry->id, 'action' => $entry->action, 'before' => $entry->before, 'after' => $entry->after,
            'reason' => $entry->reason, 'actor' => $entry->actor_snapshot === null
                ? $entry->actor?->only(['name', 'username'])
                : array_intersect_key($entry->actor_snapshot, array_flip(['name', 'username'])),
            'actor_is_historical' => $entry->actor_snapshot !== null, 'created_at' => $entry->created_at?->toIso8601String(),
        ]);
        return Inertia::render('admin/catalog/History', ['item' => $this->present($model), 'histories' => $history]);
    }

    private function present(Product $model): array
    {
        $base = $model->only(['ulid', 'name', 'is_active']);
        return [...$base, ...$model->only(['rental_price', 'total_quantity', 'rented_quantity']), 'available_quantity' => $model->available_quantity];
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
