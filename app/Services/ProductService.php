<?php

namespace App\Services;

use App\Jobs\SyncSearchHitsJob;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;

/**
 * Handles product view tracking and product count caching.
 */
class ProductService
{
    /**
     * How long one viewer's view of one product is remembered, in seconds.
     */
    private const VIEW_DEDUP_TTL = 60 * 60 * 24;

    private const COUNT_CACHE_KEY = 'products.count';

    /**
     * Cache lifetime for the total product count.
     */
    private const COUNT_CACHE_TTL = 60 * 60 * 24 * 15;

    /**
     * Record a product view once per viewer within the dedup window
     */
    public function recordView(int $productId, string $viewerKey): void
    {
        $firstViewInWindow = Cache::add(
            "product-view:{$productId}:{$viewerKey}",
            true,
            self::VIEW_DEDUP_TTL,
        );

        if ($firstViewInWindow) {
            SyncSearchHitsJob::dispatch($productId);
        }
    }

    /**
     * Total number of products, counted at most once per cache window.
     */
    public function cachedCount(): int
    {
        return Cache::remember(self::COUNT_CACHE_KEY, self::COUNT_CACHE_TTL, fn () => Product::count());
    }

    /**
     * Drop the cached count so the next read recounts
     */
    public function forgetCachedCount(): void
    {
        Cache::forget(self::COUNT_CACHE_KEY);
    }
}
