<?php

use App\Enums\UserRole;
use App\Events\ProductCreated;
use App\Events\ProductDeleted;
use App\Events\ProductUpdated;
use App\Jobs\SyncSearchHitsJob;
use App\Models\Product;
use App\Services\OpenSearchService;
use App\Services\ProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\Support\FakeOpenSearch;

beforeEach(function () {
    $this->fake = new FakeOpenSearch;
    $this->app->instance(OpenSearchService::class, $this->fake);
});

describe('GET /api/products', function () {
    it('serves results from the index without touching the database', function () {
        $this->fake->response = searchResponse([
            productDocument(['id' => 1, 'name' => 'Coffee Grinder']),
            productDocument(['id' => 2, 'name' => 'Kettle']),
        ]);

        DB::enableQueryLog();
        $response = $this->getJson('/api/products');

        $response->assertOk()->assertJsonCount(2, 'data');

        expect(DB::getQueryLog())->toBeEmpty();
    });

    it('exposes the fields the storefront needs', function () {
        $this->fake->response = searchResponse([productDocument(['id' => 3])]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'description', 'category', 'price', 'image', 'sponsored', 'search_hits']]]);
    });

    it('includes the relevance score on search hits', function () {
        $this->fake->response = searchResponse([productDocument(['_score' => 9.87654])]);

        $this->getJson('/api/products?search=coffee')
            ->assertOk()
            ->assertJsonPath('data.0.relevance_score', 9.877);
    });

    it('omits the relevance score when browsing, where every score is equal', function () {
        $this->fake->response = ['hits' => ['total' => ['value' => 1], 'hits' => [
            ['_source' => productDocument()],
        ]]];

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonMissingPath('data.0.relevance_score');
    });

    it('returns an empty page rather than an error past the result window', function () {
        $this->fake->response = searchResponse([], total: 1000000);

        $this->getJson('/api/products?page=101&per_page=100')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.last_page', 100);
    });

    it('uses the configured page size when the request asks for none', function () {
        $this->getJson('/api/products')->assertOk();

        expect($this->fake->lastSearchBody['size'])->toBe(config('pagination.default_per_page'));
    });

    it('clamps an oversized per_page, so one request cannot pull the whole index', function () {
        $this->getJson('/api/products?per_page=99999')->assertOk();

        expect($this->fake->lastSearchBody['size'])->toBe(config('pagination.max_per_page'));
    });

    it('never asks for fewer than one result', function () {
        $this->getJson('/api/products?per_page=0')->assertOk();

        expect($this->fake->lastSearchBody['size'])->toBe(1);
    });
});

describe('GET /api/products/{id}', function () {
    it('reads the authoritative row from the database', function () {
        $product = Product::factory()->create(['name' => 'Kettle']);

        $this->getJson("/api/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Kettle');
    });

    it('records the view asynchronously so the response is not delayed', function () {
        Queue::fake();
        $product = Product::factory()->create();

        $this->getJson("/api/products/{$product->id}")->assertOk();

        Queue::assertPushed(SyncSearchHitsJob::class, fn ($job) => $job->productId === $product->id);
    });

    it('counts one viewer once, however many times they reload', function () {
        Queue::fake();
        $product = Product::factory()->create();

        $this->getJson("/api/products/{$product->id}")->assertOk();
        $this->getJson("/api/products/{$product->id}")->assertOk();

        Queue::assertPushed(SyncSearchHitsJob::class, 1);
    });

    it('404s for a product that does not exist', function () {
        $this->getJson('/api/products/999999')->assertNotFound();
    });

    it('turns a stored upload path into a public URL', function () {
        $product = Product::factory()->create(['image' => 'product/images/a.jpg']);

        $this->getJson("/api/products/{$product->id}")
            ->assertJsonPath('data.image', asset('storage/product/images/a.jpg'));
    });
});

describe('admin writes', function () {
    beforeEach(function () {
        $this->admin = makeUser(UserRole::ADMIN);
    });

    it('requires authentication', function () {
        $this->postJson('/api/admin/products', ['name' => 'X', 'price' => 1])
            ->assertUnauthorized();
    });

    it('lists products newest first without counting the table', function () {
        Product::factory()->count(3)->create();
        app(ProductService::class)->cachedCount();

        DB::enableQueryLog();
        $response = $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/products');

        $response->assertOk()->assertJsonPath('meta.total', 3);

        $counts = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'count(*)'));

        expect($counts)->toBeEmpty();
    });

    it('honours per_page and clamps it to the configured maximum', function () {
        Product::factory()->count(6)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/products?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/products?per_page=99999')
            ->assertOk()
            ->assertJsonPath('meta.per_page', config('pagination.max_per_page'));
    });

    it('reflects a new product in the total straight away', function () {
        Product::factory()->count(2)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/products')
            ->assertJsonPath('meta.total', 2);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/products', ['name' => 'Fresh', 'price' => 1])
            ->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/products')
            ->assertJsonPath('meta.total', 3);
    });

    it('reflects a deleted product in the total straight away', function () {
        $products = Product::factory()->count(3)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/products')
            ->assertJsonPath('meta.total', 3);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/admin/products/{$products->first()->id}")
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/products')
            ->assertJsonPath('meta.total', 2);
    });

    it('rejects a signed-in user who is not an admin', function () {
        $this->actingAs(makeUser(), 'sanctum')
            ->getJson('/api/admin/products')
            ->assertForbidden();
    });

    it('puts the admin check on every admin route, not just the ones tested here', function () {
        $adminRoutes = collect(Route::getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/admin/products'));

        expect($adminRoutes)->not->toBeEmpty()
            ->and($adminRoutes->every(fn ($r) => in_array('isAdmin', $r->gatherMiddleware())))->toBeTrue();
    });

    it('validates the payload', function () {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/products', ['price' => 'free'])
            ->assertStatus(422);
    });

    it('creates a product and announces it for indexing', function () {
        Event::fake([ProductCreated::class]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/products', ['name' => 'Grinder', 'price' => 49.9])
            ->assertCreated();

        $product = Product::firstWhere('name', 'Grinder');

        Event::assertDispatched(ProductCreated::class, fn ($e) => $e->productId === $product->id);
    });

    it('updates a product and announces it', function () {
        Event::fake([ProductUpdated::class]);
        $product = Product::factory()->create(['name' => 'Old']);

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/admin/products/{$product->id}", ['name' => 'New', 'price' => 10])
            ->assertOk();

        expect($product->refresh()->name)->toBe('New');
        Event::assertDispatched(ProductUpdated::class);
    });

    it('deletes a product and announces it', function () {
        Event::fake([ProductDeleted::class]);
        $product = Product::factory()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/admin/products/{$product->id}")
            ->assertOk();

        expect(Product::find($product->id))->toBeNull();
        Event::assertDispatched(ProductDeleted::class);
    });

    it('returns before the index is written, so a slow cluster cannot slow a write', function () {
        Queue::fake();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/admin/products', ['name' => 'Fast', 'price' => 5])
            ->assertCreated();

        expect($this->fake->indexed)->toBeEmpty();
    });
});
