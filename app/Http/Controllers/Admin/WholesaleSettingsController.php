<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Models\WholesaleSetting;
use App\Services\WholesaleSettingsService;
use Illuminate\Http\Request;

class WholesaleSettingsController extends Controller
{
    public function __construct(private WholesaleSettingsService $service) {}

    public function index(Request $request)
    {
        abort_unless($request->user()?->active && $request->user()->account_type === 'owner', 403);

        $setting = WholesaleSetting::current();
        $storeSetting = StoreSetting::current();
        $unpricedVariants = ProductVariant::query()
            ->with('product:id,name_ar,name_en,name_he,publication_status')
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('wholesale_price_agorot')->orWhere('wholesale_price_agorot', '<=', 0))
            ->orderBy('product_id')
            ->orderBy('id')
            ->paginate(20);

        return response()
            ->view('merchants.admin.wholesale-settings', [
                'setting' => $setting,
                'storeSetting' => $storeSetting,
                'unpricedVariants' => $unpricedVariants,
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request)
    {
        abort_unless($request->user()?->active && $request->user()->account_type === 'owner', 403);

        $data = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'min_order_ils' => ['required', 'string', 'max:20'],
            'retail_perfume_limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'version' => ['required', 'integer', 'min:1'],
            'staff_password' => ['required', 'string', 'max:255'],
        ]);

        $updated = $this->service->update($request->user(), $data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('f18.settings.saved'),
                'is_enabled' => $updated->is_enabled,
                'min_order_agorot' => $updated->min_order_agorot,
                'retail_perfume_limit' => StoreSetting::current()->effectiveRetailPerfumeLimit(),
                'version' => $updated->version,
            ])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('admin.wholesale-settings.index')->with('notice', __('f18.settings.saved'));
    }
}
