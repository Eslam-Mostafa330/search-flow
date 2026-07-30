<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Seed one million products for search performance testing
 */
class MillionProductSeeder extends Seeder
{
    private const TOTAL = 1000000;

    /**
     * Number of records inserted per batch.
     */
    private const CHUNK = 1000;

    /**
     * Available product brands.
     */
    private const BRANDS = [
        'Apple', 'Samsung', 'Sony', 'Dell', 'HP', 'Lenovo', 'Nike', 'Adidas',
        'Puma', 'Lego', 'Philips', 'Bosch', 'Canon', 'Nikon', 'Asus', 'Logitech',
        'JBL', 'Anker', 'Xiaomi', 'Huawei',
    ];

    /**
     * Product names mapped to their categories.
     */
    private const NOUNS = [
        'Phone' => 'Electronics',
        'Laptop' => 'Electronics',
        'Headphones' => 'Electronics',
        'Camera' => 'Electronics',
        'Monitor' => 'Electronics',
        'Keyboard' => 'Electronics',
        'Watch' => 'Fashion',
        'Sneakers' => 'Fashion',
        'Backpack' => 'Fashion',
        'Jacket' => 'Fashion',
        'Blender' => 'Home',
        'Vacuum' => 'Home',
        'Lamp' => 'Home',
        'Chair' => 'Home',
        'Ball' => 'Sports',
        'Racket' => 'Sports',
        'Dumbbell' => 'Sports',
        'Puzzle' => 'Toys',
        'Robot Kit' => 'Toys',
        'Board Game' => 'Toys',
    ];

    private const VARIANTS = [
        'Pro', 'Max', 'Ultra', 'Mini', 'Air', 'Classic', 'Sport', 'Plus',
        'Lite', 'Prime', 'Neo', 'Edge',
    ];

    /**
     * Generate and insert the sample products.
     */
    public function run(): void
    {
        DB::disableQueryLog();

        $now = now();
        $brands = self::BRANDS;
        $nouns = array_keys(self::NOUNS);
        $variants = self::VARIANTS;

        $products = LazyCollection::make(function () use ($now, $brands, $nouns, $variants) {
            for ($i = 1; $i <= self::TOTAL; $i++) {
                $brand = $brands[mt_rand(0, count($brands) - 1)];
                $noun = $nouns[mt_rand(0, count($nouns) - 1)];
                $variant = $variants[mt_rand(0, count($variants) - 1)];
                $name = "{$brand} {$noun} {$variant} {$i}";

                yield [
                    'name' => $name,
                    'description' => "The {$name} is a {$variant} edition {$noun} by {$brand}, built for everyday use.",
                    'category' => self::NOUNS[$noun],
                    'price' => mt_rand(500, 200000) / 100,
                    'image' => null,
                    'search_hits' => (int) round(mt_rand(0, 100000) ** 0.6),
                    'sponsored' => mt_rand(1, 100) <= 8,
                    'created_at' => $now->copy()->subDays(mt_rand(0, 365)),
                    'updated_at' => $now,
                ];
            }
        });

        $this->command->info('Seeding '.number_format(self::TOTAL).' products...');

        $progressBar = $this->command->getOutput()->createProgressBar(self::TOTAL);
        $progressBar->setRedrawFrequency(self::CHUNK);

        foreach ($products->chunk(self::CHUNK) as $chunk) {
            Product::insertOrIgnore($chunk->all());

            $progressBar->advance($chunk->count());
        }

        $progressBar->finish();

        app(ProductService::class)->forgetCachedCount();

        $this->command->newLine();
        $this->command->info('Done. Now build the read-model:  php artisan search:index --fresh');
    }
}
