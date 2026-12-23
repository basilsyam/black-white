<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StorefrontLink;
use App\Support\PhoneNumber;
use App\Support\StorefrontLinks;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StorefrontLinksController extends Controller
{
    public function index(Request $request, StorefrontLinks $links)
    {
        abort_unless($request->user()->can('settings.manage_links'), 403);

        return view('settings.links', ['links' => collect(['whatsapp', 'instagram', 'facebook'])->mapWithKeys(fn ($key) => [$key => $links->get($key)])]);
    }

    public function update(Request $request)
    {
        abort_unless($request->user()->can('settings.manage_links'), 403);
        $data = $request->validate([
            'whatsapp' => ['nullable', 'string', 'max:32'],
            'instagram' => ['nullable', 'url:https', 'max:300'],
            'facebook' => ['nullable', 'url:https', 'max:300'],
        ]);
        if (($data['whatsapp'] ?? null) !== null) {
            $data['whatsapp'] = PhoneNumber::normalizeE164($data['whatsapp']);
            if ($data['whatsapp'] === null) {
                throw ValidationException::withMessages(['whatsapp' => __('order.invalid_phone')]);
            }
        }
        foreach (['instagram' => 'www.instagram.com', 'facebook' => 'www.facebook.com'] as $key => $host) {
            $value = $data[$key] ?? null;
            if ($value && ! in_array(strtolower((string) parse_url($value, PHP_URL_HOST)), [$host, substr($host, 4)], true)) {
                throw ValidationException::withMessages([$key => __('validation.url', ['attribute' => $key])]);
            }
        }
        foreach (['whatsapp', 'instagram', 'facebook'] as $key) {
            StorefrontLink::updateOrCreate(['key' => $key], ['value' => $data[$key] ?? null]);
        }

        return redirect()->route('admin.storefront-links.index');
    }
}
