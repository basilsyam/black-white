<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Http\Requests\CustomerRegisterRequest;
use App\Models\User;
use App\Services\Accounts;
use App\Services\CustomerAccountService;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function login(AccountRequest $request, CustomerAccountService $customerAccounts)
    {
        $input = $request->validated();
        $user = $customerAccounts->authenticate($input['username'], $input['password']);

        if ($user === null) {
            throw ValidationException::withMessages(['username' => __('accounts.invalid_credentials')]);
        }

        $remember = $user->account_type === 'customer' && $request->boolean('remember');
        Auth::login($user, $remember);

        $request->session()->regenerate();
        $request->session()->put('account_session_version', $user->session_version);

        if ($user->account_type === 'customer') {
            $request->session()->flash('bw_sync_guest_state', true);
        }

        $redirectTo = $this->resolveSafeIntendedUrl($request, $user);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->to($redirectTo);
    }

    public function registerCustomer(CustomerRegisterRequest $request, CustomerAccountService $customerAccounts)
    {
        $user = $customerAccounts->register($request->validated());

        Auth::login($user, false);
        $request->session()->regenerate();
        $request->session()->put('account_session_version', $user->session_version);
        $request->session()->flash('bw_sync_guest_state', true);

        $redirectTo = $this->resolveSafeIntendedUrl($request, $user);

        return $request->expectsJson()
            ? response()->json([
                'message' => __('f15.register.welcome_notice'),
                'redirect' => $redirectTo,
                'sync_guest_state' => true,
            ], 201)
            : redirect()->to($redirectTo)->with('notice', __('f15.register.welcome_notice'));
    }

    public function register(AccountRequest $request, Accounts $accounts)
    {
        $accounts->create($request->validated(), 'merchant');

        return $request->expectsJson()
            ? response()->json(['message' => __('accounts.application_received')], 201)
            : redirect()->route('login')->with('notice', __('accounts.application_received'));
    }

    public function status(Request $request)
    {
        abort_unless($request->user()->account_type === 'merchant', 403);

        return $request->expectsJson()
            ? response()->json(['status' => $request->user()->merchant_status])
            : view('accounts.status', ['merchant' => $request->user()]);
    }

    public function logout(Request $request)
    {
        $locale = app()->getLocale();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('locale', $locale);

        return $request->expectsJson()
            ? response()->noContent()->header('Cache-Control', 'private, no-store')
            : redirect()->route('home')->header('Cache-Control', 'private, no-store');
    }

    public function profile(AccountRequest $request, CustomerAccountService $customerAccounts)
    {
        $user = $request->user();
        $validated = $request->validated();

        if ($user->account_type === 'customer') {
            $customerAccounts->updateProfileName($user, $validated['name']);
        } else {
            $rawPhone = trim((string) ($validated['phone'] ?? ''));
            $normalizedPhone = null;
            if ($rawPhone !== '') {
                $region = strtoupper(trim((string) ($validated['phone_region'] ?? '')));
                $callingCode = PhoneNumber::regions()[$region] ?? null;
                $normalizedPhone = PhoneNumber::normalizeWithCallingCode($callingCode, $rawPhone, $region);
            }

            $user->forceFill([
                'name' => $validated['name'],
                'phone' => $normalizedPhone,
            ])->save();
        }

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route($user->account_type === 'customer' ? 'account.profile' : 'profile')->with('notice', __('accounts.saved'));
    }

    private function resolveSafeIntendedUrl(Request $request, User $user): string
    {
        $default = match ($user->account_type) {
            'customer' => route('account.overview'),
            'merchant' => route('merchant.status'),
            'owner' => route('admin.dashboard'),
            'employee' => $user->can('reports.view')
                ? route('admin.dashboard')
                : ($user->can('orders.view') ? route('admin.orders.index') : route('profile')),
            default => route('home'),
        };

        $candidate = $request->input('intended') ?? $request->session()->pull('url.intended');
        if (! is_string($candidate) || trim($candidate) === '') {
            return $default;
        }

        $candidate = trim($candidate);
        // Reject protocol-relative, backslash-prefixed, control-character, or external URLs.
        if (str_contains($candidate, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $candidate) === 1
            || str_starts_with($candidate, '//')) {
            return $default;
        }

        $parsed = parse_url($candidate);
        if ($parsed === false || isset($parsed['user']) || isset($parsed['pass'])) {
            return $default;
        }

        if (isset($parsed['scheme']) || isset($parsed['host'])) {
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            $reqHost = $request->getHost();
            $host = $parsed['host'] ?? '';
            if (! in_array($host, array_filter([$appHost, $reqHost]), true)) {
                return $default;
            }
        }

        $path = $parsed['path'] ?? '/';
        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return $default;
        }

        // Prevent cross-guard redirect into admin/merchant routes for retail customers.
        if ($user->account_type === 'customer' && (str_starts_with($path, '/admin') || str_starts_with($path, '/merchant'))) {
            return $default;
        }

        // Never redirect back to auth/logout/mutation endpoints.
        if (in_array($path, ['/login', '/register', '/logout', '/forgot-password', '/password/reset'], true)
            || str_starts_with($path, '/password/reset/')) {
            return $default;
        }

        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?'.$parsed['query'] : '';

        return $path.$query;
    }
}
