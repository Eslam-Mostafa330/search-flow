<?php

namespace App\Exceptions;

use App\Traits\ApiException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    use ApiException;

    public function register(): void
    {
        $this->renderable(fn (Throwable $e) => self::apiException($e));
    }
}
