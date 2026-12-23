<?php

namespace App\Http\Middleware;

use App\MaintenanceMode;
use Closure;

class CheckMaintenance
{
    public function handle($request, Closure $next)
    {
        // Always let the authenticated admin controller authorize both state changes.
        if ($request->isMethod('PUT') && $request->is('public/v1/admin/maintenance')) {
            return $next($request);
        }

        // Both login versions check the authenticated account before returning a token.
        if ($request->is('public/v1/maintenance', 'public/v1/login-state',
            'public/v1/auth/login', 'public/v2/auth/login', 'public/v1/announcement')) {
            return $next($request);
        }

        if (MaintenanceMode::enabled() && !optional(auth('user')->user())->is_admin) {
            return MaintenanceMode::unavailable();
        }

        return $next($request);
    }
}
