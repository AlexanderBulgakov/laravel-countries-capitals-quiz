<?php

namespace App\Services\Quiz;

use App\Enums\Difficulty;
use App\Enums\QuizMode;
use App\Models\Country;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class QuestionGenerator
{
    /**
     * whereHas('capitals') everywhere below — a country synced without a
     * capital row can't be rendered as a question or an option.
     *
     * @param  list<int>  $excludeCountryIds
     */
    public function generate(QuizMode $mode, array $excludeCountryIds = [], ?Difficulty $difficulty = null): GeneratedQuestion
    {
        // A tier can run dry on tiny datasets (tests, a half-synced dev DB) -
        // a question of the wrong difficulty beats a 500 mid-game.
        $target = $this->pickTarget($excludeCountryIds, $difficulty)
            ?? $this->pickTarget($excludeCountryIds, null)
            ?? throw new RuntimeException('No countries with capitals — run countries:sync first.');

        $distractorIds = Country::query()
            ->whereHas('capitals')
            ->where('region', $target->region)
            ->whereNotIn('id', [...$excludeCountryIds, $target->id])
            ->inRandomOrder()
            ->limit(3)
            ->pluck('id');

        $missing = 3 - $distractorIds->count();

        // Not every region has ≥3 other countries with capital data — top up from
        // any region rather than shipping a 2- or 3-option question.
        if ($missing > 0) {
            $extraIds = Country::query()
                ->whereHas('capitals')
                ->whereNotIn('id', [...$excludeCountryIds, $target->id, ...$distractorIds])
                ->inRandomOrder()
                ->limit($missing)
                ->pluck('id');

            $distractorIds = $distractorIds->merge($extraIds);
        }

        // Re-keys 0..3 after shuffle — without it, non-sequential int keys
        // would json_encode() as an object instead of an array.
        $optionCountryIds = array_values(
            collect([$target->id])
                ->merge($distractorIds)
                ->shuffle()
                ->all()
        );

        return new GeneratedQuestion(
            mode: $mode,
            targetCountryId: $target->id,
            optionCountryIds: $optionCountryIds,
        );
    }

    /**
     * @param  list<int>  $excludeCountryIds
     */
    private function pickTarget(array $excludeCountryIds, ?Difficulty $difficulty): ?Country
    {
        return Country::query()
            ->whereHas('capitals')
            ->whereNotIn('id', $excludeCountryIds)
            ->when($difficulty, fn ($query, Difficulty $difficulty) => $query->whereIn('id', $this->tierIds($difficulty)))
            ->inRandomOrder()
            ->first();
    }

    /**
     * Tiers are ranked over every country with a capital, not over what is left
     * in the current attempt - otherwise boundaries would shift question by question.
     */
    private function tierIds(Difficulty $difficulty): Builder
    {
        $tierCount = count(Difficulty::cases());

        $ranked = Country::query()
            ->whereHas('capitals')
            ->select('id')
            ->selectRaw("NTILE({$tierCount}) OVER (ORDER BY population DESC NULLS LAST) AS tier");

        return DB::query()
            ->fromSub($ranked, 'ranked')
            ->where('tier', $difficulty->value)
            ->select('id');
    }
}
