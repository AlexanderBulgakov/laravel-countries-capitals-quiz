<?php

namespace App\Services\Quiz;

use App\Enums\Difficulty;
use App\Enums\Lifeline;
use App\Enums\QuizMode;
use App\Enums\QuizOutcome;
use App\Events\QuizAttemptFinished;
use App\Exceptions\LifelineUnavailable;
use App\Models\User;
use App\Services\Quiz\State\QuizStateStore;

/**
 * Tracks an in-progress quiz attempt in a QuizStateStore (session for web, cache for API).
 * Works for both unauthenticated and authenticated users.
 *
 * @phpstan-type Pending array{
 *     target_country_id: int,
 *     option_country_ids: list<int>,
 *     question_started_at: int,
 *     lifelines: list<string>,
 *     hidden_option_ids: list<int>,
 *     extra_seconds: int,
 * }
 * @phpstan-type Answer array{
 *     question_number: int,
 *     target_country_id: int,
 *     chosen_country_id: int|null,
 *     option_country_ids: list<int>,
 *     lifelines: list<string>,
 * }
 * @phpstan-type LastResult array{
 *     mode: string,
 *     outcome: string,
 *     score: int,
 *     stopped_at_question: int,
 *     money: int,
 * }
 * @phpstan-type State array{
 *     mode: string,
 *     total_questions: int,
 *     question_number: int,
 *     score: int,
 *     used_country_ids: list<int>,
 *     pending: Pending|null,
 *     answers: list<Answer>,
 *     last_result?: LastResult,
 *     used_lifelines: list<string>,
 * }
 */
class QuizSession
{
    public const TOTAL_QUESTIONS = 10;

    // 15 "visible" seconds for the answer + 1 second hidden behind the loader
    // (the first question — the initial loader; subsequent questions — the result
    // display delay). Subtracting these 1 second from the displayed counter is
    // handled entirely on the JS side (resources/js/app.js); question_started_at
    // is not adjusted here.
    private const DURATION_SECONDS = 16;

    // Added to the current question's deadline; question_started_at never moves.
    public const EXTRA_TIME_SECONDS = 10;

    public function __construct(private QuestionGenerator $generator, private QuizStateStore $store) {}

    public function start(QuizMode $mode): GeneratedQuestion
    {
        $question = $this->generator->generate($mode, [], Difficulty::forQuestion(1));

        $this->store->put([
            'mode' => $mode->value,
            'total_questions' => self::TOTAL_QUESTIONS,
            'question_number' => 1,
            'score' => 0,
            'used_country_ids' => [$question->targetCountryId],
            'pending' => $this->freshPending($question),
            'answers' => [],
            'used_lifelines' => [],
        ]);

        return $question;
    }

    public function current(): ?GeneratedQuestion
    {
        $state = $this->state();

        // No state at all → never started a quiz. State present but no
        // 'pending' → the previous attempt already finished (pending gets
        // cleared on finish, see submitAnswer()) — either way, nothing to resume.
        if (! $state || ! isset($state['pending'])) {
            return null;
        }

        return new GeneratedQuestion(
            mode: QuizMode::from($state['mode']),
            targetCountryId: $state['pending']['target_country_id'],
            optionCountryIds: $state['pending']['option_country_ids'],
        );
    }

    public function isInProgress(): bool
    {
        $pending = data_get($this->state(), 'pending');

        return $pending !== null && ! $this->isExpired($pending);
    }

    public function submitAnswer(?int $selectedCountryId): AnswerResult
    {
        $state = $this->state();

        assert($state !== null && $state['pending'] !== null);

        $pending = $state['pending'];

        $expired = $this->isExpired($pending);
        $validOption = ! is_null($selectedCountryId)
            && in_array($selectedCountryId, $pending['option_country_ids'], true);
        $correct = ! $expired && $validOption && $selectedCountryId === $pending['target_country_id'];

        // Late or forged answers are stored as unanswered, never as the forged id.
        $chosenCountryId = ($expired || ! $validOption) ? null : $selectedCountryId;

        $state = $this->recordAnswer($state, $pending, $chosenCountryId);

        if (! $correct) {
            return $this->finishAttempt(
                state: $state,
                pending: $pending,
                outcome: $expired ? QuizOutcome::Timeout : QuizOutcome::Failed,
                correct: false
            );
        }

        return $this->advance($state, $pending, $state['score'] + 1, correct: true);
    }

