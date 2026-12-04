<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Lifeline;
use App\Enums\QuizMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StartQuizRequest;
use App\Http\Requests\Api\V1\SubmitAnswerRequest;
use App\Models\User;
use App\Services\Quiz\AnswerResult;
use App\Services\Quiz\GeneratedQuestion;
use App\Services\Quiz\QuestionPresenter;
use App\Services\Quiz\QuizSession;
use App\Services\Quiz\State\CacheQuizStateStore;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * @group Quiz
 *
 * A quiz is 10 questions in a row. Each question has a 16-second timer;
 * a wrong answer or a timeout ends the attempt immediately. Each lifeline
 * can be used once per attempt. Completed attempts (all 10 questions)
 * count towards the leaderboard.
 *
 * Only one request per user is processed at a time: a concurrent
 * request to start, answer or use a lifeline gets `409` with
 * "Another quiz request is in progress."
 *
 * @authenticated
 */
class QuizController extends Controller
{
    public function __construct(private QuestionPresenter $presenter) {}

    /**
     * Start a new quiz
     *
     * Starts a new quiz for the authenticated user. If the
     * user already has a quiz in progress, the request is
     * rejected with an error and the message "A quiz is already in progress."
     * An expired quiz with unanswered questions does not
     * prevent the user from starting a new quiz.
     *
     * @responseFile 201 scenario="Quiz started" storage/responses/quiz/state.json
     *
     * @response 409 scenario="Quiz in progress" {"message": "A quiz is already in progress."}
     */
    public function store(StartQuizRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->withQuizLock($user, function () use ($request, $user) {
            $quizSession = $this->quizSession($user);

            if ($quizSession->isInProgress()) {
                return response()->json(['message' => 'A quiz is already in progress.'], 409);
            }

            $question = $quizSession->start(QuizMode::from($request->validated('mode')));

            return response()->json($this->stateResponse($quizSession, $question), 201);
        });
    }

    /**
     * Get the current quiz state
     *
     * Returns the current question, score, timer and used lifelines
     * of the authenticated user's active quiz. If no quiz is currently in
     * progress, the request returns an error with the message "No quiz in progress."
     *
     * If the time for the current question has run out,
     * the question is still returned with
     * `remaining_seconds: 0` — submit an answer to record the
     * timeout.
     *
     * @responseFile 200 scenario="Quiz in progress" storage/responses/quiz/state.json
     *
     * @response 404 scenario="No quiz" {"message": "No quiz in progress."}
     */
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        $quizSession = $this->quizSession($user);
        $question = $quizSession->current();

        if (is_null($question)) {
            return response()->json(['message' => 'No quiz in progress.'], 404);
        }

