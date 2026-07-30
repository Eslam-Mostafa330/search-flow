<?php

namespace App\Jobs;

use App\Models\Product;
use App\Services\OpenSearchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Synchronizes a product with the search index.
 */
class IndexProductJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * Maximum execution time in seconds
     */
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
     * Synchronize the product with the search index
     */
    public function handle(OpenSearchService $openSearch): void
    {
        $product = Product::find($this->productId);

        if ($product === null) {
            $openSearch->remove($this->productId);
            return;
        }

        $openSearch->index($product);
    }

    /**
     * Log permanent job failures
     */
    public function failed(Throwable $e): void
    {
        Log::error('IndexProductJob permanently failed', [
            'product_id' => $this->productId,
            'error' => $e->getMessage(),
        ]);
    }
}
