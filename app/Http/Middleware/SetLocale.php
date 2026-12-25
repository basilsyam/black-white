<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale', config('app.locale'));
        if ($request->routeIs('home', 'catalog.*', 'info.*', 'promotional-offers.*') && in_array($request->query('lang'), config('app.supported_locales'), true)) {
            $locale = $request->query('lang');
            $request->session()->put('locale', $locale);
        }
        App::setLocale(in_array($locale, config('app.supported_locales'), true) ? $locale : 'en');

        return $next($request);
    }
}
