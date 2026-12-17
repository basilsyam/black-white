<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Services\Accounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function login(AccountRequest $request)
    {
        $input = $request->validated();
        $field = str_contains($input['username'], '@') ? 'email' : 'username';
        if (! Auth::attempt([$field => $input['username'], 'password' => $input['password'], 'active' => true])) {
            throw ValidationException::withMessages(['username' => __('accounts.invalid_credentials')]);
        }

        $request->session()->regenerate();
        $request->session()->put('account_session_version', $request->user()->session_version);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route($request->user()->account_type === 'merchant' ? 'merchant.status' : 'home');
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

        return $request->expectsJson() ? response()->noContent() : redirect()->route('home');
    }

    public function profile(AccountRequest $request)
    {
        $request->user()->update($request->validated());

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('profile')->with('notice', __('accounts.saved'));
    }
}
