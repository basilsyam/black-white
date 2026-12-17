<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeliveryRegionRequest;
use App\Models\DeliveryRegion;
use Illuminate\Support\Facades\Gate;

class DeliveryRegionController extends Controller
{
    public function index()
    {
        Gate::authorize('settings.manage_delivery_fees');

        return view('orders.admin.regions.index', [
            'regions' => DeliveryRegion::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function update(DeliveryRegionRequest $request, DeliveryRegion $region)
    {
        $region->update($request->deliveryRegionPayload());

        return redirect()->route('admin.delivery-regions.index')->with('notice', __('order.region_saved'));
    }
}
