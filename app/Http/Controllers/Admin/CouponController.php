<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CouponRequest;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Services\CouponService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CouponController extends Controller
{
    public function __construct(private CouponService $coupons) {}

    public function index(Request $request)
    {
        $this->authorizeManagement();

        $query = Coupon::query()->with('creator')->latest('id');
        if (($q = trim((string) $request->query('q', ''))) !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('code', "%{$q}%")->orWhereLike('name', "%{$q}%");
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }
        if ($request->filled('audience')) {
            $query->where('audience', $request->query('audience'));
        }

        $coupons = $query->paginate(20)->withQueryString();

        return view('catalog.admin.coupons.index', compact('coupons'));
    }

    public function create()
    {
        $this->authorizeManagement();

        return view('catalog.admin.coupons.form', $this->formOptions());
    }

    public function store(CouponRequest $request)
    {
        $coupon = $this->coupons->createCoupon($request->user(), $request->couponPayload());

        return $request->expectsJson()
            ? response()->json(['coupon' => $coupon], 201)
            : redirect()->route('admin.coupons.show', $coupon)->with('notice', __('coupon.saved'));
    }

    public function show(Coupon $coupon)
    {
        $this->authorizeManagement($coupon);
        $coupon->load(['creator', 'reservations']);

        return view('catalog.admin.coupons.show', [
            'coupon' => $coupon,
            'stats' => $this->coupons->usageStats($coupon),
        ]);
    }

    public function edit(Coupon $coupon)
    {
        $this->authorizeManagement($coupon);
        $coupon->load(['products', 'categories']);

        return view('catalog.admin.coupons.form', array_merge($this->formOptions(), ['coupon' => $coupon]));
    }

    public function update(CouponRequest $request, Coupon $coupon)
    {
        $payload = $request->couponPayload();
        $version = (int) $payload['version'];
        unset($payload['version']);
        $updated = $this->coupons->updateCoupon($request->user(), $coupon, $payload, $version);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.coupons.show', $updated)->with('notice', __('coupon.saved'));
    }

    public function activate(Request $request, Coupon $coupon)
    {
        $this->authorizeManagement($coupon);
        $this->coupons->setStatus($request->user(), $coupon, 'active');

        return redirect()->route('admin.coupons.show', $coupon)->with('notice', __('coupon.activated'));
    }

    public function deactivate(Request $request, Coupon $coupon)
    {
        $this->authorizeManagement($coupon);
        $this->coupons->setStatus($request->user(), $coupon, 'inactive');

        return redirect()->route('admin.coupons.show', $coupon)->with('notice', __('coupon.deactivated'));
    }

    public function archive(Request $request, Coupon $coupon)
    {
        $this->authorizeManagement($coupon);
        $this->coupons->archive($request->user(), $coupon);

        return redirect()->route('admin.coupons.index')->with('notice', __('coupon.archived'));
    }

    private function formOptions(): array
    {
        return [
            'coupon' => null,
            'categories' => Category::orderBy('sort_order')->get(),
            'products' => Product::orderBy('sort_order')->get(),
        ];
    }

    private function authorizeManagement(?Coupon $coupon = null): void
    {
        $abilities = ['promotions.manage_discounts'];
        if ($coupon === null) {
            $abilities[] = 'promotions.manage_merchandise_coupons';
            $abilities[] = 'promotions.manage_delivery_coupons';
        } else {
            $abilities[] = $coupon->type === 'delivery'
                ? 'promotions.manage_delivery_coupons'
                : 'promotions.manage_merchandise_coupons';
        }

        abort_unless(Gate::any($abilities), 403);
    }
}
