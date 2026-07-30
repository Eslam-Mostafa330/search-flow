<?php

namespace App\Services;

use App\Models\Product;
use OpenSearch\Client;
use OpenSearch\Exception\NotFoundHttpException;

/**
 * Manages the OpenSearch products index and executes low-level indexing
 * and search operations.
 */
class OpenSearchService
{
    public function __construct(private readonly Client $client) {}

    /**
     * Ensure the products index exists, optionally recreating it
     */
    public function ensureIndex(bool $fresh = false): void
    {
        if ((bool) $this->client->indices()->exists(['index' => $this->indexName()])) {
            if (! $fresh) {
                return;
            }

            $this->client->indices()->delete(['index' => $this->indexName()]);
        }

        $this->createIndex();
    }

    /**
     * Index or update a single product document
     */
    public function index(Product $product): void
    {
        $this->client->index([
            'index' => $this->indexName(),
            'id' => (string) $product->id,
            'body' => $product->toSearchArray(),
        ]);
    }

    /**
     * Remove a product document if it exists
     */
    public function remove(int $id): void
    {
        try {
            $this->client->delete(['index' => $this->indexName(), 'id' => (string) $id]);
        } catch (NotFoundHttpException) {}
    }

    /**
     * Index multiple products using a single bulk request
     *
     * @param  iterable<int, Product>  $products
     */
    public function bulkIndex(iterable $products): void
    {
        $body = [];

        foreach ($products as $product) {
            $body[] = ['index' => ['_index' => $this->indexName(), '_id' => (string) $product->id]];
            $body[] = $product->toSearchArray();
        }

        if ($body === []) {
            return;
        }

        $response = $this->client->bulk(['body' => $body]);

        if (! empty($response['errors'])) {
            $error = collect($response['items'] ?? [])->pluck('index.error')->filter()->first();
            throw new \RuntimeException('Bulk index failed: ' . json_encode($error));
        }
    }

    /**
     * Execute a search query and return the raw OpenSearch response
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function search(array $body): array
    {
        return $this->client->search(['index' => $this->indexName(), 'body' => $body]);
    }

    /**
     * Create the products index with its settings and mappings
     */
    private function createIndex(): void
    {
        $this->client->indices()->create([
            'index' => $this->indexName(),
            'body' => [
                'settings' => [
                    'number_of_shards' => config('opensearch.products.shards'),
                    'number_of_replicas' => config('opensearch.products.replicas'),
                    'analysis' => [
                        'analyzer' => [
                            'product_analyzer' => [
                                'type' => 'custom',
                                'tokenizer' => 'standard',
                                'filter' => ['lowercase', 'asciifolding'],
                            ],
                        ],
                    ],
                ],
                'mappings' => [
                    'properties' => [
                        'id' => ['type' => 'long'],
                        'name' => [
                            'type' => 'text',
                            'analyzer' => 'product_analyzer',
                            'fields' => ['keyword' => ['type' => 'keyword', 'ignore_above' => 256]],
                        ],
                        'description' => ['type' => 'text', 'analyzer' => 'product_analyzer'],
                        'category' => [
                            'type' => 'text',
                            'analyzer' => 'product_analyzer',
                            'fields' => ['keyword' => ['type' => 'keyword', 'ignore_above' => 256]],
                        ],
                        'price' => ['type' => 'scaled_float', 'scaling_factor' => 100],
                        'image' => ['type' => 'keyword', 'index' => false],
                        'sponsored' => ['type' => 'boolean'],
                        'search_hits' => ['type' => 'long'],
                    ],
                ],
            ],
        ]);
    }

    /**
     * Get the configured products index name
     */
    private function indexName(): string
    {
        return config('opensearch.products.index');
    }
}
