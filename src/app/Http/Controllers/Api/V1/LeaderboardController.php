<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\LeaderboardEntryResource;
use App\Services\Leaderboard\Leaderboard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Leaderboard
 *
 * Global ranking of players by completed quizzes.
 */
class LeaderboardController extends Controller
{
    /**
     * Get leaderboard rankings
     *
     * Returns users ranked in the top 100 places by the number
     * of completed quizzes. Users with the same count share
     * a rank, so the list may contain more than 100 entries.
     *
     * If the request has a valid token, `me` contains the current
     * user's position — even if they are already in the list.
     * `me` is `null` without a token or when the user has no completed
     * quizzes yet.
     */
    public function index(Request $request, Leaderboard $leaderboard): AnonymousResourceCollection
    {
        $user = $request->user('sanctum');

        $top = $leaderboard->top();

        $me = $user ? $leaderboard->positionOf($user->id) : null;

        return LeaderboardEntryResource::collection($top)
            ->additional(['me' => $me ? new LeaderboardEntryResource($me) : null]);
    }
}
