<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after a product is deleted. Carries the id so listeners
 * can remove it from the search index.
 */
class ProductDeleted
{
    use Dispatchable;

    public function __construct(public readonly int $productId) {}
}
