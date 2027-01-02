<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PromotionalOfferRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PromotionalOffer;
use App\Models\PromotionalOfferAudit;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\PromotionalOfferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PromotionalOfferController extends Controller
{
    public function __construct(private PromotionalOfferService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('promotions.manage_discounts');

        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'audience' => ['nullable', 'in:retail,wholesale'],
            'offer_type' => ['nullable', 'in:'.implode(',', PromotionalOffer::TYPES)],
            'status' => ['nullable', 'in:draft,active,paused,scheduled,expired'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $query = PromotionalOffer::query()->with(['creator'])->latest('id');

        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->where(function ($sub) use ($q): void {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%");
            });
        }

        if ($request->filled('audience')) {
            $query->where('audience', $request->query('audience'));
        }

        if ($request->filled('offer_type')) {
            $query->where('offer_type', $request->query('offer_type'));
        }

        if ($request->filled('status')) {
            $query->displayState((string) $request->query('status'));
        }

        $offers = $query->paginate(20)->withQueryString();

        return response()
            ->view('promotions.admin.index', compact('offers'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function create()
    {
        Gate::authorize('promotions.manage_discounts');

        return response()
            ->view('promotions.admin.form', $this->formOptions())
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(PromotionalOfferRequest $request)
    {
        $offer = $this->service->create($request->user(), $request->offerPayload());

        if ($request->expectsJson()) {
            return response()->json([
                'offer' => $offer,
                'summary' => $this->service->summarizeRule($offer),
                'show_url' => route('admin.promotional-offers.show', $offer),
            ], 201);
        }

        return redirect()
            ->route('admin.promotional-offers.show', $offer)
            ->with('notice', __('promotional_offers.saved'));
    }

    public function show(PromotionalOffer $promotionalOffer)
    {
        Gate::authorize('promotions.manage_discounts');

        $promotionalOffer->load([
            'creator',
            'updater',
            'targets.category',
            'targets.brand',
            'targets.product',
            'targets.variant.product',
            'bundleItems.product',
            'bundleItems.variant.product',
            'audits.actor',
        ]);

        $summary = $this->service->summarizeRule($promotionalOffer);

        return response()
            ->view('promotions.admin.show', [
                'offer' => $promotionalOffer,
                'summary' => $summary,
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function edit(PromotionalOffer $promotionalOffer)
    {
        Gate::authorize('promotions.manage_discounts');

        $promotionalOffer->load([
            'targets.category',
            'targets.brand',
            'targets.product',
            'targets.variant.product',
            'bundleItems.product',
            'bundleItems.variant.product',
        ]);

        return response()
            ->view('promotions.admin.form', array_merge($this->formOptions(), ['offer' => $promotionalOffer]))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(PromotionalOfferRequest $request, PromotionalOffer $promotionalOffer)
    {
        $payload = $request->offerPayload();
        $version = $payload['version'];
        unset($payload['version']);

        $updated = $this->service->update($request->user(), $promotionalOffer, $payload, $version);

        if ($request->expectsJson()) {
            return response()->json([
                'offer' => $updated,
                'summary' => $this->service->summarizeRule($updated),
            ]);
        }

        return redirect()
            ->route('admin.promotional-offers.show', $updated)
            ->with('notice', __('promotional_offers.saved'));
    }

    public function activate(Request $request, PromotionalOffer $promotionalOffer)
    {
        Gate::authorize('promotions.manage_discounts');
        $data = $request->validate(['version' => ['nullable', 'integer', 'min:1']]);

        $updated = $this->service->activate($request->user(), $promotionalOffer, $data['version'] ?? null);

        if ($request->expectsJson()) {
            return response()->json(['status' => $updated->status, 'display_status' => $updated->displayStatus(), 'version' => $updated->version]);
        }

        return redirect()
            ->route('admin.promotional-offers.show', $updated)
            ->with('notice', __('promotional_offers.activated_notice'));
    }

    public function pause(Request $request, PromotionalOffer $promotionalOffer)
    {
        Gate::authorize('promotions.manage_discounts');
        $data = $request->validate(['version' => ['nullable', 'integer', 'min:1']]);

        $updated = $this->service->pause($request->user(), $promotionalOffer, $data['version'] ?? null);

        if ($request->expectsJson()) {
            return response()->json(['status' => $updated->status, 'display_status' => $updated->displayStatus(), 'version' => $updated->version]);
        }

        return redirect()
            ->route('admin.promotional-offers.show', $updated)
            ->with('notice', __('promotional_offers.paused_notice'));
    }

    public function preview(PromotionalOfferRequest $request)
    {
        return response()
            ->json(['summary' => $this->service->summarizeRule($request->offerPayload())])
            ->header('Cache-Control', 'private, no-store');
    }

    public function targets(Request $request)
    {
        Gate::authorize('promotions.manage_discounts');

        $data = $request->validate([
            'kind' => ['required', 'in:categories,brands,products,variants,merchants'],
            'q' => ['nullable', 'string', 'max:120'],
            'audience' => ['nullable', 'in:retail,wholesale,both'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $kind = $data['kind'];
        $locale = app()->getLocale();
        $search = trim((string) ($data['q'] ?? ''));

        if ($kind === 'merchants') {
            $query = User::query()
                ->where('account_type', 'merchant')
                ->where('merchant_status', 'approved')
                ->where('active', true);

            if ($search !== '') {
                $query->where(function ($sub) use ($search): void {
                    $sub->whereLike('name', "%{$search}%")
                        ->orWhereLike('email', "%{$search}%");
                });
            }

            $rows = $query->orderBy('name')->orderBy('id')->paginate(15);
            $items = $rows->getCollection()->map(fn (User $u) => [
                'id' => $u->id,
                'label' => trim($u->name.($u->email ? " ({$u->email})" : '')),
            ]);
        } elseif ($kind === 'variants') {
            $query = ProductVariant::query()
                ->with('product')
                ->whereHas('product', fn ($p) => $p->whereNull('deleted_at'));
            if (in_array($data['audience'] ?? null, ['wholesale', 'both'], true)) {
                $query->whereNotNull('wholesale_price_agorot')->where('wholesale_price_agorot', '>', 0);
            }
            if ($search !== '') {
                $query->where(function ($sub) use ($locale, $search): void {
                    $sub->whereLike("label_{$locale}", "%{$search}%")
                        ->orWhereLike('sku', "%{$search}%")
                        ->orWhereHas('product', fn ($p) => $p->whereLike("name_{$locale}", "%{$search}%"));
                });
            }
            $rows = $query->orderBy('id')->paginate(25);
            $items = $rows->getCollection()->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'label' => trim(($v->product?->localized('name') ?? '').' — '.$v->localized('label')." ({$v->sku})"),
                'has_wholesale_price' => $v->hasWholesalePrice(),
            ]);
        } else {
            $model = match ($kind) {
                'categories' => Category::class,
                'brands' => Brand::class,
                'products' => Product::class,
            };
            $query = $model::query();
            if ($search !== '') {
                $query->where(function ($sub) use ($kind, $locale, $search): void {
                    $sub->whereLike("name_{$locale}", "%{$search}%");
                    if ($kind === 'products') {
                        $sub->orWhereLike('internal_code', "%{$search}%");
                    }
                });
            }
            $rows = $query->orderBy('id')->paginate(25);
            $items = $rows->getCollection()->map(fn ($row) => [
                'id' => $row->id,
                'label' => $row->localized('name').($kind === 'products' && ! empty($row->internal_code) ? " ({$row->internal_code})" : ''),
            ]);
        }

        return response()
            ->json(['items' => $items->values()->all(), 'next' => $rows->hasMorePages()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function history()
    {
        Gate::authorize('reports.view_audit');

        $audits = PromotionalOfferAudit::query()
            ->with(['actor', 'promotionalOffer'])
            ->latest('id')
            ->paginate(30);

        return response()
            ->view('promotions.admin.history', compact('audits'))
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'offer' => null,
            'baseRetailLimit' => StoreSetting::current()->effectiveRetailPerfumeLimit(),
            'categories' => Category::query()->orderBy('sort_order')->orderBy('id')->get(),
            'brands' => Brand::query()->orderBy('sort_order')->orderBy('id')->get(),
            'products' => Product::query()->with(['variants' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])->orderBy('id')->limit(200)->get(),
            'variants' => ProductVariant::query()
                ->with('product')
                ->whereHas('product', fn ($p) => $p->whereNull('deleted_at'))
                ->orderBy('id')
                ->limit(300)
                ->get(),
        ];
    }
}
