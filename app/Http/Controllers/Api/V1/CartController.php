<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AddCartItemRequest;
use App\Http\Requests\Api\V1\UpdateCartItemRequest;
use App\Http\Resources\Api\V1\CartResource;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartCalculator;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index(Request $request, CartService $cartService, CartCalculator $calculator): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->buildCartResource($request->user(), $cartService, $calculator),
        ]);
    }

    public function store(AddCartItemRequest $request, CartService $cartService, CartCalculator $calculator): JsonResponse
    {
        $validated = $request->validated();
        $variant = ProductVariant::query()
            ->with('product')
            ->findOrFail((int) $validated['variant_id']);

        abort_if($variant->product->status !== 'active', 404);

        $cartService->addItem(
            user: $request->user(),
            variant: $variant,
            quantity: (int) ($validated['quantity'] ?? 1),
        );

        return response()->json([
            'success' => true,
            'message' => 'Ürün sepete eklendi.',
            'data' => $this->buildCartResource($request->user(), $cartService, $calculator),
        ], 201);
    }

    public function update(
        UpdateCartItemRequest $request,
        CartItem $cartItem,
        CartService $cartService,
        CartCalculator $calculator
    ): JsonResponse {
        $cartItem->loadMissing('variant');
        $cartService->updateItemQuantity($request->user(), $cartItem, (int) $request->validated('quantity'));

        return response()->json([
            'success' => true,
            'message' => 'Sepet güncellendi.',
            'data' => $this->buildCartResource($request->user(), $cartService, $calculator),
        ]);
    }

    public function destroy(
        Request $request,
        CartItem $cartItem,
        CartService $cartService,
        CartCalculator $calculator
    ): JsonResponse {
        $cartService->removeItem($request->user(), $cartItem);

        return response()->json([
            'success' => true,
            'message' => 'Ürün sepetten kaldırıldı.',
            'data' => $this->buildCartResource($request->user(), $cartService, $calculator),
        ]);
    }

    private function buildCartResource(User $user, CartService $cartService, CartCalculator $calculator): CartResource
    {
        $cart = $cartService->findCurrentCart($user);
        $items = $cart !== null
            ? $cart->items()->with(['variant.product.seller', 'variant.product.media'])->get()
            : collect();

        return new CartResource($calculator->calculate($items));
    }
}
