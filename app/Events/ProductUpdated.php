<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after a product is updated. Carries the id so listeners
 * can refresh the search index.
 */
class ProductUpdated
{
    use Dispatchable;

    public function __construct(public readonly int $productId) {}
}
