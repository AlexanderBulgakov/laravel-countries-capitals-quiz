<?php

namespace App\Http\Controllers;

use App\Services\Leaderboard\Leaderboard;
use Illuminate\View\View;

class LeaderboardController extends Controller
{
    public function index(Leaderboard $leaderboard): View
    {
        $top = $leaderboard->top();

        $userRank = auth()->check() ? $leaderboard->positionOf(auth()->id()) : null;

        return view('leaderboard.index', compact('top', 'userRank'));
    }
}
