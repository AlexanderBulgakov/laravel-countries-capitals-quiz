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
use App\Services\Quiz\GuestQuizSession;
use App\Services\Quiz\QuestionPresenter;
use App\Services\Quiz\State\CacheQuizStateStore;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class QuizController extends Controller
{
    public function __construct(private QuestionPresenter $presenter) {}

    public function store(StartQuizRequest $request): JsonResponse
    {
        return $this->withQuizLock($request, function () use ($request) {
            $quizSession = $this->quizSession($request);

            if ($quizSession->isInProgress()) {
                return response()->json(['message' => 'A quiz is already in progress.'], 409);
            }

            $question = $quizSession->start($request->enum('mode', QuizMode::class));

            return response()->json($this->stateResponse($quizSession, $question), 201);
        });
    }

    public function show(Request $request): JsonResponse
    {
        $quizSession = $this->quizSession($request);
        $question = $quizSession->current();

        if (is_null($question)) {
            return response()->json(['message' => 'No quiz in progress.'], 404);
        }

        return response()->json($this->stateResponse($quizSession, $question));
    }

    public function answer(SubmitAnswerRequest $request): JsonResponse
    {
        return $this->withQuizLock($request, function () use ($request) {
            $quizSession = $this->quizSession($request);

            if (is_null($quizSession->current())) {
                return response()->json(['message' => 'No quiz in progress.'], 409);
            }

            $optionId = $request->filled('option_id') ? $request->integer('option_id') : null;
            $result = $quizSession->submitAnswer($optionId);

            $this->dispatchIfFinished($result, $quizSession, $request->user());

            return response()->json($this->resultResponse($result, $quizSession));
        });
    }

    public function lifeline(Request $request, Lifeline $lifeline): JsonResponse
    {
        return $this->withQuizLock($request, function () use ($request, $lifeline) {
            $quizSession = $this->quizSession($request);

            return response()->json(match ($lifeline) {
                Lifeline::FiftyFifty => ['hidden_option_ids' => $quizSession->useFiftyFifty()],
                Lifeline::ExtraTime => ['remaining_seconds' => $quizSession->useExtraTime()],
                Lifeline::Skip => $this->skipResponse($quizSession, $request->user()),
            });
        });
    }

    private function skipResponse(GuestQuizSession $quizSession, User $user): array
    {
        $result = $quizSession->skip();

        $this->dispatchIfFinished($result, $quizSession, $user);

        return $this->resultResponse($result, $quizSession);
    }

    private function dispatchIfFinished(AnswerResult $result, GuestQuizSession $quizSession, User $user): void
    {
        if ($result->finished) {
            $quizSession->dispatchFinishedEvent($user);
        }
    }

    private function resultResponse(AnswerResult $result, GuestQuizSession $quizSession): array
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

    private function stateResponse(GuestQuizSession $quizSession, GeneratedQuestion $question): array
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

    private function quizSession(Request $request): GuestQuizSession
    {
        return app()->make(GuestQuizSession::class, [
            'store' => new CacheQuizStateStore($request->user()->id),
        ]);
    }

    private function withQuizLock(Request $request, Closure $callback): JsonResponse
    {
        $response = Cache::lock("quiz:lock:user:{$request->user()->id}", 10)->get($callback);

        return $response ?: response()->json(['message' => 'Another quiz request is in progress.'], 409);
    }
}
