<?php

namespace App\Http\Controllers;

use App\Http\Requests\CouponValidationRequest;
use App\Services\CouponService;

class CouponController extends Controller
{
    public function __construct(private CouponService $coupons) {}

    public function validate(CouponValidationRequest $request)
    {
        $data = $request->validated();

        return response()->json($this->coupons->quote(
            $data['lines'] ?? [],
            $data['codes'],
            $request->user(),
            $data['phone'] ?? null,
            (int) ($data['delivery_fee_agorot'] ?? 0),
            $data['delivery_region'] ?? null,
        ));
    }
}
