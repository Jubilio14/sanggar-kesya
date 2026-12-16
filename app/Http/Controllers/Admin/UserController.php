<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserAccessRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use App\Models\UserHistory;
use App\Services\UserAccountService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? '';

        $users = User::query()
            ->select(['ulid', 'name', 'username', 'is_active', 'is_superadmin', 'created_at'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
                    $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("username LIKE ? ESCAPE '!'", [$pattern]);
                });
            })
            ->when($status !== '', fn ($query) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')->orderBy('id')
            ->paginate(15)->withQueryString();

        return Inertia::render('admin/users/Index', [
            'users' => $users,
            'filters' => compact('search', 'status'),
        ]);
    }

    public function store(StoreUserRequest $request, UserAccountService $accounts): RedirectResponse
    {
        try {
            $user = $accounts->create($request->validated('name'), $request->validated('username'), $request->validated('password'), $request->user());
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['username' => 'Username sudah digunakan.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun berhasil dibuat.']);

        return to_route('admin.users.show', $user);
    }

    public function show(Request $request, User $user): Response
    {
        $histories = $user->histories()->with('actor:id,name,username')->latest('id')
            ->paginate(15, ['*'], 'history_page')->withQueryString()
            ->through(fn (UserHistory $history) => [
                'id' => $history->id,
                'action' => $history->action,
                'actor' => $history->actor_snapshot === null
                    ? $history->actor?->only(['name', 'username'])
                    : array_intersect_key($history->actor_snapshot, array_flip(['name', 'username'])),
                'actor_is_historical' => $history->actor_snapshot !== null,
                'before' => $this->safeSnapshot($history->before),
                'after' => $this->safeSnapshot($history->after),
                'created_at' => $history->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/users/Show', [
            'account' => $user->only(['ulid', 'name', 'username', 'is_active', 'is_superadmin', 'created_at']),
            'isSelf' => $request->user()->is($user),
            'histories' => $histories,
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        try {
            $accounts->updateIdentity($request->user(), $user, $request->validated('name'), $request->validated('username'));
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['username' => 'Username sudah digunakan.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Identitas akun berhasil diperbarui.']);

        return to_route('admin.users.show', $user);
    }

    public function updateAccess(UpdateUserAccessRequest $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        $accounts->setAccess($request->user(), $user, (bool) $request->validated('is_active'), (bool) $request->validated('is_superadmin'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hak akses berhasil diperbarui.']);

        return to_route('admin.users.show', $user);
    }

    public function resetPassword(ResetUserPasswordRequest $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        $accounts->resetPassword($request->user(), $user, $request->validated('password'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Password berhasil direset.']);

        return to_route('admin.users.show', $user);
    }

    private function safeSnapshot(?array $snapshot): ?array
    {
        return $snapshot === null ? null : array_intersect_key($snapshot, array_flip(['ulid', 'name', 'username', 'is_active', 'is_superadmin']));
    }
}
