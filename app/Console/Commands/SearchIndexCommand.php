<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\OpenSearchService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Rebuild the OpenSearch index from the products table
 */
class SearchIndexCommand extends Command
{
    protected $signature = 'search:index {--fresh : Drop and recreate the index before loading}';

    protected $description = 'Bulk-index all products from MySQL into OpenSearch';

    protected $hidden = true;

    /**
     * Rebuild the search index from all products
     */
    public function handle(OpenSearchService $openSearch): int
    {
        $fresh = (bool) $this->option('fresh');

        $openSearch->ensureIndex($fresh);

        $total = Product::count();

        if ($total === 0) {
            $this->info('No products to index.');
            return self::SUCCESS;
        }

        $indexed = 0;

        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% — %elapsed:6s% elapsed, %remaining:6s% left');
        $bar->start();

        Product::query()
            ->orderBy('id')
            ->chunkById(
                config('opensearch.products.bulk_size'),
                function (Collection $chunk) use ($openSearch, $bar, &$indexed) {
                    $openSearch->bulkIndex($chunk);
                    $indexed += $chunk->count();
                    $bar->advance($chunk->count());
                },
            );

        $bar->finish();
        $this->newLine(2);

        Log::info('search:index finished', ['indexed' => $indexed, 'fresh' => $fresh]);

        $this->info("Indexed {$indexed} products.");

        return self::SUCCESS;
    }
}
