<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\OfferRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Offer;
use App\Models\OrderItem;
use App\Models\PricingAudit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\OfferService;
use App\Services\PricingService;
use App\Services\ReportingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OfferController extends Controller
{
    public function __construct(private OfferService $offers) {}

    public function index(Request $request)
    {
        Gate::authorize('promotions.manage_discounts');

        $request->validate(['q' => 'nullable|string|max:120', 'status' => 'nullable|in:active,stopped,draft,scheduled,expired', 'placement' => 'nullable|in:offers_only,home_and_offers', 'page' => 'nullable|integer|min:1|max:10000']);
        $query = Offer::query()->with('creator')->latest('id');
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%");
            });
        }

        if ($request->filled('status')) {
            $query->discoveryState($request->query('status'));
        }
        if ($request->filled('placement')) {
            $query->where('placement', $request->query('placement'));
        }

        $offers = $query->paginate(20)->withQueryString();

        return response()->view($request->header('X-Offer-List') === '1' ? 'catalog.admin.offers.rows' : 'catalog.admin.offers.index', compact('offers'))->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request)
    {
        Gate::authorize('promotions.manage_discounts');

        $options = $this->formOptions();
        if ($request->filled('product_id')) {
            $product = Product::findOrFail($request->integer('product_id'));
            $draft = new Offer(['scope_type' => 'products', 'status' => 'draft']);
            $draft->setRelation('products', collect([$product]));
            foreach (['variants', 'brands', 'categories'] as $relation) {
                $draft->setRelation($relation, collect());
            }
            $options['offer'] = $draft;
            $options['quickProductId'] = $product->id;
        }

        return view($request->header('X-Offer-Partial') === '1' ? 'catalog.admin.offers.editor' : 'catalog.admin.offers.form', $options);
    }

    public function targets(Request $request)
    {
        Gate::authorize('promotions.manage_discounts');
        $data = $request->validate(['kind' => 'required|in:products,variants,brands,categories', 'q' => 'nullable|string|max:120', 'page' => 'nullable|integer|min:1|max:10000', 'product_id' => 'nullable|integer|exists:products,id']);
        $kind = $data['kind'];
        $model = match ($kind) {
            'products' => Product::class, 'variants' => ProductVariant::class, 'brands' => Brand::class, 'categories' => Category::class
        };
        $query = $model::query();
        if (! empty($data['product_id']) && $kind === 'variants') {
            $query->where('product_id', $data['product_id']);
        }
        $locale = app()->getLocale();
        if (! empty($data['q'])) {
            $query->where(function ($q) use ($kind, $locale, $data) {
                $q->whereLike(($kind === 'variants' ? 'label_' : 'name_').$locale, '%'.$data['q'].'%')
                    ->orWhereLike($kind === 'variants' ? 'sku' : 'internal_code', '%'.$data['q'].'%');
            });
        }
        $rows = $query->orderBy('id')->paginate(20);

        return response()->json(['items' => $rows->getCollection()->map(fn ($row) => ['id' => $row->id, 'label' => $row->localized($kind === 'variants' ? 'label' : 'name').($kind === 'variants' ? ' · '.$row->sku : '')]), 'next' => $rows->hasMorePages()])->header('Cache-Control', 'private, no-store');
    }

    public function duplicate(Request $request, Offer $offer)
    {
        Gate::authorize('promotions.manage_discounts');
        $copy = $this->offers->copyAsDraft($request->user(), $offer);

        return response()->json(['id' => $copy->id, 'edit_url' => route('admin.offers.edit', $copy)], 201);
    }

    public function resume(Request $request, Offer $offer)
    {
        Gate::authorize('promotions.manage_discounts');
        $data = $request->validate(['version' => 'required|integer|min:1']);
        $updated = $this->offers->resumeOffer($request->user(), $offer, $data['version']);

        return response()->json(['version' => $updated->version, 'status' => $updated->displayStatus()]);
    }

    public function statistics(Request $request, Offer $offer)
    {
        Gate::authorize('promotions.manage_discounts');
        Gate::authorize('reports.view');
        $data = $request->validate(['date_from' => 'nullable|date_format:Y-m-d', 'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from']);
        $range = app(ReportingService::class)->resolveDateRange(['period' => 'custom', ...$data]);
        $stats = OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.offer_id', $offer->id)->where('orders.status', 'delivered')->where('orders.payment_status', 'paid')
            ->whereBetween('orders.delivered_at', [$range['from_utc'], $range['to_utc']])
            ->selectRaw('COALESCE(SUM(order_items.quantity),0) as units, COALESCE(SUM(order_items.final_line_total_agorot),0) as merchandise_agorot, COALESCE(SUM((order_items.original_unit_price_agorot - order_items.promotional_unit_price_agorot) * order_items.quantity),0) as discount_agorot, COUNT(DISTINCT orders.id) as orders')->first();

        return response()->json(['statistics' => $stats, 'currency' => 'ILS', 'from' => $range['from_local'], 'to' => $range['to_local'], 'net_after_refunds_agorot' => null, 'basis' => __('f07.statistics_basis')])->header('Cache-Control', 'private, no-store');
    }

    public function preview(OfferRequest $request)
    {
        $excludeId = $request->input('exclude_offer_id') ? (int) $request->input('exclude_offer_id') : null;
        $preview = $this->offers->previewTargets($request->offerPayload(), $excludeId);

        return response()->json([
            'variant_count' => $preview['variant_count'],
            'variants' => $preview['variants']->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'product' => $v->product?->localized('name'),
                'label' => $v->localized('label'),
                'prices' => collect(['retail', 'wholesale'])->filter(fn ($aud) => $request->boolean($aud.'_enabled'))->mapWithKeys(fn ($aud) => [$aud => [
                    'base_agorot' => $v->priceForAudience($aud),
                    'final_agorot' => app(PricingService::class)->promotionalPrice($v->priceForAudience($aud), $request->input($aud.'_method'), $request->offerPayload()[$aud.'_value']),
                ]]),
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
            ? response()->json(['offer' => $offer, 'update_url' => route('admin.offers.update', $offer)], 201)
            : redirect()->route('admin.offers.show', $offer)->with('notice', __('pricing.saved'));
    }

    public function show(Offer $offer)
    {
        Gate::authorize('promotions.manage_discounts');
        $offer->load(['allocations.variant.product', 'allocations.replacedBy']);

        return view('catalog.admin.offers.show', compact('offer'));
    }

    public function edit(Request $request, Offer $offer)
    {
        Gate::authorize('promotions.manage_discounts');
        $offer->load(['categories', 'brands', 'products', 'variants']);

        return view($request->header('X-Offer-Partial') === '1' ? 'catalog.admin.offers.editor' : 'catalog.admin.offers.form', array_merge($this->formOptions(), ['offer' => $offer]));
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
        $data = $request->validate(['version' => 'nullable|integer|min:1']);
        $this->offers->stopOffer($request->user(), $offer, $data['version'] ?? null);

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
            'products' => collect(),
            'variants' => collect(),
        ];
    }
}
