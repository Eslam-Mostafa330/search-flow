<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Unit tests exercise the read path against a fake OpenSearch and need no
 * database. Feature tests drive the real pipeline and get a fresh schema.
 */
pest()->extend(TestCase::class)->in('Unit');

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/**
 * Create a user for a test.
 * 
 * @param  array<string, mixed>  $overrides
 */
function makeUser(UserRole $role = UserRole::USER, array $overrides = []): User
{
    return User::create([
        'name' => 'Test User',
        'email' => Str::random(12).'@example.com',
        'role' => $role,
        'password' => 'password',
        ...$overrides,
    ]);
}

/**
 * Canned OpenSearch response for the read-path tests
 *
 * @param  array<int, array<string, mixed>>  $products
 * @return array<string, mixed>
 */
function searchResponse(array $products, ?int $total = null): array
{
    $hits = array_map(fn (array $p) => [
        '_score' => $p['_score'] ?? 1.0,
        '_source' => collect($p)->except('_score')->all(),
    ], $products);

    return ['hits' => ['total' => ['value' => $total ?? count($hits)], 'hits' => $hits]];
}

/**
 * Attributes for one indexed product document
 *
 * @return array<string, mixed>
 */
function productDocument(array $overrides = []): array
{
    return array_merge([
        'id' => 1,
        'name' => 'Coffee Grinder',
        'description' => 'Burr grinder',
        'category' => 'Kitchen',
        'price' => 49.9,
        'image' => 'product/images/a.jpg',
        'sponsored' => false,
        'search_hits' => 0,
    ], $overrides);
}
