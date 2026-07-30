<?php

return [
    'host' => env('OPENSEARCH_HOSTS', 'http://localhost:9200'),
    'username' => env('OPENSEARCH_USERNAME'),
    'password' => env('OPENSEARCH_PASSWORD'),
    'ssl_verify' => (bool) env('OPENSEARCH_SSL_VERIFY', true),
    'request_timeout' => (float) env('OPENSEARCH_REQUEST_TIMEOUT', 2.0),
    'retries' => (int) env('OPENSEARCH_RETRIES', 2),

    'products' => [
        'index' => env('OPENSEARCH_PRODUCTS_INDEX', 'products'),
        'bulk_size' => (int) env('OPENSEARCH_BULK_SIZE', 10000),
        'shards' => (int) env('OPENSEARCH_PRODUCTS_SHARDS', 1),
        'replicas' => (int) env('OPENSEARCH_PRODUCTS_REPLICAS', 0),
    ],
];
