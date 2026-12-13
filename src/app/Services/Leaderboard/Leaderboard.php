<?php

namespace App\Services\Leaderboard;

use App\Enums\QuizOutcome;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type Ranking array{id: int, name: string, completed_count: int, rank: int}
 */
class Leaderboard
{
    public const TOP_LIMIT = 100;

    /**
     * @var list<Ranking>|null
     */
    private ?array $rankings = null;

    /**
     * @return list<Ranking>
     */
    public function rankings(): array
    {
        return $this->rankings ??= Cache::tags(['leaderboard'])->remember(
            'rankings',
            now()->addMinutes(60),
            function () {
                $rows = DB::table('users')
                    ->join('quiz_attempts', fn ($join) => $join
                        ->on('quiz_attempts.user_id', '=', 'users.id')
                        ->where('quiz_attempts.outcome', QuizOutcome::Completed->value))
                    ->select('users.id', 'users.name')
                    ->selectRaw('COUNT(quiz_attempts.id) as completed_count')
                    ->selectRaw('DENSE_RANK() OVER (ORDER BY COUNT(quiz_attempts.id) DESC) as rank')
                    ->groupBy('users.id')
                    ->orderByDesc('completed_count')
                    ->get()
                    ->map(fn ($row) => [
                        'id' => (int) $row->id,
                        'name' => (string) $row->name,
                        'completed_count' => (int) $row->completed_count,
                        'rank' => (int) $row->rank,
                    ])
                    ->all();

                return array_values($rows);
            }
        );
    }

    /**
     * @return list<Ranking>
     */
    public function top(): array
    {
        return array_values(
            collect($this->rankings())
                ->filter(fn ($row) => $row['rank'] <= self::TOP_LIMIT)
                ->all()
        );
    }

    /**
     * @return Ranking|null
     */
    public function positionOf(int $userId): ?array
    {
        return collect($this->rankings())->firstWhere('id', $userId);
    }
}
