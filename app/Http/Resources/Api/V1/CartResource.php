<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CartItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array{
         *     groups: list<array{
         *         seller_id: int,
         *         seller_name: string,
         *         seller_slug: string,
         *         items: list<CartItem>,
         *         subtotal: float,
         *         shipping: float,
         *         free_shipping_remaining: float
         *     }>,
         *     subtotal: float,
         *     shipping: float,
         *     discount: float,
         *     total: float,
         *     item_count: int
         * } $summary
         */
        $summary = $this->resource;

        return [
            'item_count' => $summary['item_count'],
            'subtotal' => $summary['subtotal'],
            'shipping' => $summary['shipping'],
            'discount' => $summary['discount'],
            'total' => $summary['total'],
            'groups' => array_map(static function (array $group): array {
                return [
                    'seller_id' => $group['seller_id'],
                    'seller_name' => $group['seller_name'],
                    'seller_slug' => $group['seller_slug'],
                    'subtotal' => $group['subtotal'],
                    'shipping' => $group['shipping'],
                    'free_shipping_remaining' => $group['free_shipping_remaining'],
                    'items' => array_map(static function (CartItem $item): array {
                        $variant = $item->variant;
                        $product = $variant->product;

                        return [
                            'id' => $item->id,
                            'variant_id' => $variant->id,
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'product_slug' => $product->slug,
                            'variant_label' => $variant->label(),
                            'unit_price' => $variant->effectivePrice(),
                            'quantity' => (int) $item->quantity,
                            'line_total' => round($variant->effectivePrice() * $item->quantity, 2),
                            'stock' => (int) $variant->stock,
                            'thumbnail_url' => $variant->thumbnailUrl() ?? $product->thumbnailUrl(),
                        ];
                    }, $group['items']),
                ];
            }, $summary['groups']),
        ];
    }
}
