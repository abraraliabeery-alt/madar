<?php

namespace App\Http\Middleware\Integration;

use App\Support\Integration\ApiError;
use Closure;
use Illuminate\Http\Request;

class RequireScope
{
    public function handle(Request $request, Closure $next, string $scope)
    {
        $key = $request->attributes->get('api_key');
        if (!$key || !$key->hasScope($scope)) {
            return ApiError::make(403, 'insufficient_scope', 'This API key lacks the required scope: ' . $scope . '.', ['required_scope' => $scope]);
        }

        return $next($request);
    }
}
