<?php

namespace App\Jobs;

use App\Models\Product;
use App\Support\CatalogCache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ProcessProductImageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $productId,
    ) {}

    public function handle(): void
    {
        $product = Product::query()->with('media')->find($this->productId);

        if ($product === null) {
            return;
        }

        $product->getMedia('products')->each(static function (Media $media): void {
            if ($media->getCustomProperty('optimized_at') !== null) {
                return;
            }

            $media->setCustomProperty('optimized_at', now()->toIso8601String());
            $media->setCustomProperty('optimized_by', 'ProcessProductImageJob');
            $media->save();
        });

        CatalogCache::flush();
    }
}
