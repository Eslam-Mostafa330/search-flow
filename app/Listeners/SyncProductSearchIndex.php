<?php

namespace App\Listeners;

use App\Events\ProductCreated;
use App\Events\ProductDeleted;
use App\Events\ProductUpdated;
use App\Jobs\IndexProductJob;

/**
 * Queues search index synchronization for product events
 */
class SyncProductSearchIndex
{
    /**
     * Dispatch a job to synchronize the product search index
     */
    public function handle(ProductCreated|ProductUpdated|ProductDeleted $event): void
    {
        IndexProductJob::dispatch($event->productId);
    }
}
