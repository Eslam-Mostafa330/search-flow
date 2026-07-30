<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\ProductService;

/**
 * Invalidates derived state after a product row changes.
 */
class ProductObserver
{
    public function __construct(private readonly ProductService $products) {}

    public function created(Product $product): void
    {
        $this->products->forgetCachedCount();
    }

    public function deleted(Product $product): void
    {
        $this->products->forgetCachedCount();
    }
}
