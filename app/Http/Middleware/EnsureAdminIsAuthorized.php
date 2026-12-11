<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminIsAuthorized
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            return response()->json([
                'message' => 'Access denied. An administrator account is required.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($user->is_active === false) {
            return response()->json([
                'message' => 'Your administrator account is suspended.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($user->currentAccessToken() !== null && ! $user->tokenCan('admin')) {
            return response()->json([
                'message' => 'Access denied. Token lacks administrator privileges.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
