<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\ChangeCustomerPasswordRequest;
use App\Http\Requests\Customer\UpdateCustomerProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CustomerProfileController extends Controller
{
    /**
     * Retrieve the authenticated customer's profile.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new UserResource($request->user()),
        ], Response::HTTP_OK);
    }

    /**
     * Update the authenticated customer's profile details.
     */
    public function update(UpdateCustomerProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        if (isset($validated['email']) && $validated['email'] !== $user->email) {
            $user->email_verified_at = null;
        }

        $user->fill($validated)->save();

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user' => new UserResource($user->fresh()),
        ], Response::HTTP_OK);
    }

    /**
     * Change the authenticated customer's password and revoke other active tokens.
     */
    public function changePassword(ChangeCustomerPasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        $user->update([
            'password' => $request->validated('password'),
        ]);

        $currentToken = $user->currentAccessToken();
        $user->tokens()
            ->when($currentToken !== null && isset($currentToken->id), fn ($query) => $query->where('id', '!=', $currentToken->id))
            ->delete();

        return response()->json([
            'message' => 'Password changed successfully.',
        ], Response::HTTP_OK);
    }
}
