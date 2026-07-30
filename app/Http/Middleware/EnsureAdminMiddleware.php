<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EnsureAdminMiddleware
{
    /**
     * Let admins through and reject everyone else.
     *
     * Throwing rather than returning a response keeps the JSON error shape in
     * one place: App\Traits\ApiException renders every failure the same way.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->role !== UserRole::ADMIN) {
            throw new AccessDeniedHttpException;
        }

        return $next($request);
    }
}
