<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after a product is created. Carries only the id so listeners
 * always reload the latest data from the database.
 */
class ProductCreated
{
    use Dispatchable;

    public function __construct(public readonly int $productId) {}
}
