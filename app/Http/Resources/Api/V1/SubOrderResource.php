<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SubOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SubOrder */
class SubOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'seller' => $this->whenLoaded('seller', fn (): array => [
                'id' => $this->seller->id,
                'store_name' => $this->seller->store_name,
                'slug' => $this->seller->slug,
            ]),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'cargo_company' => $this->cargo_company,
            'tracking_number' => $this->tracking_number,
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'subtotal' => (float) $this->subtotal,
            'shipping_amount' => (float) $this->shipping_amount,
            'commission_amount' => (float) $this->commission_amount,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
