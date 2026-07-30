<?php

use App\Models\Product;
use App\Services\OpenSearchService;
use App\Services\SearchService;
use Tests\Support\FakeOpenSearch;

beforeEach(function () {
    $this->fake = new FakeOpenSearch;
    $this->search = new SearchService($this->fake);
});

describe('browsing with no term', function () {
    it('asks for every product, ordered alphabetically', function () {
        $this->search->search('', 15);

        expect($this->fake->lastSearchBody['query'])->toHaveKey('match_all')
            ->and($this->fake->lastSearchBody['sort'])->toBe([['name.keyword' => 'asc']]);
    });

    it('does not rank by popularity', function () {
        $this->search->search('', 15);

        expect($this->fake->lastSearchBody['query'])->not->toHaveKey('function_score');
    });
});

describe('searching with a term', function () {
    it('weights name above description above category', function () {
        $this->search->search('grinder', 15);

        $match = $this->fake->lastSearchBody['query']['function_score']['query']['multi_match'];

        expect($match['fields'])->toBe(['name^5', 'description^2', 'category^1'])
            ->and($match['query'])->toBe('grinder');
    });

    it('tolerates typos', function () {
        $this->search->search('grindr', 15);

        $match = $this->fake->lastSearchBody['query']['function_score']['query']['multi_match'];

        expect($match['fuzziness'])->toBe('AUTO');
    });

    it('multiplies relevance by log-damped popularity', function () {
        $this->search->search('grinder', 15);

        $factor = $this->fake->lastSearchBody['query']['function_score']['functions'][0]['field_value_factor'];

        expect($factor['field'])->toBe('search_hits')
            ->and($factor['modifier'])->toBe('log2p')
            ->and($this->fake->lastSearchBody['query']['function_score']['boost_mode'])->toBe('multiply');
    });

    it('pins sponsored products above organic ones by sorting, not boosting', function () {
        $this->search->search('grinder', 15);

        expect($this->fake->lastSearchBody['sort'])->toBe([
            ['sponsored' => 'desc'],
            ['_score' => 'desc'],
        ]);
    });

    it('trims the term so whitespace still counts as browsing', function () {
        $this->search->search('   ', 15);

        expect($this->fake->lastSearchBody['query'])->toHaveKey('match_all');
    });
});

describe('hydration', function () {
    it('builds products from the indexed document, never the database', function () {
        $this->fake->response = searchResponse([
            productDocument(['id' => 7, 'name' => 'Kettle', 'price' => 25.5]),
        ]);

        DB::enableQueryLog();
        $page = $this->search->search('kettle', 15);
        $queries = DB::getQueryLog();

        expect($page->items()[0])->toBeInstanceOf(Product::class)
            ->and($page->items()[0]->id)->toBe(7)
            ->and($page->items()[0]->name)->toBe('Kettle')
            ->and($queries)->toBeEmpty();
    });

    it('carries the relevance score through for ranking', function () {
        $this->fake->response = searchResponse([productDocument(['_score' => 12.3456])]);

        expect($this->search->search('coffee', 15)->items()[0]->_score)->toBe(12.3456);
    });

    it('returns an empty page when nothing matches', function () {
        $page = $this->search->search('nothing-matches-this', 15);

        expect($page->items())->toBeEmpty()
            ->and($page->total())->toBe(0);
    });
});

describe('page size', function () {
    it('asks the cluster for exactly the page size it was given', function () {
        $this->search->search('', 42);

        expect($this->fake->lastSearchBody['size'])->toBe(42)
            ->and($this->search->search('', 42)->perPage())->toBe(42);
    });
});

describe('deep pagination', function () {
    it('never asks beyond the result window, which OpenSearch would reject', function () {
        request()->merge(['page' => 500]);

        $this->search->search('', 100);

        $body = $this->fake->lastSearchBody;

        expect($body['from'] + $body['size'])->toBeLessThanOrEqual(10000);
    });

    it('shrinks the last servable page instead of overshooting', function () {
        request()->merge(['page' => 100]);

        $this->search->search('', 100);

        expect($this->fake->lastSearchBody['from'])->toBe(9900)
            ->and($this->fake->lastSearchBody['size'])->toBe(100);
    });

    it('caps the reported total so no advertised page 500s', function () {
        $this->fake->response = searchResponse([productDocument()], total: 1000000);

        expect($this->search->search('', 100)->total())->toBe(10000);
    });

    it('reports the real total when it is below the window', function () {
        $this->fake->response = searchResponse([productDocument()], total: 44);

        expect($this->search->search('', 15)->total())->toBe(44);
    });
});

it('is the only collaborator the read path needs', function () {
    expect(app(SearchService::class))->toBeInstanceOf(SearchService::class)
        ->and(app(OpenSearchService::class))->toBeInstanceOf(OpenSearchService::class);
});
