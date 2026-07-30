<?php

/*
|--------------------------------------------------------------------------
| HTTP status messages
|--------------------------------------------------------------------------
| Used by the ApiException trait (App\Traits\ApiException) to render a
| human-readable message for each mapped exception. Without this file the
| __('http-statuses.404') helper falls back to printing the key itself.
*/

return [
    '400' => 'Bad request.',
    '401' => 'Unauthenticated.',
    '403' => 'You are not authorized to perform this action.',
    '404' => 'Resource not found.',
    '409' => 'This action conflicts with existing data.',
    '422' => 'The given data was invalid.',
    '429' => 'Too many requests. Please slow down.',
    '500' => 'Something went wrong. Please try again later.',
    // Returned when the OpenSearch read-model is unreachable. Search degrades
    // gracefully; product writes are unaffected.
    '503' => 'Search is temporarily unavailable. Please try again shortly.',
];
