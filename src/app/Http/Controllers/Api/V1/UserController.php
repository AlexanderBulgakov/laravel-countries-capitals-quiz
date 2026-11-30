<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;

/**
 * @group Authentication
 */
class UserController extends Controller
{
    /**
     * Get the current user
     *
     * Returns the profile information of the currently authenticated user.
     *
     * @authenticated
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
