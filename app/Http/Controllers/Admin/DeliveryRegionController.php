<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeliveryRegionRequest;
use App\Models\DeliveryRegion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class DeliveryRegionController extends Controller
{
    public function index()
    {
        Gate::authorize('settings.manage_delivery_fees');

        return view('orders.admin.regions.index', [
            'regions' => DeliveryRegion::query()->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function store(DeliveryRegionRequest $request)
    {
        $payload = $request->deliveryRegionPayload();
        $base = Str::slug($payload['name_en'], '_') ?: 'region';
        $identifier = $base;
        $i = 1;
        while (DeliveryRegion::where('identifier', $identifier)->exists()) {
            $identifier = $base.'_'.$i++;
        }
        $payload['identifier'] = $identifier;
        $payload['sort_order'] = (int) ($payload['sort_order'] ?? 0);

        $region = DeliveryRegion::create($payload);

        return $request->expectsJson()
            ? response()->json(['region' => $region, 'message' => __('order.region_saved')], 201)
            : redirect()->route('admin.delivery-regions.index')->with('notice', __('order.region_saved'));
    }

    public function update(DeliveryRegionRequest $request, DeliveryRegion $region)
    {
        $payload = $request->deliveryRegionPayload();
        $payload['sort_order'] = (int) ($payload['sort_order'] ?? $region->sort_order);
        $region->update($payload);

        return $request->expectsJson()
            ? response()->json(['region' => $region->fresh(), 'message' => __('order.region_saved')])
            : redirect()->route('admin.delivery-regions.index')->with('notice', __('order.region_saved'));
    }
}
