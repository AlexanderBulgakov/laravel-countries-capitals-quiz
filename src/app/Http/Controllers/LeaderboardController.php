<?php

namespace App\Http\Controllers;

use App\Services\Leaderboard\Leaderboard;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeaderboardController extends Controller
{
    public function index(Leaderboard $leaderboard, Request $request): View
    {
        $top = $leaderboard->top();
        $user = $request->user();
        $userRank = $user ? $leaderboard->positionOf($user->id) : null;

        return view('leaderboard.index', compact('top', 'userRank'));
    }
}
