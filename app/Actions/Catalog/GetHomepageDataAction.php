<?php

namespace App\Actions\Catalog;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Support\CatalogCache;
use Illuminate\Support\Collection;

class GetHomepageDataAction
{
    /**
     * @return array{
     *     banners: Collection<int, Banner>,
     *     featuredCategories: Collection<int, Category>,
     *     bestSellers: Collection<int, Product>,
     *     newArrivals: Collection<int, Product>
     * }
     */
    public function execute(): array
    {
        $banners = CatalogCache::homepageBanners();
        $featuredCategories = CatalogCache::megaMenuCategories()->take(6)->values();
        $homepageProducts = CatalogCache::homepageProducts();

        return [
            'banners' => $banners,
            'featuredCategories' => $featuredCategories,
            'bestSellers' => $homepageProducts['bestSellers'],
            'newArrivals' => $homepageProducts['newArrivals'],
        ];
    }
}
