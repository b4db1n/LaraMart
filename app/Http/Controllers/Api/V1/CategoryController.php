<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\SearchProductsAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Category;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = CatalogCache::megaMenuCategories();

        return response()->json([
            'success' => true,
            'data' => CategoryResource::collection($categories),
        ]);
    }

    public function show(Request $request, Category $category, SearchProductsAction $action): JsonResponse
    {
        $category->load('children');
        $perPage = min(50, max(1, (int) $request->integer('per_page', 15)));

        $filters = $request->only(['marka', 'min', 'max', 'renk', 'beden', 'puan', 'sirala', 'ozellik']);
        $result = $action->execute($filters, $category, $perPage);

        return response()->json([
            'success' => true,
            'data' => [
                'category' => new CategoryResource($category),
                'products' => ProductResource::collection($result['products'])->response()->getData(true),
            ],
        ]);
    }
}
