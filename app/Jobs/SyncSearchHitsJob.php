<?php

namespace App\Jobs;

use App\Models\Product;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Synchronizes product search hits with the search index
 */
class SyncSearchHitsJob implements ShouldQueue
{
    use Queueable;

    /**
     * Cache lifetime for processed job claims
     */
    private const CLAIM_TTL = 1800;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(public readonly int $productId) {}

    /**
     * Return the retry delays for failed attempts
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 120, 300];
    }

    /**
     * Increment the product search hits and refresh its search document.
     */
    public function handle(): void
    {
        if ($this->claimTheIncrement()) {
            Product::whereKey($this->productId)->increment('search_hits');
        }

        IndexProductJob::dispatch($this->productId);
    }

    /**
     * Claim the search hit increment for the current job
     */
    private function claimTheIncrement(): bool
    {
        $uuid = $this->job?->uuid();

        return $uuid === null
            || Cache::add("search-hits-claimed:{$uuid}", true, self::CLAIM_TTL);
    }

    /**
     * Log permanent job failures
     */
    public function failed(Throwable $e): void
    {
        Log::error('SyncSearchHitsJob permanently failed', [
            'product_id' => $this->productId,
            'error' => $e->getMessage(),
        ]);
    }
}
