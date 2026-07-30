<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;

/**
 * One JSON envelope for every API response, success or failure.
 */
trait ApiResponse
{
    public static function apiResponse(mixed $data, ?string $message = null, int $status = 200): JsonResponse
    {
        $response = [
            'data' => ! empty($data) ? $data : [],
            'status' => $status >= 200 && $status < 300,
            'code' => $status,
        ];

        if ($message !== null) {
            $response = ['message' => $message] + $response;
        }

        return response()->json($response, $status);
    }

    public static function apiResponseStored(mixed $data, ?string $message = null): JsonResponse
    {
        return self::apiResponse($data, $message, 201);
    }

    public static function apiResponseUpdated(mixed $data, ?string $message = null): JsonResponse
    {
        return self::apiResponse($data, $message, 200);
    }

    public static function apiResponseDeleted(?string $message = null): JsonResponse
    {
        return self::apiResponse([], $message, 200);
    }
}
