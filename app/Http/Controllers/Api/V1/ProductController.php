<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\SearchProductsAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function index(Request $request, SearchProductsAction $action): AnonymousResourceCollection
    {
        $perPage = min(50, max(1, (int) $request->integer('per_page', 15)));

        $filters = $request->only([
            'q',
            'kategori',
            'marka',
            'min',
            'max',
            'renk',
            'beden',
            'puan',
            'sirala',
            'ozellik',
        ]);

        $result = $action->execute($filters, null, $perPage);

        return ProductResource::collection($result['products'])->additional([
            'success' => true,
            'search' => [
                'query' => (string) ($filters['q'] ?? ''),
                'did_you_mean' => $result['didYouMean'] ?? null,
                'engine' => (string) config('scout.driver', 'database'),
            ],
        ]);
    }

    public function show(Product $product): JsonResponse
    {
        abort_if($product->status !== 'active', 404);

        $product->load(['seller', 'category.parent', 'brand', 'variants', 'media'])
            ->loadCount('approvedReviews')
            ->loadAvg('approvedReviews', 'rating');

        return response()->json([
            'success' => true,
            'data' => new ProductResource($product),
        ]);
    }
}