        return response()->json($this->stateResponse($quizSession, $question));
    }

    /**
     * Submit quiz answer
     *
     * Submits an answer to the current question. If no quiz
     * is currently in progress, the request returns an
     * error with the message "No quiz in progress."
     *
     * Send `option_id: null` when the timer runs out on the
     * client. Sent before the deadline, it counts as a wrong answer.
     *
     * An incorrect answer or an answer submitted after the deadline
     * ends the quiz attempt. Any answer submitted after the deadline
     * is treated as a timeout, even if the selected option is correct.
     *
     * The response contains either `next_question` (if the quiz
     * continues) or `finished: true` together with `outcome` (if the attempt has ended).
     *
     * @responseFile 200 scenario="Correct answer" storage/responses/quiz/result-next.json
     * @responseFile 200 scenario="Attempt ended" storage/responses/quiz/result-finished.json
     *
     * @response 409 scenario="No quiz" {"message": "No quiz in progress."}
     */
    public function answer(SubmitAnswerRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->withQuizLock($user, function () use ($request, $user) {
            $quizSession = $this->quizSession($user);

            if (is_null($quizSession->current())) {
                return response()->json(['message' => 'No quiz in progress.'], 409);
            }

            $optionId = $request->filled('option_id') ? $request->integer('option_id') : null;
            $result = $quizSession->submitAnswer($optionId);

            $this->dispatchIfFinished($result, $quizSession, $user);

            return response()->json($this->resultResponse($result, $quizSession));
        });
    }

    /**
     * Use a lifeline
     *
     * Uses one lifeline. Available lifelines:
     *
     * - `fifty-fifty` — returns `hidden_option_ids`: two wrong options to hide.
     * - `extra-time` — adds 10 seconds to the current question and returns
     *   the new `remaining_seconds`.
     * - `skip` — moves to the next question without a point; the response is
     *   the same as for an answer. Skipping the last question completes the quiz.
     *
     * Errors are returned using machine-readable codes in the `error` field:
     *
     * - `no_active_quiz` — No active quiz exists.
     * - `question_expired` — The current question's deadline has expired.
     * - `lifeline_already_used` — The requested lifeline has already been used.
     *
     * @urlParam lifeline string required The lifeline to use. Enum: fifty-fifty, extra-time, skip. Example: fifty-fifty
     *
     * @response 200 scenario="fifty-fifty" {"hidden_option_ids": [45, 68]}
     * @response 200 scenario="extra-time" {"remaining_seconds": 18}
     *
     * @responseFile 200 scenario="skip" storage/responses/quiz/result-next.json {"correct": false, "score": 0}
     *
     * @response 409 scenario="Already used" {"message": "Lifeline unavailable: lifeline_already_used", "error": "lifeline_already_used"}
     * @response 409 scenario="Question expired" {"message":"Lifeline unavailable: question_expired", "error": "question_expired"}
     * @response 409 scenario="No active quiz" {"message":"Lifeline unavailable: no_active_quiz", "error": "no_active_quiz"}
     */
    public function lifeline(Lifeline $lifeline, #[CurrentUser] User $user): JsonResponse
    {
        return $this->withQuizLock($user, function () use ($lifeline, $user) {
            $quizSession = $this->quizSession($user);

            return response()->json(match ($lifeline) {
                Lifeline::FiftyFifty => ['hidden_option_ids' => $quizSession->useFiftyFifty()],
                Lifeline::ExtraTime => ['remaining_seconds' => $quizSession->useExtraTime()],
                Lifeline::Skip => $this->skipResponse($quizSession, $user),
            });
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function skipResponse(QuizSession $quizSession, User $user): array
    {
        $result = $quizSession->skip();

        $this->dispatchIfFinished($result, $quizSession, $user);

        return $this->resultResponse($result, $quizSession);
    }

    private function dispatchIfFinished(AnswerResult $result, QuizSession $quizSession, User $user): void
    {
        if ($result->finished) {
            $quizSession->dispatchFinishedEvent($user);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resultResponse(AnswerResult $result, QuizSession $quizSession): array
    {
        return [
            'correct' => $result->correct,
            'correct_country_id' => $result->correctCountryId,
            'score' => $result->score,
            'finished' => $result->finished,
            'outcome' => $result->outcome?->value,
            'next_question' => $result->nextQuestion ? $this->presenter->present($result->nextQuestion) : null,
            // null when finished — "time remaining" is meaningless once the
            // game is over. question_number below is NOT nulled the same way —
            // "which question you were on" stays a meaningful fact even after
            // losing.
            'remaining_seconds' => $result->finished ? null : $quizSession->remainingSeconds(),
            'question_number' => $quizSession->questionNumber(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stateResponse(QuizSession $quizSession, GeneratedQuestion $question): array
    {
        return [
            'question' => $this->presenter->present($question),
            'question_number' => $quizSession->questionNumber(),
            'total_questions' => $quizSession->totalQuestions(),
            'score' => $quizSession->score(),
            'remaining_seconds' => $quizSession->remainingSeconds(),
            'used_lifelines' => $quizSession->usedLifelines(),
            'hidden_option_ids' => $quizSession->hiddenOptionIds(),
        ];
    }

    private function quizSession(User $user): QuizSession
    {
        return app()->make(QuizSession::class, [
            'store' => new CacheQuizStateStore($user->id),
        ]);
    }

    private function withQuizLock(User $user, Closure $callback): JsonResponse
    {
        $response = Cache::lock("quiz:lock:user:{$user->id}", 10)->get($callback);

        return $response ?: response()->json(['message' => 'Another quiz request is in progress.'], 409);
    }
}
