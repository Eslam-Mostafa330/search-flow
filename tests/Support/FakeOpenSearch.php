<?php

namespace Tests\Support;

use App\Models\Product;
use App\Services\OpenSearchService;
use Throwable;

/**
 * Stands in for the OpenSearch cluster: records what was written and replays a
 * canned search response, so tests assert on the query we build and the
 * documents we send without needing a running node.
 */
class FakeOpenSearch extends OpenSearchService
{
    /** @var array<int, int> */
    public array $indexed = [];

    /** @var array<int, int> */
    public array $removed = [];

    /** @var array<int, int> */
    public array $bulkIndexed = [];

    public int $ensureIndexCalls = 0;

    public bool $recreated = false;

    /** @var array<string, mixed> */
    public array $lastSearchBody = [];

    /** @var array<string, mixed> */
    public array $response = ['hits' => ['total' => ['value' => 0], 'hits' => []]];

    public ?Throwable $indexFailure = null;

    public function __construct() {}

    public function ensureIndex(bool $fresh = false): void
    {
        $this->ensureIndexCalls++;
        $this->recreated = $this->recreated || $fresh;
    }

    public function index(Product $product): void
    {
        if ($this->indexFailure !== null) {
            throw $this->indexFailure;
        }

        $this->indexed[] = (int) $product->id;
    }

    public function remove(int $id): void
    {
        $this->removed[] = $id;
    }

    public function bulkIndex(iterable $products): void
    {
        foreach ($products as $product) {
            $this->bulkIndexed[] = (int) $product->id;
        }
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function search(array $body): array
    {
        $this->lastSearchBody = $body;

        return $this->response;
    }
}
