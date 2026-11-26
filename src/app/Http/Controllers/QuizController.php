<?php

namespace App\Http\Controllers;

use App\Enums\Lifeline;
use App\Enums\QuizMode;
use App\Enums\QuizOutcome;
use App\Services\Quiz\AnswerResult;
use App\Services\Quiz\GuestQuizSession;
use App\Services\Quiz\QuestionPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    public function __construct(private QuestionPresenter $presenter) {}

    public function landing()
    {
        return view('quiz.landing', [
            'modes' => QuizMode::cases(),
        ]);
    }

    public function start(QuizMode $mode, GuestQuizSession $quizSession)
    {
        $current = $quizSession->current();
        // Checks mode too, not just presence — otherwise switching modes
        // mid-session would wrongly resume the previous mode's question.
        $resuming = $current && $current->mode === $mode;
        $question = $resuming ? $current : $quizSession->start($mode);

        return view('quiz.play', [
            ...$this->presenter->present($question),
            'remainingSeconds' => $quizSession->remainingSeconds(),
            // Loader compensates for REVEAL_DELAY_SECONDS (see GuestQuizSession)
            // only on the very first reveal — on resume that delay has already
            // played out before the page reload.
            'showLoader' => ! $resuming,
            'score' => $quizSession->score(),
            'questionNumber' => $quizSession->questionNumber(),
            'totalQuestions' => $quizSession->totalQuestions(),
            'usedLifelines' => $quizSession->usedLifelines(),
            'hiddenOptionIds' => $quizSession->hiddenOptionIds(),
        ]);
    }

    public function answer(Request $request, GuestQuizSession $quizSession)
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

    private function resultResponse(AnswerResult $result, GuestQuizSession $quizSession): JsonResponse
    {
        if ($result->finished && auth()->check()) {
            $quizSession->dispatchFinishedEvent(auth()->user());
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

    public function results(GuestQuizSession $quizSession)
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
            'money' => $lastResult['money'] ?? 0,
        ]);
    }

    public function lifeline(Lifeline $lifeline, GuestQuizSession $quizSession)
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
