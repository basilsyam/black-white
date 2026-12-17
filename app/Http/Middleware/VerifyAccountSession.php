<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerifyAccountSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();
        $session = $request->session();

        if ($user && (! $user->active || $guard->viaRemember()
            || ($session->has($guard->getName())
                && $session->get('account_session_version', 0) !== $user->session_version))) {
            $guard->logoutCurrentDevice();
            $locale = $session->get('locale');
            $session->invalidate();
            $session->regenerateToken();
            $session->put('locale', $locale ?? config('app.locale'));
        }

        return $next($request);
    }
}
