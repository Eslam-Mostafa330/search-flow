<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Page size
    |--------------------------------------------------------------------------
    |
    | "default" is used when a request sends no ?per_page=, "max" is the ceiling
    | a request may ask for. The cap matters here: page size becomes the OpenSearch
    | `size`, so an unbounded value would let one request pull the whole index.
    */

    'default_per_page' => 15,

    'max_per_page' => 100,
];
