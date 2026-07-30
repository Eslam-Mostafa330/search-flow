<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Database\QueryException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use GuzzleHttp\Exception\ConnectException;
use InvalidArgumentException;
use OpenSearch\Exception\HttpExceptionInterface as OpenSearchHttpException;
use OpenSearch\Exception\OpenSearchExceptionInterface as OpenSearchException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Throwable;

trait ApiException
{
    use ApiResponse;

    /**
     * Turn any exception into the API's single JSON error shape
     */
    public static function apiException(Throwable $e): JsonResponse
    {
        /** Validation (e.g. request data) */
        if ($e instanceof ValidationException) {
            return self::apiResponse($e->errors(), __('http-statuses.422'), 422);
        }

        /** Business logic */
        if ($e instanceof UnprocessableEntityHttpException) {
            return self::apiResponse(null, $e->getMessage(), 422);
        }

        /** Bad request */
        if ($e instanceof InvalidArgumentException) {
            return self::apiResponse(null, $e->getMessage(), 400);
        }

        /** Not found */
        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            return self::apiResponse(null, __('http-statuses.404'), 404);
        }

        /** Unauthenticated */
        if ($e instanceof AuthenticationException) {
            return self::apiResponse(null, __('http-statuses.401'), 401);
        }

        /** Unauthorized / forbidden */
        if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
            return self::apiResponse(null, __('http-statuses.403'), 403);
        }

        /** Database errors */
        if ($e instanceof QueryException) {
            /** Duplicated resource */
            if ($e->errorInfo[1] === 1062) {
                return self::apiResponse(null, __('http-statuses.409'), 409);
            }
            
            /** Foreign key constraint (delete restricted) */
            if ($e->getCode() === '23000' && ($e->errorInfo[1] ?? null) === 1451) {
                return self::apiResponse(null, __('http-statuses.409'), 409);
            }
            return self::apiResponse(null, config('app.debug') ? $e->getMessage() : __('http-statuses.500'), 500);
        }

        /** Mail transport issues */
        if (
            $e instanceof \Symfony\Component\Mailer\Exception\TransportException ||
            $e instanceof \Symfony\Component\Mailer\Exception\TransportExceptionInterface
        ) {
            return self::apiResponse(null, __('http-statuses.503'), 503);
        }

        /** Handle OpenSearch and connection errors */
        if ($e instanceof OpenSearchException || $e instanceof ConnectException) {
            $transient = $e instanceof ConnectException
                || ($e instanceof OpenSearchHttpException && in_array($e->getStatusCode(), [408, 429, 503], true));

            $status = $transient ? 503 : 500;

            return self::apiResponse(null, config('app.debug') ? $e->getMessage() : __('http-statuses.'.$status), $status);
        }

        /** Generic HTTP exceptions */
        if ($e instanceof HttpException) {
            return self::apiResponse(null, $e->getMessage(), $e->getStatusCode());
        }

        /** Fallback */
        return self::apiResponse(null, config('app.debug') ? $e->getMessage() : __('http-statuses.500'), 500);
    }
}
