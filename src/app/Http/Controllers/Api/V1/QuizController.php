<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\QuizMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StartQuizRequest;
use App\Services\Quiz\GeneratedQuestion;
use App\Services\Quiz\GuestQuizSession;
use App\Services\Quiz\QuestionPresenter;
use App\Services\Quiz\State\CacheQuizStateStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    public function __construct(private QuestionPresenter $presenter) {}

    public function store(StartQuizRequest $request): JsonResponse
    {
        $quizSession = $this->quizSession($request);

        if ($quizSession->isInProgress()) {
            return response()->json(['message' => 'A quiz is already in progress.'], 409);
        }

        $question = $quizSession->start($request->enum('mode', QuizMode::class));

        return response()->json($this->stateResponse($quizSession, $question), 201);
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
}
