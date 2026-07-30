<?php

namespace App\Traits;

use Illuminate\Http\Request;
use Illuminate\Support\Number;

trait ApiPagination
{
    /**
     * Resolve the requested page size within the configured limits
     */
    protected function perPage(Request $request): int
    {
        return Number::clamp(
            (int) $request->query('per_page', config('pagination.default_per_page')),
            min: 1,
            max: config('pagination.max_per_page'),
        );
    }
}
