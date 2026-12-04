<?php

namespace App\Http\Controllers;

use App\Enums\Lifeline;
use App\Enums\QuizMode;
use App\Enums\QuizOutcome;
use App\Services\Quiz\AnswerResult;
use App\Services\Quiz\QuestionPresenter;
use App\Services\Quiz\QuizSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    public function __construct(private QuestionPresenter $presenter) {}

    public function landing(): View
    {
        return view('quiz.landing', [
            'modes' => QuizMode::cases(),
        ]);
    }

    public function start(QuizMode $mode, QuizSession $quizSession): View
    {
        $current = $quizSession->current();
        // Checks mode too, not just presence — otherwise switching modes
        // mid-session would wrongly resume the previous mode's question.
        $resuming = $current && $current->mode === $mode;
        $question = $resuming ? $current : $quizSession->start($mode);

        return view('quiz.play', [
            ...$this->presenter->present($question),
            'remainingSeconds' => $quizSession->remainingSeconds(),
            // The loader covers the 1 hidden second included in DURATION_SECONDS
            // (see QuizSession) — only on the very first reveal; on resume that
            // second has already played out before the page reload.
            'showLoader' => ! $resuming,
            'score' => $quizSession->score(),
            'questionNumber' => $quizSession->questionNumber(),
            'totalQuestions' => $quizSession->totalQuestions(),
            'usedLifelines' => $quizSession->usedLifelines(),
            'hiddenOptionIds' => $quizSession->hiddenOptionIds(),
        ]);
    }

    public function answer(Request $request, QuizSession $quizSession): JsonResponse
    {
        if (! $quizSession->current()) {
            return response()->json(['error' => 'no_active_quiz'], 409);
        }

        // filled(), not integer() directly — integer() on a missing key
        // silently returns 0 (a fake country id), while null is the specific
        // signal submitAnswer() expects for "ran out of time".
        $optionId = $request->filled('option_id') ? $request->integer('option_id') : null;

        return $this->resultResponse($quizSession->submitAnswer($optionId), $quizSession);
    }

    private function resultResponse(AnswerResult $result, QuizSession $quizSession): JsonResponse
    {
        $user = auth()->user();

        if ($result->finished && $user) {
            $quizSession->dispatchFinishedEvent($user);
        }

        return response()->json([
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
        ]);
    }

    public function results(QuizSession $quizSession): View|RedirectResponse
    {
        $lastResult = $quizSession->lastResult();

        if (! $lastResult) {
            return redirect()->route('quiz.landing');
        }

        $outcome = QuizOutcome::from($lastResult['outcome']);
        $mode = QuizMode::from($lastResult['mode']);

        return view('quiz.results', [
            'heading' => $outcome->label(),
            'score' => $lastResult['score'],
            'stoppedAtQuestion' => $lastResult['stopped_at_question'],
            'mode' => $mode,
            'money' => $lastResult['money'],
        ]);
    }

    public function lifeline(Lifeline $lifeline, QuizSession $quizSession): JsonResponse
    {
        return match ($lifeline) {
            Lifeline::FiftyFifty => response()->json([
                'hidden_option_ids' => $quizSession->useFiftyFifty(),
            ]),
            Lifeline::ExtraTime => response()->json([
                'remaining_seconds' => $quizSession->useExtraTime(),
            ]),
            Lifeline::Skip => $this->resultResponse($quizSession->skip(), $quizSession),
        };
    }
}
