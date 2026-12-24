<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireJsonContentType
{
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            $contentType = strtolower(trim((string) $request->header('Content-Type', '')));

            if (! str_starts_with($contentType, 'application/json') && ! str_contains($contentType, '+json')) {
                return response()->json(['message' => 'Content-Type must be application/json.'], 415);
            }
        }

        return $next($request);
    }
}
