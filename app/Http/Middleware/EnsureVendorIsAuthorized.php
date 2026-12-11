<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVendorIsAuthorized
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $requirement = null): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isVendor() || $user->vendor === null) {
            return response()->json([
                'message' => 'Access denied. A vendor account is required.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($user->currentAccessToken() !== null && ! $user->tokenCan('vendor')) {
            return response()->json([
                'message' => 'Access denied. Token lacks vendor privileges.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($requirement === 'approved' && ! $user->vendor->isApproved()) {
            return response()->json(
                $user->vendor->unapprovedPayload(),
                Response::HTTP_FORBIDDEN
            );
        }

        return $next($request);
    }
}