    /**
     * @param  State  $state
     * @param  Pending  $pending
     * @return State
     */
    private function recordAnswer(array $state, array $pending, ?int $chosenCountryId): array
    {
        $state['answers'][] = [
            'question_number' => $state['question_number'],
            'target_country_id' => $pending['target_country_id'],
            'chosen_country_id' => $chosenCountryId,
            'option_country_ids' => $pending['option_country_ids'],
            'lifelines' => $pending['lifelines'],
        ];

        return $state;
    }

    /**
     * Moves past the current question: finishes the attempt after the last one,
     * otherwise serves the next. Shared by answering and skipping.
     *
     * @param  State  $state
     * @param  Pending  $pending
     */
    private function advance(array $state, array $pending, int $score, bool $correct): AnswerResult
    {
        if ($state['question_number'] >= $state['total_questions']) {
            return $this->finishAttempt(
                state: [...$state, 'score' => $score],
                pending: $pending,
                outcome: QuizOutcome::Completed,
                correct: $correct,
            );
        }

        return $this->continueAttempt($state, $pending, $score, $correct);
    }

    /**
     * @param  State  $state
     * @param  Pending  $pending
     */
    private function finishAttempt(array $state, array $pending, QuizOutcome $outcome, bool $correct): AnswerResult
    {
        $this->store->put([
            ...$state,
            'pending' => null,
            'last_result' => [
                // Duplicated from $state['mode'] (already preserved by the spread
                // above) so lastResult() returns one self-contained snapshot for
                // the results page, instead of the controller having to read the
                // mode from the state separately.
                'mode' => $state['mode'],
                'outcome' => $outcome->value,
                'score' => $state['score'],
                'stopped_at_question' => $state['question_number'],
                'money' => PrizeLadder::moneyFor($state['score']),
            ],
        ]);

        return new AnswerResult(
            correct: $correct,
            correctCountryId: $pending['target_country_id'],
            score: $state['score'],
            finished: true,
            outcome: $outcome,
        );
    }

    /**
     * @param  State  $state
     * @param  Pending  $pending
     */
    private function continueAttempt(array $state, array $pending, int $score, bool $correct): AnswerResult
    {
        $mode = QuizMode::from($state['mode']);
        $nextQuestion = $this->generator->generate(
            $mode,
            $state['used_country_ids'],
            Difficulty::forQuestion($state['question_number'] + 1),
        );

        $this->store->put([
            ...$state,
            'question_number' => $state['question_number'] + 1,
            'score' => $score,
            'used_country_ids' => [...$state['used_country_ids'], $nextQuestion->targetCountryId],
            'pending' => $this->freshPending($nextQuestion),
        ]);

        return new AnswerResult(
            correct: $correct,
            correctCountryId: $pending['target_country_id'],
            score: $score,
            finished: false,
            nextQuestion: $nextQuestion,
        );
    }

    public function remainingSeconds(): int
    {
        return max(0, $this->secondsLeft(data_get($this->state(), 'pending')));
    }

    /**
     * @return LastResult|null
     */
    public function lastResult(): ?array
    {
        return data_get($this->state(), 'last_result');
    }

    public function score(): int
    {
        return data_get($this->state(), 'score', 0);
    }

    public function questionNumber(): int
    {
        return data_get($this->state(), 'question_number', 1);
    }

    public function totalQuestions(): int
    {
        return self::TOTAL_QUESTIONS;
    }

    /**
     * @return list<Answer>
     */
    public function answers(): array
    {
        return data_get($this->state(), 'answers', []);
    }

