<?php

namespace App\Http\Controllers;

use App\Http\Requests\CartQuoteRequest;
use App\Models\DeliveryRegion;
use App\Services\OrderService;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index(Request $request)
    {
        return view('cart.index', [
            'regions' => DeliveryRegion::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function wishlist()
    {
        return view('wishlist.index');
    }

    public function quote(CartQuoteRequest $request)
    {
        $data = $request->validated();

        return response()->json($this->orders->quote(
            $data['lines'],
            $data['codes'] ?? [],
            $request->user(),
            $data['delivery_region_id'],
            $data['phone'] ?? null,
            null,
            [
                'gift_selections' => $data['gift_selections'] ?? [],
                'selected_offer_ids' => $data['selected_offer_ids'] ?? [],
                'declined_offer_ids' => $data['declined_offer_ids'] ?? [],
                'allow_buildup_exception' => true,
            ],
        ));
    }
}
