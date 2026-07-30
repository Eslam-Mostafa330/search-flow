<?php

use App\Events\ProductCreated;
use App\Events\ProductDeleted;
use App\Events\ProductUpdated;
use App\Jobs\IndexProductJob;
use App\Jobs\SyncSearchHitsJob;
use App\Listeners\SyncProductSearchIndex;
use App\Models\Product;
use App\Services\OpenSearchService;
use App\Services\ProductService;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Support\Facades\Queue;
use OpenSearch\Exception\ServiceUnavailableHttpException;
use Tests\Support\FakeOpenSearch;

beforeEach(function () {
    $this->fake = new FakeOpenSearch;
    $this->app->instance(OpenSearchService::class, $this->fake);
});

describe('the write path', function () {
    it('queues indexing for every kind of product change', function (object $event) {
        Queue::fake();

        (new SyncProductSearchIndex)->handle($event);

        Queue::assertPushed(IndexProductJob::class, fn ($job) => $job->productId === 42);
    })->with([
        'created' => fn () => new ProductCreated(42),
        'updated' => fn () => new ProductUpdated(42),
        'deleted' => fn () => new ProductDeleted(42),
    ]);

    it('is wired up so a dispatched event really reaches the queue', function () {
        Queue::fake();

        ProductUpdated::dispatch(7);

        Queue::assertPushed(IndexProductJob::class);
    });

    it('keeps the write fast by never indexing inside the request', function () {
        Queue::fake();

        ProductCreated::dispatch(Product::factory()->create()->id);

        expect($this->fake->indexed)->toBeEmpty();
        Queue::assertPushed(IndexProductJob::class);
    });
});

describe('IndexProductJob', function () {
    it('writes the current row to the index', function () {
        $product = Product::factory()->create();

        (new IndexProductJob($product->id))->handle($this->fake);

        expect($this->fake->indexed)->toBe([$product->id]);
    });

    it('removes the document when the row is gone', function () {
        (new IndexProductJob(999))->handle($this->fake);

        expect($this->fake->removed)->toBe([999])
            ->and($this->fake->indexed)->toBeEmpty();
    });

    it('reads the row at run time, so a stale event cannot index stale data', function () {
        $product = Product::factory()->create(['name' => 'Old Name']);
        $product->update(['name' => 'New Name']);

        $indexed = null;
        $this->app->instance(OpenSearchService::class, new class($indexed) extends FakeOpenSearch
        {
            public function __construct(public mixed &$captured) {}

            public function index(Product $product): void
            {
                $this->captured = $product->name;
            }
        });

        (new IndexProductJob($product->id))->handle($this->app->make(OpenSearchService::class));

        expect($this->app->make(OpenSearchService::class)->captured)->toBe('New Name');
    });

    it('converges on the same result however many times it runs', function () {
        $product = Product::factory()->create();
        $job = new IndexProductJob($product->id);

        $job->handle($this->fake);
        $job->handle($this->fake);
        $job->handle($this->fake);

        expect($this->fake->indexed)->toBe([$product->id, $product->id, $product->id]);
    });

    it('retries temporary failures before giving up', function () {
        $job = new IndexProductJob(1);

        expect($job->tries)->toBe(5)
            ->and($job->backoff())->toBe([10, 30, 60, 120, 300])
            ->and($job->timeout)->toBeLessThan(90);
    });
});

describe('SyncSearchHitsJob', function () {
    it('counts the view and hands the refresh to the one job that indexes', function () {
        $product = Product::factory()->create(['search_hits' => 4]);

        Queue::fake();
        (new SyncSearchHitsJob($product->id))->handle();

        expect($product->refresh()->search_hits)->toBe(5);
        Queue::assertPushed(IndexProductJob::class, fn ($job) => $job->productId === $product->id);
    });

    it('does not count the same view twice when a retry re-runs it', function () {
        $product = Product::factory()->create(['search_hits' => 0]);

        $this->fake->indexFailure = new ServiceUnavailableHttpException('cluster down');

        $job = new SyncSearchHitsJob($product->id);
        $job->setJob(queueJobWithUuid('same-job-uuid'));

        // Five attempts, every one failing after the counter was claimed.
        foreach (range(1, 5) as $attempt) {
            try {
                $job->handle();
            } catch (ServiceUnavailableHttpException) {
                // The worker would release the job for retry here.
            }
        }

        expect($product->refresh()->search_hits)->toBe(1);
    });

    it('still counts views from separate jobs', function () {
        $product = Product::factory()->create(['search_hits' => 0]);

        foreach (['uuid-one', 'uuid-two'] as $uuid) {
            $job = new SyncSearchHitsJob($product->id);
            $job->setJob(queueJobWithUuid($uuid));
            $job->handle();
        }

        expect($product->refresh()->search_hits)->toBe(2);
    });

    it('survives the product being deleted mid-flight', function () {
        (new SyncSearchHitsJob(999))->handle();

        expect($this->fake->indexed)->toBeEmpty()
            ->and($this->fake->removed)->toBe([999]);
    });
});

describe('view deduplication', function () {
    it('queues a popularity bump on the first view', function () {
        Queue::fake();

        (new ProductService)->recordView(1, 'viewer-a');

        Queue::assertPushed(SyncSearchHitsJob::class, 1);
    });

    it('ignores repeat views from the same viewer', function () {
        Queue::fake();

        $products = new ProductService;
        $products->recordView(1, 'viewer-a');
        $products->recordView(1, 'viewer-a');
        $products->recordView(1, 'viewer-a');

        Queue::assertPushed(SyncSearchHitsJob::class, 1);
    });

    it('counts different viewers separately', function () {
        Queue::fake();

        $products = new ProductService;
        $products->recordView(1, 'viewer-a');
        $products->recordView(1, 'viewer-b');

        Queue::assertPushed(SyncSearchHitsJob::class, 2);
    });

    it('counts the same viewer on a different product', function () {
        Queue::fake();

        $products = new ProductService;
        $products->recordView(1, 'viewer-a');
        $products->recordView(2, 'viewer-a');

        Queue::assertPushed(SyncSearchHitsJob::class, 2);
    });
});

/**
 * A queued job whose uuid stays the same across attempts, as the real one does
 */
function queueJobWithUuid(string $uuid): QueueJob
{
    return Mockery::mock(QueueJob::class)->shouldReceive('uuid')->andReturn($uuid)->getMock();
}
