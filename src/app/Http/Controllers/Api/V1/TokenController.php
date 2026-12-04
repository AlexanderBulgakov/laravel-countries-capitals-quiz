<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTokenRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * @group Authentication
 *
 * Issue and revoke personal access tokens.
 */
class TokenController extends Controller
{
    /**
     * Issue a token
     *
     * Exchanges email and password for a personal access token. The plain-text
     * token is returned only once — store it on the client.
     */
    public function store(StoreTokenRequest $request): JsonResponse
    {
        $email = $request->input('email');
        $password = $request->input('password');
        $deviceName = $request->input('device_name');

        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        return response()->json([
            'token' => $user->createToken($deviceName)->plainTextToken,
        ], 201);
    }

    /**
     * Revoke the current token
     *
     * Deletes the token used for this request. Other tokens of the user stay valid.
     *
     * @authenticated
     */
    public function destroy(#[CurrentUser] User $user): Response
    {
        $user->currentAccessToken()->delete();

        return response()->noContent();
    }
}
