<?php

namespace App\Actions\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ProductSearchService;
use App\Support\CatalogCache;
use App\Support\CategoryFilterSchema;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SearchProductsAction
{
    public function __construct(
        private readonly ProductSearchService $searchService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     products: LengthAwarePaginator<int, Product>,
     *     didYouMean: ?string,
     *     filterOptions: array{
     *         categories: Collection<int, Category>,
     *         brands: Collection<int, Brand>,
     *         colors: list<string>,
     *         sizes: list<string>,
     *         supports_size: bool,
     *         attribute_filters: array<string, array{label: string, options: list<string>}>
     *     }
     * }
     */
    public function execute(array $filters, ?Category $scopedCategory = null, int $perPage = 24): array
    {
        $query = Product::query()
            ->active()
            ->with(['seller', 'category', 'brand', 'variants', 'media'])
            ->withCount('approvedReviews')
            ->withAvg('approvedReviews', 'rating')
            ->addSelect([
                'effective_min_price' => ProductVariant::query()
                    ->selectRaw('MIN(COALESCE(discount_price, price) + 0)')
                    ->whereColumn('product_variants.product_id', 'products.id'),
            ]);

        $didYouMean = null;
        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $searchResult = $this->searchService->searchProductIds($search);
            $didYouMean = $searchResult['did_you_mean'];

            if ($searchResult['ids'] === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('products.id', $searchResult['ids']);
            }
        }

        $categorySlug = trim((string) ($filters['kategori'] ?? ''));
        $targetCategory = $scopedCategory;
        if ($targetCategory === null && $categorySlug !== '') {
            $targetCategory = Category::query()->with(['parent', 'children'])->where('slug', $categorySlug)->first();
        }

        $categoryIds = null;
        if ($targetCategory !== null) {
            $targetCategory->loadMissing(['parent', 'children']);
            $categoryIds = $targetCategory->children->pluck('id')->prepend($targetCategory->id)->all();
            $query->whereIn('products.category_id', $categoryIds);
        } elseif ($categorySlug !== '') {
            $query->whereRaw('1 = 0');
        }

        $supportsSize = CategoryFilterSchema::supportsSize($targetCategory);
        $attributeFilters = CategoryFilterSchema::attributeFiltersFor($targetCategory);

        $brandSlug = trim((string) ($filters['marka'] ?? ''));
        if ($brandSlug !== '') {
            $query->whereHas('brand', function (Builder $brandQuery) use ($brandSlug): void {
                $brandQuery->where('slug', $brandSlug);
            });
        }

        $minPrice = $filters['min'] ?? null;
        $maxPrice = $filters['max'] ?? null;
        $color = trim((string) ($filters['renk'] ?? ''));
        $size = $supportsSize ? trim((string) ($filters['beden'] ?? '')) : '';

        if (($minPrice !== null && $minPrice !== '') || ($maxPrice !== null && $maxPrice !== '') || $color !== '' || $size !== '') {
            $query->whereHas('variants', function (Builder $variantQuery) use ($minPrice, $maxPrice, $color, $size): void {
                if ($minPrice !== null && $minPrice !== '' && is_numeric($minPrice)) {
                    $variantQuery->whereRaw('(COALESCE(discount_price, price) + 0) >= (? + 0)', [(float) $minPrice]);
                }

                if ($maxPrice !== null && $maxPrice !== '' && is_numeric($maxPrice)) {
                    $variantQuery->whereRaw('(COALESCE(discount_price, price) + 0) <= (? + 0)', [(float) $maxPrice]);
                }

                if ($color !== '') {
                    $variantQuery->where('color', $color);
                }

                if ($size !== '') {
                    $variantQuery->where('size', $size);
                }
            });
        }

        // Kategoriye özel teknik özellik filtreleri (ozellik[ram]=16 GB vb.)
        $selectedAttributes = $filters['ozellik'] ?? [];
        if (is_array($selectedAttributes) && $attributeFilters !== []) {
            foreach ($selectedAttributes as $attrKey => $attrValue) {
                if (! is_string($attrKey) || ! array_key_exists($attrKey, $attributeFilters)) {
                    continue;
                }

                $value = trim((string) $attrValue);
                if ($value !== '') {
                    $query->where("products.attributes->{$attrKey}", $value);
                }
            }
        }

        $minRating = $filters['puan'] ?? null;
        if ($minRating !== null && $minRating !== '' && is_numeric($minRating)) {
            $ratingFloor = (float) $minRating;
            $query->whereRaw(
                '(SELECT COALESCE(AVG(reviews.rating), 0) FROM reviews WHERE reviews.product_id = products.id AND reviews.is_approved = 1) >= (? + 0)',
                [$ratingFloor]
            );
        }

        $sort = (string) ($filters['sirala'] ?? 'en-yeni');

        match ($sort) {
            'fiyat-artan' => $query->orderBy('effective_min_price', 'asc'),
            'fiyat-azalan' => $query->orderBy('effective_min_price', 'desc'),
            'en-cok-degerlendirilen' => $query
                ->orderByDesc('approved_reviews_count')
                ->orderByDesc('approved_reviews_avg_rating')
                ->latest('products.id'),
            default => $query->latest('products.id'),
        };

        $products = $query->paginate($perPage)->withQueryString();

        return [
            'products' => $products,
            'didYouMean' => $didYouMean,
            'filterOptions' => CatalogCache::filterOptions(
                $targetCategory,
                $categoryIds,
                $scopedCategory === null,
                $supportsSize,
                $attributeFilters
            ),
        ];
    }
}
