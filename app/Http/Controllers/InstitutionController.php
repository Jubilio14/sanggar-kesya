<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\InstitutionGroup;
use App\Services\InstitutionService;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InstitutionController extends Controller
{
    public function index(Request $request)
    {
        $search = trim($request->validate(['search' => ['nullable', 'string', 'max:160']])['search'] ?? '');
        return Inertia::render('admin/institutions/Index', [
            'rows' => $this->query($search)->with('groups')->paginate(PageSize::resolve())->withQueryString()->through(fn ($i) => InstitutionService::present($i)),
            'filters' => ['search' => $search],
        ]);
    }

    public function options(Request $request)
    {
        $search = trim($request->validate(['search' => ['nullable', 'string', 'max:160']])['search'] ?? '');
        $rows = $this->query($search)->where('is_active', true)->with(['groups' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
            ->paginate(PageSize::resolve(25, 'per_page', PageSize::POS_OPTIONS))->through(fn ($i) => InstitutionService::present($i));
        return response()->json(['data' => PageSize::pos($rows)])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, InstitutionService $service)
    {
        $institution = $service->save($request->user(), $request->all());
        return response()->json(['data' => InstitutionService::present($institution)], 201)->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, Institution $institution, InstitutionService $service)
    {
        return response()->json(['data' => InstitutionService::present($service->save($request->user(), $request->all(), $institution))])->header('Cache-Control', 'no-store');
    }

    public function storeGroup(Request $request, Institution $institution, InstitutionService $service)
    {
        return response()->json(['data' => $service->saveGroup($request->user(), $institution, $request->all())->only(['ulid', 'name', 'is_active'])], 201)->header('Cache-Control', 'no-store');
    }

    public function updateGroup(Request $request, Institution $institution, InstitutionGroup $group, InstitutionService $service)
    {
        return response()->json(['data' => $service->saveGroup($request->user(), $institution, $request->all(), $group)->only(['ulid', 'name', 'is_active'])])->header('Cache-Control', 'no-store');
    }

    private function query(string $search)
    {
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
        return Institution::query()->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])->orWhereHas('groups', fn ($g) => $g->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]))))->orderBy('name')->orderBy('id');
    }
}
