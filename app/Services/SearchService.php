<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/**
 * Builds product search queries and paginates the results
 */
class SearchService
{
    /**
     * Weight applied to product popularity when ranking results
     */
    private const HITS_WEIGHT = 0.5;

    /**
     * Maximum number of searchable results that can be paginated
     */
    private const MAX_RESULT_WINDOW = 10000;

    public function __construct(private readonly OpenSearchService $openSearch) {}

    /**
     * Search products and return a paginated result set
     *
     * @return LengthAwarePaginator<int, Product>
     */
    public function search(string $query, int $perPage): LengthAwarePaginator
    {
        $page = Paginator::resolveCurrentPage();
        $query = trim($query);

        $from = min(($page - 1) * $perPage, self::MAX_RESULT_WINDOW);

        $response = $this->openSearch->search([
            'from' => $from,
            'size' => max(0, min($perPage, self::MAX_RESULT_WINDOW - $from)),
            ...($query === '' ? $this->browsing() : $this->matching($query)),
        ]);

        return $this->paginate($response, $page, $perPage);
    }

    /**
     * Build the query used when browsing all products
     *
     * @return array<string, mixed>
     */
    private function browsing(): array
    {
        return [
            'query' => ['match_all' => new \stdClass],
            'sort' => [['name.keyword' => 'asc']],
        ];
    }

    /**
     * Build the query used for keyword searches
     *
     * @return array<string, mixed>
     */
    private function matching(string $query): array
    {
        return [
            'query' => [
                'function_score' => [
                    'query' => [
                        'multi_match' => [
                            'query' => $query,
                            'type' => 'best_fields',
                            'fields' => ['name^5', 'description^2', 'category^1'],
                            'fuzziness' => 'AUTO',
                            'prefix_length' => 1,
                            'minimum_should_match' => '2<70%',
                        ],
                    ],
                    'functions' => [
                        [
                            'field_value_factor' => [
                                'field' => 'search_hits',
                                'modifier' => 'log2p',
                                'factor' => self::HITS_WEIGHT,
                                'missing' => 0,
                            ],
                        ],
                    ],
                    'boost_mode' => 'multiply',
                ],
            ],
            'sort' => [
                ['sponsored' => 'desc'],
                ['_score' => 'desc'],
            ],
        ];
    }

    /**
     * Build products straight from the returned documents, no database read
     *
     * @param  array<string, mixed>  $response
     * @return LengthAwarePaginator<int, Product>
     */
    private function paginate(array $response, int $page, int $perPage): LengthAwarePaginator
    {
        $products = Product::hydrate(array_map(
            fn (array $hit) => $hit['_source'] + ['_score' => $hit['_score'] ?? null],
            $response['hits']['hits'] ?? [],
        ));

        return new LengthAwarePaginator(
            $products,
            min($response['hits']['total']['value'] ?? 0, self::MAX_RESULT_WINDOW),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page'],
        );
    }
}
