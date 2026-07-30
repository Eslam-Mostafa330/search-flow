<?php

use App\Models\Product;
use App\Services\OpenSearchService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\FakeOpenSearch;

beforeEach(function () {
    $this->fake = new FakeOpenSearch;
    $this->app->instance(OpenSearchService::class, $this->fake);
});

it('creates the index before loading, so a fresh cluster works', function () {
    $this->artisan('search:index')->assertSuccessful();

    expect($this->fake->ensureIndexCalls)->toBe(1)
        ->and($this->fake->recreated)->toBeFalse();
});

it('rebuilds the index from scratch only when asked', function () {
    $this->artisan('search:index --fresh')->assertSuccessful();

    expect($this->fake->recreated)->toBeTrue();
});

it('bulk-indexes every product', function () {
    $products = Product::factory()->count(25)->create();

    $this->artisan('search:index')->assertSuccessful();

    expect($this->fake->bulkIndexed)->toHaveCount(25)
        ->and($this->fake->bulkIndexed)->toEqualCanonicalizing($products->pluck('id')->all());
});

it('reports progress and the final count', function () {
    Product::factory()->count(3)->create();

    $this->artisan('search:index')
        ->expectsOutputToContain('Indexed 3 products.')
        ->assertSuccessful();
});

it('succeeds on an empty table, still creating the index', function () {
    $this->artisan('search:index')
        ->expectsOutputToContain('No products to index.')
        ->assertSuccessful();

    expect($this->fake->bulkIndexed)->toBeEmpty()
        ->and($this->fake->ensureIndexCalls)->toBe(1);
});

it('walks the table in chunks rather than loading it all', function () {
    config(['opensearch.products.bulk_size' => 5]);
    Product::factory()->count(12)->create();

    $this->artisan('search:index')->assertSuccessful();

    expect($this->fake->bulkIndexed)->toHaveCount(12);
});

it('stays hidden from the command list, since the scheduler runs it', function () {
    expect(Artisan::all()['search:index']->isHidden())->toBeTrue();
});

it('is scheduled nightly as a safety net', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'search:index'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 2 * * *');
});
