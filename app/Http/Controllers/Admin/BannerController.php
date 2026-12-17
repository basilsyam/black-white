<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\BannerRequest;
use App\Models\Banner;
use App\Services\BannerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BannerController extends Controller
{
    public function __construct(private BannerService $banners) {}

    public function index()
    {
        Gate::authorize('settings.manage_banners');
        $banners = Banner::query()
            ->withTrashed()
            ->with(['desktopMedia', 'mobileMedia'])
            ->orderBy('sort_order')
            ->latest('id')
            ->paginate(20);

        return view('catalog.admin.banners.index', compact('banners'));
    }

    public function create()
    {
        Gate::authorize('settings.manage_banners');

        return view('catalog.admin.banners.form', ['banner' => null]);
    }

    public function store(BannerRequest $request)
    {
        $banner = $this->banners->create(
            $request->safe()->except(['desktop_image', 'mobile_image']),
            $request->file('desktop_image'),
            $request->file('mobile_image'),
            $request->user()
        );

        return $request->expectsJson()
            ? response()->json(['banner' => $banner], 201)
            : redirect()->route('admin.banners.index')->with('notice', __('media.saved'));
    }

    public function edit(Banner $banner)
    {
        Gate::authorize('settings.manage_banners');
        $banner->load(['desktopMedia', 'mobileMedia']);

        return view('catalog.admin.banners.form', compact('banner'));
    }

    public function update(BannerRequest $request, Banner $banner)
    {
        $updated = $this->banners->update(
            $banner,
            $request->safe()->except(['desktop_image', 'mobile_image']),
            $request->file('desktop_image'),
            $request->file('mobile_image'),
            $request->user()
        );

        return $request->expectsJson()
            ? response()->json(['banner' => $updated])
            : redirect()->route('admin.banners.index')->with('notice', __('media.saved'));
    }

    public function toggle(Request $request, Banner $banner)
    {
        Gate::authorize('settings.manage_banners');
        $banner->update(['is_active' => ! $banner->is_active]);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.banners.index')->with('notice', __('media.saved'));
    }

    public function reorder(Request $request)
    {
        Gate::authorize('settings.manage_banners');
        $data = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['integer'],
        ]);
        $this->banners->reorder($data['order']);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.banners.index')->with('notice', __('media.saved'));
    }

    public function archive(Request $request, Banner $banner)
    {
        Gate::authorize('settings.manage_banners');
        $this->banners->archive($banner);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.banners.index')->with('notice', __('media.deleted'));
    }

    public function restore(Request $request, int $banner)
    {
        Gate::authorize('settings.manage_banners');
        $this->banners->restore($banner);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.banners.index')->with('notice', __('media.saved'));
    }
}
