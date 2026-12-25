<?php

namespace App\Http\Controllers;

use App\Models\PromotionalOffer;
use App\Services\PromotionalOfferStorefrontService;
use App\Support\PricingAudience;
use Illuminate\Http\Request;

class PromotionalOfferController extends Controller
{
    public function __construct(
        private PromotionalOfferStorefrontService $offers,
        private PricingAudience $pricingAudience
    ) {}

    public function index(Request $request)
    {
        abort_unless(config('promotions.storefront_enabled', true), 404);

        $validated = $request->validate([
            'type' => ['nullable', 'in:'.implode(',', PromotionalOffer::TYPES)],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $audience = $this->pricingAudience->resolve($request->user());
        $selectedType = $validated['type'] ?? null;
        $paginator = $this->offers->paginateOffers($audience, $selectedType, 12);

        return response()
            ->view('promotions.storefront.index', [
                'offers' => $paginator,
                'audience' => $audience,
                'selectedType' => $selectedType,
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Vary', 'Cookie');
    }

    public function show(Request $request, int $promotionalOffer)
    {
        abort_unless(config('promotions.storefront_enabled', true), 404);

        $validated = $request->validate([
            'products_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'gifts_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $audience = $this->pricingAudience->resolve($request->user());
        $model = $this->offers->findVisibleOfferOrFail($promotionalOffer, $audience);
        $offer = $this->offers->presentOfferDetail(
            $model,
            $audience,
            (int) ($validated['products_page'] ?? 1),
            (int) ($validated['gifts_page'] ?? 1)
        );

        return response()
            ->view('promotions.storefront.show', [
                'offer' => $offer,
                'audience' => $audience,
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Vary', 'Cookie');
    }
}
