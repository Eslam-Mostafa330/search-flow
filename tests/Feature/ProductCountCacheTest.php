<?php

use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->products = app(ProductService::class);
});

it('counts the table once and serves the cached value after that', function () {
    Product::factory()->count(3)->create();

    DB::enableQueryLog();
    $this->products->cachedCount();
    $this->products->cachedCount();
    $this->products->cachedCount();

    $counts = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'count(*)'));

    expect($counts)->toHaveCount(1)
        ->and($this->products->cachedCount())->toBe(3);
});

it('drops the cache when a product is created', function () {
    Product::factory()->count(2)->create();

    expect($this->products->cachedCount())->toBe(2);

    Product::factory()->create();

    expect($this->products->cachedCount())->toBe(3);
});

it('drops the cache when a product is deleted', function () {
    $products = Product::factory()->count(3)->create();

    expect($this->products->cachedCount())->toBe(3);

    $products->first()->delete();

    expect($this->products->cachedCount())->toBe(2);
});

it('leaves the cache alone on update, which cannot change the row count', function () {
    $product = Product::factory()->create();
    $this->products->cachedCount();

    DB::enableQueryLog();
    $product->update(['name' => 'Renamed']);

    $counts = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'count(*)'));

    expect($counts)->toBeEmpty();
});

it('does not see query-builder writes, which is why the seeder forgets explicitly', function () {
    Product::factory()->count(2)->create();

    expect($this->products->cachedCount())->toBe(2);

    // insertOrIgnore fires no model events, so the observer cannot help here.
    Product::insertOrIgnore([Product::factory()->raw()]);

    expect($this->products->cachedCount())->toBe(2)
        ->and(Product::count())->toBe(3);

    $this->products->forgetCachedCount();

    expect($this->products->cachedCount())->toBe(3);
});
