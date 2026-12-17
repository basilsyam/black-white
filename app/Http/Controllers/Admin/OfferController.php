<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\OfferRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Offer;
use App\Models\PricingAudit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\OfferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OfferController extends Controller
{
    public function __construct(private OfferService $offers) {}

    public function index(Request $request)
    {
        Gate::authorize('promotions.manage_discounts');

        $query = Offer::query()->with('creator')->latest('id');
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $offers = $query->paginate(20)->withQueryString();

        return view('catalog.admin.offers.index', compact('offers'));
    }

    public function create()
    {
        Gate::authorize('promotions.manage_discounts');

        return view('catalog.admin.offers.form', $this->formOptions());
    }

    public function preview(OfferRequest $request)
    {
        $excludeId = $request->input('exclude_offer_id') ? (int) $request->input('exclude_offer_id') : null;
        $preview = $this->offers->previewTargets($request->offerPayload(), $excludeId);

        return response()->json([
            'variant_count' => $preview['variants']->count(),
            'variants' => $preview['variants']->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'product' => $v->product?->localized('name'),
                'label' => $v->localized('label'),
            ])->values()->all(),
            'conflicts' => [
                'retail' => $preview['conflicts']['retail']->map(fn ($a) => [
                    'variant_id' => $a->variant_id,
                    'sku' => $a->variant?->sku,
                    'offer_id' => $a->offer_id,
                    'offer_name' => $a->offer?->localized('name'),
                ])->values()->all(),
                'wholesale' => $preview['conflicts']['wholesale']->map(fn ($a) => [
                    'variant_id' => $a->variant_id,
                    'sku' => $a->variant?->sku,
                    'offer_id' => $a->offer_id,
                    'offer_name' => $a->offer?->localized('name'),
                ])->values()->all(),
            ],
        ]);
    }

    public function store(OfferRequest $request)
    {
        $offer = $this->offers->createOffer($request->user(), $request->offerPayload());

        return $request->expectsJson()
            ? response()->json(['offer' => $offer], 201)
            : redirect()->route('admin.offers.show', $offer)->with('notice', __('pricing.saved'));
    }

    public function show(Offer $offer)
    {
        Gate::authorize('promotions.manage_discounts');
        $offer->load(['allocations.variant.product', 'allocations.replacedBy']);

        return view('catalog.admin.offers.show', compact('offer'));
    }

    public function edit(Offer $offer)
    {
        Gate::authorize('promotions.manage_discounts');
        $offer->load(['categories', 'brands', 'products', 'variants']);

        return view('catalog.admin.offers.form', array_merge($this->formOptions(), ['offer' => $offer]));
    }

    public function update(OfferRequest $request, Offer $offer)
    {
        $payload = $request->offerPayload();
        $version = (int) $payload['version'];
        unset($payload['version']);

        $updated = $this->offers->updateOffer($request->user(), $offer, $payload, $version);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.offers.show', $updated)->with('notice', __('pricing.saved'));
    }

    public function stop(Request $request, Offer $offer)
    {
        Gate::authorize('promotions.manage_discounts');
        $this->offers->stopOffer($request->user(), $offer);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.offers.show', $offer)->with('notice', __('pricing.stopped_notice'));
    }

    public function history()
    {
        Gate::authorize('reports.view_audit');
        $audits = PricingAudit::query()
            ->with(['actor', 'product', 'variant', 'offer'])
            ->latest('id')
            ->paginate(30);

        return view('catalog.admin.offers.history', compact('audits'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'offer' => null,
            'categories' => Category::orderBy('sort_order')->get(),
            'brands' => Brand::orderBy('sort_order')->get(),
            'products' => Product::orderBy('sort_order')->get(),
            'variants' => ProductVariant::with('product')->orderBy('id')->get(),
        ];
    }
}
