<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\LeaderboardEntryResource;
use App\Services\Leaderboard\Leaderboard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeaderboardController extends Controller
{
    public function index(Request $request, Leaderboard $leaderboard): AnonymousResourceCollection
    {
        $user = $request->user('sanctum');

        $top = $leaderboard->top();

        $me = $user ? $leaderboard->positionOf($user->id) : null;

        return LeaderboardEntryResource::collection($top)
            ->additional(['me' => $me ? new LeaderboardEntryResource($me) : null]);
    }
}
