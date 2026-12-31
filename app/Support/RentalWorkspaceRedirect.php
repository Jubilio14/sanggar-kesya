<?php

namespace App\Support;

use App\Models\Rental;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Only return to known workspace list routes, never an arbitrary client URL. */
final class RentalWorkspaceRedirect
{
    public static function afterMutation(Request $request, Rental $rental): RedirectResponse
    {
        $query = $request->query();
        $workspace = $query['workspace'] ?? null;
        if (! in_array($workspace, ['rentals', 'monitoring', 'admin-rentals'], true)
            || ($workspace === 'admin-rentals' && ! $request->user()?->is_superadmin)) {
            return to_route('pos.rentals.show', $rental);
        }

        $params = [];
        if (is_string($query['list_search'] ?? null)) $params['search'] = mb_substr(trim($query['list_search']), 0, 100);
        if (is_scalar($query['list_page'] ?? null) && ctype_digit((string) $query['list_page']) && (int) $query['list_page'] > 0) {
            $params['page'] = min((int) $query['list_page'], 1000000);
        }
        if (in_array((string) (is_scalar($query['list_per_page'] ?? null) ? $query['list_per_page'] : ''), array_map('strval', PageSize::OPTIONS), true)) {
            $params['per_page'] = (int) $query['list_per_page'];
        }

        if ($workspace === 'monitoring') {
            $params['period'] = in_array($query['list_period'] ?? null, ['all', 'overdue', 'today', 'tomorrow', 'upcoming'], true) ? $query['list_period'] : 'all';
            return to_route('pos.monitoring.index', $params);
        }

        if ($workspace === 'admin-rentals') {
            $params['view'] = 'history';
            if (in_array($query['list_status'] ?? null, ['active', 'completed', 'cancelled'], true)) $params['status'] = $query['list_status'];
            return to_route('admin.rentals.index', $params);
        }

        $params['view'] = in_array($query['list_view'] ?? null, ['returns', 'history'], true)
            ? $query['list_view'] : (($query['list_status'] ?? null) === 'active' ? 'returns' : 'history');
        if ($params['view'] === 'returns') $params['status'] = 'active';
        elseif (in_array($query['list_status'] ?? null, ['active', 'completed', 'cancelled'], true)) $params['status'] = $query['list_status'];
        return to_route('pos.rentals.index', $params);
    }
}
