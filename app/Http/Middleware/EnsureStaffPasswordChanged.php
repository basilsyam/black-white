<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffPasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->isStaff() || ! $user->must_change_password) {
            return $next($request);
        }

        if ($request->routeIs(
            'staff.password.change',
            'staff.password.change.store',
            'logout',
            'locale.update',
        )) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('staff_auth.errors.must_change_password'),
                'redirect' => route('staff.password.change'),
            ], 403);
        }

        return redirect()->route('staff.password.change');
    }
}
