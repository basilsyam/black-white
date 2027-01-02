<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\HomepageSectionRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Services\HomepageSectionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class HomepageSectionController extends Controller
{
    public function index()
    {
        Gate::authorize('settings.manage_banners');

        return view('settings.homepage-sections', [
            'sections' => HomepageSection::withCount('products')
                ->where(fn ($query) => $query->whereNull('system_key')->orWhere('system_key', '!=', 'promotions'))
                ->orderBy('sort_order')->orderBy('id')->paginate(30),
            'categories' => Category::visible()->orderBy('sort_order')->get(),
            'brands' => Brand::visible()->orderBy('sort_order')->get(),
        ]);
    }

    public function show(HomepageSection $section)
    {
        Gate::authorize('settings.manage_banners');
        $section->load(['desktopMedia', 'tabletMedia', 'mobileMedia', 'darkDesktopMedia', 'darkTabletMedia', 'darkMobileMedia']);
        $locale = in_array(app()->getLocale(), ['ar', 'en', 'he'], true) ? app()->getLocale() : 'ar';

        return response()->json([
            'section' => $section,
            'image_urls' => [
                'desktop' => ($section->desktopMedia ?? $section->darkDesktopMedia)?->url('card'),
                'tablet' => ($section->tabletMedia ?? $section->darkTabletMedia)?->url('card'),
                'mobile' => ($section->mobileMedia ?? $section->darkMobileMedia)?->url('card'),
            ],
            'products' => $section->products()
                ->with(['brand', 'images.mediaAsset', 'variants'])
                ->limit(500)->get()->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->{"name_{$locale}"},
                    'name_ar' => $p->name_ar,
                    'name_en' => $p->name_en,
                    'name_he' => $p->name_he,
                    'internal_code' => $p->internal_code,
                    'brand' => $p->brand?->{"name_{$locale}"},
                    'sku' => $p->variants->first()?->sku,
                    'status' => $p->publication_status,
                    'status_label' => __('catalog.statuses.'.$p->publication_status),
                    'image' => $p->images->first()?->mediaAsset?->url('card'),
                ]),
        ]);
    }

    public function store(HomepageSectionRequest $request, HomepageSectionService $service)
    {
        $data = $request->validated();
        if ($data['source'] === 'system') {
            throw ValidationException::withMessages(['source' => __('cu04.manual_forbidden')]);
        }
        if ($request->boolean('clear_products')) {
            $data['product_ids'] = [];
        }
        try {
            $section = $service->save($request->user(), null, $data, $request->file('images', []));

            return response()->json(['section' => $section, 'message' => __('cu04.saved')], 201);
        } catch (ValidationException|AuthorizationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => __('cu04.error')], 500);
        }
    }

    public function update(HomepageSectionRequest $request, HomepageSection $section, HomepageSectionService $service)
    {
        $data = $request->validated();
        if (! $section->system_key && $data['source'] === 'system') {
            throw ValidationException::withMessages(['source' => __('cu04.manual_forbidden')]);
        }
        if ($request->boolean('clear_products')) {
            $data['product_ids'] = [];
        }
        try {
            $section = $service->save($request->user(), $section, $data, $request->file('images', []));

            return response()->json(['section' => $section, 'message' => __('cu04.saved')]);
        } catch (ValidationException|AuthorizationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => __('cu04.error')], 500);
        }
    }

    public function destroy(Request $request, HomepageSection $section)
    {
        Gate::authorize('settings.manage_banners');
        if ($section->isCore()) {
            throw ValidationException::withMessages(['section' => __('cu04.core_protected')]);
        }
        DB::transaction(function () use ($request, $section) {
            DB::table('home_curation_audits')->insert([
                'actor_id' => $request->user()->id, 'section' => 'homepage_sections',
                'action' => 'section.deleted', 'payload' => json_encode(['section_id' => $section->id]), 'created_at' => now(),
            ]);
            $section->delete();
        });

        return response()->json(['message' => __('cu04.saved')]);
    }

    public function reorder(Request $request)
    {
        Gate::authorize('settings.manage_banners');
        $data = $request->validate(['order' => ['required', 'array', 'max:500'], 'order.*' => ['integer', 'distinct', 'exists:homepage_sections,id'], 'offset' => ['nullable', 'integer', 'min:0']]);
        DB::transaction(function () use ($data, $request) {
            foreach ($data['order'] as $i => $id) {
                HomepageSection::whereKey($id)->firstOrFail()->update(['sort_order' => ($data['offset'] ?? 0) + $i]);
            }
            DB::table('home_curation_audits')->insert([
                'actor_id' => $request->user()->id, 'section' => 'homepage_sections',
                'action' => 'section.reordered', 'payload' => json_encode($data['order']), 'created_at' => now(),
            ]);
        });

        return response()->json(['message' => __('cu04.saved')]);
    }

    public function search(Request $request)
    {
        Gate::authorize('settings.manage_banners');
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = trim($data['q'] ?? '');
        $products = Product::query()->with(['brand', 'images.mediaAsset', 'variants'])
            ->when($q !== '', fn ($query) => $query->where(function ($sub) use ($q) {
                foreach (['name_ar', 'name_en', 'name_he', 'internal_code'] as $column) {
                    $sub->orWhereLike($column, '%'.$q.'%');
                }
                $sub->orWhereHas('variants', fn ($v) => $v->whereLike('sku', '%'.$q.'%'));
            }))->orderBy('id')->paginate(15);
        $locale = in_array(app()->getLocale(), ['ar', 'en', 'he'], true) ? app()->getLocale() : 'ar';

        return response()->json([
            'items' => $products->getCollection()->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->{"name_{$locale}"}, 'brand' => $p->brand?->{"name_{$locale}"},
                'sku' => $p->variants->first()?->sku, 'status' => $p->publication_status,
                'status_label' => __('catalog.statuses.'.$p->publication_status),
                'image' => $p->images->first()?->mediaAsset?->url('card'),
            ]),
            'next_page' => $products->hasMorePages() ? $products->currentPage() + 1 : null,
        ]);
    }
}
