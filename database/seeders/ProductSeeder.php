<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Seed sample products for local development
 * with predictable products for search testing.
 */
class ProductSeeder extends Seeder
{
    public function run(): void
    {
        Product::factory()->create([
            'name' => 'Apple iPhone 15 Pro',
            'category' => 'Electronics',
            'search_hits' => 50000,
            'sponsored' => false,
        ]);

        Product::factory()->sponsored()->create([
            'name' => 'iPhone Fast Charger 20W',
            'category' => 'Electronics',
            'search_hits' => 1200,
        ]);

        Product::factory()->count(200)->create();
        Product::factory()->count(15)->sponsored()->create();
    }
}
