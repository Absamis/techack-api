<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AdminAuthController extends Controller
{
    /**
     * Authenticate an administrator and issue a Sanctum bearer token.
     */
    public function login(AdminLoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::query()->where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid email or password.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (! $user->isAdmin()) {
            return response()->json([
                'message' => 'Access denied. An administrator account is required.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($user->is_active === false) {
            return response()->json([
                'message' => 'Your administrator account is suspended.',
            ], Response::HTTP_FORBIDDEN);
        }

        $deviceName = $validated['device_name'] ?? 'admin_auth_token';
        $token = $user->createToken($deviceName, ['admin'])->plainTextToken;

        return response()->json([
            'message' => 'Administrator logged in successfully.',
            'user' => new UserResource($user),
            'access_token' => $token,
            'token_type' => 'Bearer',
        ], Response::HTTP_OK);
    }

    /**
     * Retrieve the authenticated administrator's profile.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new UserResource($request->user()),
        ], Response::HTTP_OK);
    }

    /**
     * Revoke the current Sanctum token for the authenticated administrator.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        return response()->json([
            'message' => 'Administrator logged out successfully.',
        ], Response::HTTP_OK);
    }
}
