<?php

namespace App\Services;

use App\Http\Requests\OfferRequest;
use App\Models\Product;
use App\Models\User;
use App\Support\CatalogPriceInput;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ProductOfferService
{
    public function __construct(private CatalogService $catalog, private OfferService $offers) {}

    public function preview(User $actor, array $data): array
    {
        Gate::forUser($actor)->authorize('promotions.manage_discounts');
        $initial = $data['initial_offer'] ?? [];
        $payload = array_merge($initial, ['name_ar' => $data['name_ar'], 'name_en' => $data['name_en'], 'name_he' => $data['name_he'], 'scope_type' => 'all', 'collection_type' => 'offer', 'business_timezone' => true]);
        $request = OfferRequest::create('/admin/offers', 'POST', $payload);
        $validator = Validator::make($payload, $request->rules());
        $validator->validate();
        $request->setValidator($validator);
        $offer = $request->offerPayload();
        if (empty($offer['retail_enabled']) && empty($offer['wholesale_enabled'])) {
            throw ValidationException::withMessages(['initial_offer' => __('pricing.audience_required')]);
        }
        $rows = [];
        $draftVariants = $this->selectedDraftVariants($data['variants'], $initial);
        foreach (array_slice($draftVariants, 0, 20) as $variant) {
            foreach (['retail', 'wholesale'] as $audience) {
                if (empty($offer[$audience.'_enabled'])) {
                    continue;
                }
                $base = CatalogPriceInput::amount($variant[$audience.'_price']);
                if ($base === null) {
                    throw ValidationException::withMessages(['initial_offer' => __('pricing.audience_required')]);
                }
                $base = Money::applyPercentageDiscount($base, CatalogPriceInput::discount($variant[$audience.'_discount'] ?? null));
                if ($offer[$audience.'_method'] === 'fixed_price' && $offer[$audience.'_value'] > $base) {
                    throw ValidationException::withMessages(['initial_offer' => __('pricing.invalid_fixed_price')]);
                }
                $rows[] = ['sku' => $variant['sku'], 'label' => $variant['label_'.app()->getLocale()], 'audience' => __('pricing.'.$audience.'_offer'), 'base' => Money::fromAgorot($base), 'final' => Money::fromAgorot(app(PricingService::class)->promotionalPrice($base, $offer[$audience.'_method'], $offer[$audience.'_value']))];
            }
        }

        return ['variants' => $rows];
    }

    public function create(User $actor, array $data): Product
    {
        $enabled = (bool) ($data['add_offer'] ?? false);
        $addToPicks = (bool) ($data['add_to_picks'] ?? false);
        $initial = $data['initial_offer'] ?? [];
        $command = $data['creation_command'] ?? null;
        unset($data['add_offer'], $data['add_to_picks'], $data['initial_offer'], $data['creation_command']);

        if (in_array($data['publication_status'] ?? 'draft', ['published', 'scheduled'], true)) {
            Gate::forUser($actor)->authorize('catalog.publish');
        }
        if ($addToPicks) {
            Gate::forUser($actor)->authorize('settings.manage_home_picks');
        }
        if ($enabled) {
            Gate::forUser($actor)->authorize('promotions.manage_discounts');
            if (($initial['status'] ?? 'draft') === 'active') {
                Gate::forUser($actor)->authorize('catalog.publish');
            }
        }

        if (! $enabled && ! $addToPicks && ! $command) {
            return $this->catalog->createProduct($data);
        }

        return DB::transaction(function () use ($actor, $data, $enabled, $addToPicks, $initial, $command) {
            $key = $command ? hash('sha256', $actor->id.'|'.$command) : null;
            $hash = hash('sha256', json_encode([$data, $enabled, $addToPicks, $initial], JSON_THROW_ON_ERROR));
            if ($key !== null) {
                User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                $existing = Product::where('create_command_key', $key)->lockForUpdate()->first();
                if ($existing !== null) {
                    if (! hash_equals($existing->create_command_hash, $hash)) {
                        throw new ConflictHttpException(__('pricing.stale_update'));
                    }

                    return $existing;
                }
            }

            $product = $this->catalog->createProduct($data);

            if ($enabled) {
                $payload = array_merge($initial, [
                    'name_ar' => $product->name_ar, 'name_en' => $product->name_en, 'name_he' => $product->name_he,
                    'scope_type' => 'products', 'product_ids' => [$product->id], 'collection_type' => 'offer',
                    'business_timezone' => true,
                ]);
                if (($initial['variant_selection'] ?? 'all') === 'selected') {
                    $bySku = $product->variants->keyBy('sku');
                    $payload['scope_type'] = 'variants';
                    $payload['variant_ids'] = array_map(fn ($variant) => $bySku[$variant['sku']]->id, $this->selectedDraftVariants($data['variants'], $initial));
                }
                $request = OfferRequest::create('/admin/offers', 'POST', $payload);
                $request->setUserResolver(fn () => $actor);
                $validator = Validator::make($payload, $request->rules());
                $validator->validate();
                $request->setValidator($validator);
                if (! $request->boolean('retail_enabled') && ! $request->boolean('wholesale_enabled')) {
                    throw ValidationException::withMessages(['initial_offer' => __('pricing.audience_required')]);
                }
                foreach ($this->selectedDraftVariants($data['variants'], $initial) as $draftVariant) {
                    foreach (['retail', 'wholesale'] as $audience) {
                        if ($request->boolean($audience.'_enabled') && CatalogPriceInput::amount($draftVariant[$audience.'_price']) === null) {
                            throw ValidationException::withMessages(['initial_offer' => __('pricing.audience_required')]);
                        }
                    }
                }
                $this->offers->createOffer($actor, $request->offerPayload());
            }

            if (in_array($data['publication_status'] ?? 'draft', ['published', 'scheduled'], true)) {
                Gate::forUser($actor)->authorize('catalog.publish');
            }
            if ($addToPicks) {
                app(HomePicksService::class)->addProduct($actor, $product->id);
            }

            if ($key !== null) {
                $product->forceFill(['create_command_key' => $key, 'create_command_hash' => $hash])->save();
            }

            return $product;
        });
    }

    private function selectedDraftVariants(array $variants, array $initial): array
    {
        if (($initial['variant_selection'] ?? 'all') === 'all') {
            return $variants;
        }
        $validated = Validator::make($initial, ['variant_selection' => 'required|in:selected', 'variant_indexes' => 'required|array|min:1', 'variant_indexes.*' => ['required', 'integer', Rule::in(array_keys($variants))]])->validate();

        return array_values(array_intersect_key($variants, array_flip($validated['variant_indexes'])));
    }
}
