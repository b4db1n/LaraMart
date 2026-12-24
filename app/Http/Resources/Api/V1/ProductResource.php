<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $displayVariant = $this->displayVariant();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'status' => $this->status,
            'attributes' => $this->formattedAttributes(),
            'thumbnail_url' => $this->thumbnailUrl(),
            'min_price' => $displayVariant?->effectivePrice(),
            'total_stock' => $this->totalStock(),
            'rating_avg' => isset($this->approved_reviews_avg_rating)
                ? round((float) $this->approved_reviews_avg_rating, 2)
                : null,
            'reviews_count' => isset($this->approved_reviews_count)
                ? (int) $this->approved_reviews_count
                : null,
            'seller' => $this->whenLoaded('seller', fn (): array => [
                'id' => $this->seller->id,
                'store_name' => $this->seller->store_name,
                'slug' => $this->seller->slug,
            ]),
            'category' => new CategoryResource($this->whenLoaded('category')),
            'brand' => $this->whenLoaded('brand', fn (): ?array => $this->brand !== null ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ] : null),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