    public function dispatchFinishedEvent(User $user): void
    {
        $lastResult = $this->lastResult();

        assert($lastResult !== null);

        QuizAttemptFinished::dispatch(
            user: $user,
            mode: QuizMode::from($lastResult['mode']),
            outcome: QuizOutcome::from($lastResult['outcome']),
            score: $lastResult['score'],
            money: $lastResult['money'],
            stoppedAtQuestion: $lastResult['stopped_at_question'],
            answers: $this->answers()
        );
    }

    /**
     * @return list<int> option ids the client should hide
     */
    public function hiddenOptionIds(): array
    {
        return data_get($this->state(), 'pending.hidden_option_ids', []);
    }

    /**
     * @return list<string>
     */
    public function usedLifelines(): array
    {
        return data_get($this->state(), 'used_lifelines', []);
    }

    /**
     * @return list<int> option ids the client should hide
     */
    public function useFiftyFifty(): array
    {
        $state = $this->claimLifeline(Lifeline::FiftyFifty);

        assert($state['pending'] !== null);

        $pending = $state['pending'];

        $hiddenIds = array_values(
            collect($pending['option_country_ids'])
                ->reject(fn (int $id) => $id === $pending['target_country_id'])
                ->shuffle()
                ->take(2)
                ->all()
        );

        $state['pending']['hidden_option_ids'] = $hiddenIds;
        $this->store->put($state);

        return $hiddenIds;
    }

    /**
     * @return int seconds left on the extended timer
     */
    public function useExtraTime(): int
    {
        $state = $this->claimLifeline(Lifeline::ExtraTime);

        assert($state['pending'] !== null);

        $state['pending']['extra_seconds'] += self::EXTRA_TIME_SECONDS;
        $this->store->put($state);

        return $this->secondsLeft($state['pending']);
    }

    public function skip(): AnswerResult
    {
        $state = $this->claimLifeline(Lifeline::Skip);

        assert($state['pending'] !== null);

        $pending = $state['pending'];

        $state = $this->recordAnswer($state, $pending, null);

        // No point for a skipped question - which is why 10/10 becomes unreachable.
        return $this->advance($state, $pending, $state['score'], correct: false);
    }

    /**
     * @return Pending
     */
    private function freshPending(GeneratedQuestion $question): array
    {
        return [
            'target_country_id' => $question->targetCountryId,
            'option_country_ids' => $question->optionCountryIds,
            'question_started_at' => now()->getTimestamp(),
            'lifelines' => [],
            'hidden_option_ids' => [],
            'extra_seconds' => 0,
        ];
    }

    /**
     * @param  Pending  $pending
     */
    private function secondsLeft(array $pending): int
    {
        $elapsed = now()->getTimestamp() - $pending['question_started_at'];

        return self::DURATION_SECONDS + $pending['extra_seconds'] - $elapsed;
    }

    /**
     * @param  Pending  $pending
     */
    private function isExpired(array $pending): bool
    {
        return $this->secondsLeft($pending) <= 0;
    }

    /**
     * Validates and marks the lifeline as spent, returning the updated state
     * WITHOUT saving it — the caller adds its own effect and saves once.
     *
     * @return State
     */
    private function claimLifeline(Lifeline $lifeline): array
    {
        $state = $this->state();

        if (! $state || ! isset($state['pending'])) {
            throw LifelineUnavailable::noActiveQuiz();
        }

        if ($this->isExpired($state['pending'])) {
            throw LifelineUnavailable::questionExpired();
        }

        if (in_array($lifeline->value, $state['used_lifelines'], true)) {
            throw LifelineUnavailable::alreadyUsed();
        }

        $state['used_lifelines'] = [...$state['used_lifelines'], $lifeline->value];
        $state['pending']['lifelines'] = [...$state['pending']['lifelines'], $lifeline->value];

        return $state;
    }

    /**
     * @return State|null
     */
    private function state(): ?array
    {
        /** @var State|null $state */
        $state = $this->store->get();

        return $state;
    }
}
