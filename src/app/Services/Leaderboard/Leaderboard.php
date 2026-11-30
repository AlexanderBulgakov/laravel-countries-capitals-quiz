<?php

namespace App\Services\Leaderboard;

use App\Enums\QuizOutcome;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Leaderboard
{
    public const TOP_LIMIT = 100;

    private ?array $rankings = null;

    public function rankings(): array
    {
        return $this->rankings ??= Cache::tags(['leaderboard'])->remember(
            'rankings',
            now()->addMinutes(60),
            function () {
                return DB::table('users')
                    ->join('quiz_attempts', fn ($join) => $join
                        ->on('quiz_attempts.user_id', '=', 'users.id')
                        ->where('quiz_attempts.outcome', QuizOutcome::Completed->value))
                    ->select('users.id', 'users.name')
                    ->selectRaw('COUNT(quiz_attempts.id) as completed_count')
                    ->selectRaw('DENSE_RANK() OVER (ORDER BY COUNT(quiz_attempts.id) DESC) as rank')
                    ->groupBy('users.id')
                    ->orderByDesc('completed_count')
                    ->get()
                    ->map(fn ($row) => (array) $row)
                    ->all();
            }
        );
    }

    public function top(): array
    {
        return collect($this->rankings())->filter(fn ($row) => $row['rank'] <= self::TOP_LIMIT)->values()->all();
    }

    public function positionOf(int $userId): ?array
    {
        return collect($this->rankings())->firstWhere('id', $userId);
    }
}
