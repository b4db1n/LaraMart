<?php

namespace App\Support;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CatalogCache
{
    private const VERSION_KEY = 'laramart.catalog.version';

    private const TTL_SECONDS = 600;

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }

    /**
     * @return Collection<int, Category>
     */
    public static function megaMenuCategories(): Collection
    {
        $key = 'laramart.catalog.v'.self::version().'.mega_menu';

        return Cache::remember($key, self::TTL_SECONDS, static function (): Collection {
            return Category::query()
                ->whereNull('parent_id')
                ->with('children')
                ->orderBy('sort')
                ->orderBy('name')
                ->get();
        });
    }

    /**
     * @return Collection<int, Banner>
     */
    public static function homepageBanners(): Collection
    {
        $key = 'laramart.catalog.v'.self::version().'.banners';

        return Cache::remember($key, self::TTL_SECONDS, static function (): Collection {
            return Banner::query()
                ->where('is_active', true)
                ->orderBy('sort')
                ->get();
        });
    }

    /**
     * Ana sayfa Çok Satanlar ve Yeni Gelenler bloklarını tek birleştirilmiş eager-load ile önbelleğe alır.
     * Soğuk önbellekte bile 1.000+ ürünle < 15 sorgu, sıcak önbellekte 0 katalog sorgusu üretir.
     *
     * @return array{bestSellers: Collection<int, Product>, newArrivals: Collection<int, Product>}
     */
    public static function homepageProducts(): array
    {
        $key = 'laramart.catalog.v'.self::version().'.homepage_products';

        return Cache::remember($key, self::TTL_SECONDS, static function (): array {
            /** @var list<int> $bestSellerIds */
            $bestSellerIds = array_map(
                static fn (mixed $id): int => (int) $id,
                Product::query()
                    ->active()
                    ->leftJoin('reviews', static function ($join): void {
                        $join->on('reviews.product_id', '=', 'products.id')
                            ->where('reviews.is_approved', '=', 1);
                    })
                    ->groupBy('products.id')
                    ->orderByDesc(DB::raw('COUNT(reviews.id)'))
                    ->orderByDesc('products.id')
                    ->limit(8)
                    ->pluck('products.id')
                    ->all()
            );

            /** @var list<int> $newArrivalIds */
            $newArrivalIds = array_map(
                static fn (mixed $id): int => (int) $id,
                Product::query()
                    ->active()
                    ->latest('id')
                    ->limit(8)
                    ->pluck('id')
                    ->all()
            );

            $mergedIds = array_values(array_unique(array_merge($bestSellerIds, $newArrivalIds)));

            if ($mergedIds === []) {
                return [
                    'bestSellers' => collect(),
                    'newArrivals' => collect(),
                ];
            }

            $productsById = Product::query()
                ->whereIn('id', $mergedIds)
                ->with(['seller', 'category', 'brand', 'variants', 'media'])
                ->withCount('approvedReviews')
                ->withAvg('approvedReviews', 'rating')
                ->get()
                ->keyBy('id');

            $bestSellers = collect($bestSellerIds)
                ->map(static fn (int $id): ?Product => $productsById->get($id))
                ->filter()
                ->values();

            $newArrivals = collect($newArrivalIds)
                ->map(static fn (int $id): ?Product => $productsById->get($id))
                ->filter()
                ->values();

            return [
                'bestSellers' => $bestSellers,
                'newArrivals' => $newArrivals,
            ];
        });
    }

    /**
     * Yazım hatasına toleranslı arama için hafif aktif ürün sözlüğü (önbellekli).
     *
     * @return list<array{id: int, name: string, brand: string, category: string}>
     */
    public static function searchIndex(): array
    {
        $key = 'laramart.catalog.v'.self::version().'.search_index';

        return Cache::remember($key, self::TTL_SECONDS, static function (): array {
            return DB::table('products')
                ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
                ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
                ->where('products.status', 'active')
                ->select([
                    'products.id',
                    'products.name',
                    DB::raw('COALESCE(brands.name, "") as brand_name'),
                    DB::raw('COALESCE(categories.name, "") as category_name'),
                ])
                ->get()
                ->map(static fn (object $row): array => [
                    'id' => (int) $row->id,
                    'name' => (string) $row->name,
                    'brand' => (string) $row->brand_name,
                    'category' => (string) $row->category_name,
                ])
                ->all();
        });
    }

    /**
     * @param  list<int>|null  $categoryIds
     * @param  array<string, array{label: string, options: list<string>}>  $attributeFilters
     * @return array{
     *     categories: Collection<int, Category>,
     *     brands: Collection<int, Brand>,
     *     colors: list<string>,
     *     sizes: list<string>,
     *     supports_size: bool,
     *     attribute_filters: array<string, array{label: string, options: list<string>}>
     * }
     */
    public static function filterOptions(
        ?Category $targetCategory,
        ?array $categoryIds,
        bool $includeAllCategories,
        bool $supportsSize,
        array $attributeFilters
    ): array {
        $scopeKey = $targetCategory !== null ? 'cat_'.$targetCategory->id : 'all';
        $catFlag = $includeAllCategories ? '1' : '0';
        $key = 'laramart.catalog.v'.self::version().".filters.{$scopeKey}.{$catFlag}";

        $cached = Cache::remember($key, self::TTL_SECONDS, static function () use ($categoryIds, $includeAllCategories, $supportsSize): array {
            $variantPairsQuery = ProductVariant::query()->select(['color', 'size'])->distinct();
            if ($categoryIds !== null) {
                $variantPairsQuery->whereHas('product', fn (Builder $p) => $p->active()->whereIn('category_id', $categoryIds));
            }
            $variantPairs = $variantPairsQuery->get();

            $brandsQuery = Brand::query()->orderBy('name');
            if ($categoryIds !== null) {
                $brandsQuery->whereHas('products', fn (Builder $p) => $p->active()->whereIn('category_id', $categoryIds));
            }

            return [
                'categories' => $includeAllCategories
                    ? Category::query()->orderBy('sort')->orderBy('name')->get()
                    : collect(),
                'brands' => $brandsQuery->get(),
                'colors' => $variantPairs->pluck('color')->filter()->unique()->sort()->values()->all(),
                'sizes' => $supportsSize
                    ? $variantPairs->pluck('size')->filter(fn (mixed $s): bool => is_string($s) && $s !== '' && $s !== 'Standart')->unique()->sort()->values()->all()
                    : [],
            ];
        });

        return [
            'categories' => $cached['categories'],
            'brands' => $cached['brands'],
            'colors' => $cached['colors'],
            'sizes' => $cached['sizes'],
            'supports_size' => $supportsSize,
            'attribute_filters' => $attributeFilters,
        ];
    }
}
