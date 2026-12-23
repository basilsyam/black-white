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

        $disallowedRemember = $user && $guard->viaRemember() && $user->account_type !== 'customer';
        $staleVersion = $user
            && ! $guard->viaRemember()
            && $session->has($guard->getName())
            && $session->get('account_session_version', 0) !== $user->session_version;

        if ($user && (! $user->active || $disallowedRemember || $staleVersion)) {
            $guard->logoutCurrentDevice();
            $locale = $session->get('locale');
            $session->invalidate();
            $session->regenerateToken();
            $session->put('locale', $locale ?? config('app.locale'));
        } elseif ($user && $guard->viaRemember() && $user->account_type === 'customer' && $user->active) {
            $session->put('account_session_version', $user->session_version);
        }

        return $next($request);
    }
}
