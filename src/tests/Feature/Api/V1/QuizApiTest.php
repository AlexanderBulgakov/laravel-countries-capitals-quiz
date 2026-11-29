<?php

use App\Enums\Lifeline;
use App\Enums\QuizOutcome;
use App\Events\QuizAttemptFinished;
use App\Models\Capital;
use App\Models\Country;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->token = $this->user->createToken('test')->plainTextToken;

    Country::factory()
        ->count(20)
        ->has(Capital::factory())
        ->create();
});

function pendingQuestion(User $user): array
{
    return Cache::get("quiz:user:{$user->id}")['pending'];
}

it('starts a quiz and returns the first question state', function () {
    $this->freezeTime();

    $response = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $response->assertStatus(201)
        ->assertJsonPath('question_number', 1)
        ->assertJsonPath('total_questions', 10)
        ->assertJsonPath('score', 0)
        ->assertJsonPath('remaining_seconds', 16)
        ->assertJsonPath('used_lifelines', [])
        ->assertJsonPath('hidden_option_ids', [])
        ->assertJsonCount(4, 'question.options')
        ->assertJsonStructure([
            'question' => [
                'prompt',
                'options' => ['*' => ['id', 'label']],
            ],
            'question_number',
            'total_questions',
            'score',
            'remaining_seconds',
            'used_lifelines',
            'hidden_option_ids',
        ]);
});

it('returns 409 and keeps the current quiz when one is already in progress', function () {
    $response201 = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $cache1 = Cache::get("quiz:user:{$this->user->id}");

    $response409 = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $cache2 = Cache::get("quiz:user:{$this->user->id}");

    $response201->assertStatus(201);
    $response409->assertStatus(409)
        ->assertJsonPath('message', 'A quiz is already in progress.');
    expect($cache1)->not->toBeNull()
        ->and($cache2)->toBe($cache1);
});

it('starts a new quiz when the previous one has timed out', function () {
    $response1 = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    // DURATION_SECONDS = 16; one extra second puts us safely past the deadline
    $this->travel(17)->seconds();

    $response2 = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $response1->assertCreated();
    $response2->assertCreated();
});

it('returns 422 when mode does not exist', function () {
    $response = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'abc',
        ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['mode']);
});

it('returns the current quiz state without changing it', function () {
    $this->freezeTime();

    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $startQuestion = $responseStart->json('question');
    $startCache = Cache::get("quiz:user:{$this->user->id}");

    $this->travel(5)->seconds();

    $responseContinue = $this->withToken($this->token)
        ->getJson(route('api.v1.quiz.show'));

    $continueCache = Cache::get("quiz:user:{$this->user->id}");

    $responseStart->assertCreated();

    $responseContinue->assertOk()
        ->assertJsonPath('question', $startQuestion)
        ->assertJsonPath('remaining_seconds', 11);

    expect($startCache)->not->toBeNull()
        ->and($continueCache)->toBe($startCache);
});

it('returns 404 when no quiz has been started', function () {
    $response = $this->withToken($this->token)
        ->getJson(route('api.v1.quiz.show'));

    $response->assertNotFound()
        ->assertJsonPath('message', 'No quiz in progress.');
});

it('still returns an expired question so the client can submit the timeout', function () {
    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $this->travel(17)->seconds();

    $responseContinue = $this->withToken($this->token)
        ->getJson(route('api.v1.quiz.show'));

    $responseStart->assertCreated();

    $responseContinue->assertOk()
        ->assertJsonPath('remaining_seconds', 0);
});

it('returns 401 without token', function (string $method, string $route, array $params = []) {
    $this->json($method, route($route, $params))->assertUnauthorized();
})->with([
    'start quiz' => ['POST', 'api.v1.quiz.store'],
    'show quiz' => ['GET', 'api.v1.quiz.show'],
    'answer' => ['POST', 'api.v1.quiz.answer'],
    'lifeline' => ['POST', 'api.v1.quiz.lifeline', ['lifeline' => 'skip']],
]);

it('continues the quiz after a correct answer', function () {
    $this->freezeTime();

    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $correctId = pendingQuestion($this->user)['target_country_id'];

    Event::fake([QuizAttemptFinished::class]);

    $responseAnswer = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.answer'), [
            'option_id' => $correctId,
        ]);

    Event::assertNotDispatched(QuizAttemptFinished::class);

    $responseStart->assertCreated();
    $responseAnswer->assertOk()
        ->assertJsonPath('correct', true)
        ->assertJsonPath('correct_country_id', $correctId)
        ->assertJsonPath('score', 1)
        ->assertJsonPath('finished', false)
        ->assertJsonPath('outcome', null)
        ->assertJsonPath('remaining_seconds', 16)
        ->assertJsonPath('question_number', 2)
        ->assertJsonCount(4, 'next_question.options')
        ->assertJsonStructure(['next_question' => ['prompt', 'options' => ['*' => ['id', 'label']]]]);
});

it('finishes the quiz after a wrong answer', function () {
    $this->freezeTime();

    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $pending = pendingQuestion($this->user);
    $correctId = $pending['target_country_id'];
    $wrongId = collect($pending['option_country_ids'])->first(fn ($id) => $id !== $correctId);

    Event::fake([QuizAttemptFinished::class]);

    $responseAnswer = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.answer'), [
            'option_id' => $wrongId,
        ]);

    Event::assertDispatched(QuizAttemptFinished::class, fn (QuizAttemptFinished $event) => $event->user->is($this->user) && $event->outcome === QuizOutcome::Failed
    );

    $responseStart->assertCreated();
    $responseAnswer->assertOk()
        ->assertJsonPath('correct', false)
        ->assertJsonPath('correct_country_id', $correctId)
        ->assertJsonPath('score', 0)
        ->assertJsonPath('finished', true)
        ->assertJsonPath('outcome', 'failed')
        ->assertJsonPath('remaining_seconds', null)
        ->assertJsonPath('question_number', 1)
        ->assertJsonPath('next_question', null);
});

it('finishes with timeout when answering after the deadline, even correctly', function () {
    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $this->travel(17)->seconds();

    $correctId = pendingQuestion($this->user)['target_country_id'];

    Event::fake([QuizAttemptFinished::class]);

    $responseAnswer = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.answer'), [
            'option_id' => $correctId,
        ]);

    Event::assertDispatched(QuizAttemptFinished::class, fn (QuizAttemptFinished $event) => $event->user->is($this->user) && $event->outcome === QuizOutcome::Timeout
    );

    $responseStart->assertCreated();
    $responseAnswer->assertOk()
        ->assertJsonPath('correct', false)
        ->assertJsonPath('correct_country_id', $correctId)
        ->assertJsonPath('score', 0)
        ->assertJsonPath('finished', true)
        ->assertJsonPath('outcome', 'timeout')
        ->assertJsonPath('remaining_seconds', null)
        ->assertJsonPath('question_number', 1)
        ->assertJsonPath('next_question', null);
});

it('returns 409 when answering without a started quiz', function () {
    $responseAnswer = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.answer'), [
            'option_id' => 1,
        ]);

    $responseAnswer->assertStatus(409)
        ->assertJsonPath('message', 'No quiz in progress.');
});

it('returns 409 when answering after the quiz has finished', function () {
    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $pending = pendingQuestion($this->user);
    $correctId = $pending['target_country_id'];
    $wrongId = collect($pending['option_country_ids'])->first(fn ($id) => $id !== $correctId);

    $responseAnswer = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.answer'), [
            'option_id' => $wrongId,
        ]);

    $response409 = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.answer'), [
            'option_id' => $wrongId,
        ]);

    $responseStart->assertCreated();
    $responseAnswer->assertOk();
    $response409->assertStatus(409)
        ->assertJsonPath('message', 'No quiz in progress.');
});

it('returns 422 for an invalid option_id', function (array $args, string $errorText) {
    $responseAnswer = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.answer'), $args);

    $responseAnswer->assertStatus(422)
        ->assertJsonPath('message', $errorText);
})->with([
    'missing option_id' => [[], 'The option id field must be present.'],
    'non-integer option_id' => [['option_id' => 'abc'], 'The option id field must be an integer.'],
]);

it('fifty-fifty hides two wrong options and keeps them in the state', function () {
    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $response5050 = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', Lifeline::FiftyFifty));

    $hiddenOptionIds = $response5050->json('hidden_option_ids');
    $pending = pendingQuestion($this->user);
    $correctId = $pending['target_country_id'];

    $responseContinue = $this->withToken($this->token)
        ->getJson(route('api.v1.quiz.show'));

    $responseStart->assertCreated()
        ->assertJsonPath('hidden_option_ids', []);
    $response5050->assertOk()
        ->assertJsonCount(2, 'hidden_option_ids');
    $responseContinue->assertOk()
        ->assertJsonPath('hidden_option_ids', $hiddenOptionIds)
        ->assertJsonPath('used_lifelines', [Lifeline::FiftyFifty->value]);

    expect($hiddenOptionIds)
        ->each->toBeIn($pending['option_country_ids'])
        ->and($hiddenOptionIds)->not->toContain($correctId);
});

it('extra time adds 10 seconds to the current question', function () {
    $this->freezeTime();

    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $response10 = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', Lifeline::ExtraTime));

    $responseContinue = $this->withToken($this->token)
        ->getJson(route('api.v1.quiz.show'));

    $responseStart->assertCreated();
    $response10->assertOk()
        ->assertJsonPath('remaining_seconds', 26);
    $responseContinue->assertOk()
        ->assertJsonPath('remaining_seconds', 26)
        ->assertJsonPath('used_lifelines', [Lifeline::ExtraTime->value]);
});

it('skip moves to the next question without scoring', function () {
    $this->freezeTime();

    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    Event::fake([QuizAttemptFinished::class]);

    $responseSkip = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', Lifeline::Skip));

    Event::assertNotDispatched(QuizAttemptFinished::class);

    $responseContinue = $this->withToken($this->token)
        ->getJson(route('api.v1.quiz.show'));

    $responseStart->assertCreated()
        ->assertJsonPath('question_number', 1)
        ->assertJsonPath('score', 0)
        ->assertJsonPath('used_lifelines', []);
    $responseSkip->assertOk()
        ->assertJsonPath('question_number', 2)
        ->assertJsonPath('score', 0)
        ->assertJsonPath('finished', false)
        ->assertJsonCount(4, 'next_question.options')
        ->assertJsonStructure(['next_question' => ['prompt', 'options' => ['*' => ['id', 'label']]]]);
    $responseContinue->assertOk()
        ->assertJsonPath('question_number', 2)
        ->assertJsonPath('score', 0)
        ->assertJsonPath('used_lifelines', [Lifeline::Skip->value])
        ->assertJsonCount(4, 'question.options')
        ->assertJsonStructure(['question' => ['prompt', 'options' => ['*' => ['id', 'label']]]]);
});

it('skip on the last question completes the quiz and dispatches the event', function () {
    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    // Answer questions 1-9 correctly to reach the last one
    foreach (range(1, 9) as $questionNumber) {
        $this->withToken($this->token)
            ->postJson(route('api.v1.quiz.answer'), [
                'option_id' => pendingQuestion($this->user)['target_country_id'],
            ])
            ->assertOk()
            ->assertJsonPath('correct', true);
    }

    Event::fake([QuizAttemptFinished::class]);

    $responseSkip = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', Lifeline::Skip));

    Event::assertDispatched(QuizAttemptFinished::class, fn (QuizAttemptFinished $event) => $event->user->is($this->user)
        && $event->outcome === QuizOutcome::Completed
        && $event->score === 9
    );

    $responseStart->assertCreated();
    $responseSkip->assertOk()
        ->assertJsonPath('correct', false)
        ->assertJsonPath('score', 9)
        ->assertJsonPath('finished', true)
        ->assertJsonPath('outcome', QuizOutcome::Completed->value)
        ->assertJsonPath('next_question', null)
        ->assertJsonPath('remaining_seconds', null)
        ->assertJsonPath('question_number', 10);
});

it('returns 409 when a lifeline is used twice', function () {
    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $response5050 = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', Lifeline::FiftyFifty));

    $response5050second = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', Lifeline::FiftyFifty));

    $responseStart->assertCreated();
    $response5050->assertOk();
    $response5050second->assertStatus(409)
        ->assertJsonPath('error', 'lifeline_already_used')
        ->assertJsonStructure([
            'error',
            'message',
        ]);
});

it('returns 409 when using a lifeline after the deadline', function () {
    $this->freezeTime();

    $responseStart = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ]);

    $this->travel(17)->seconds();

    $response10 = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', Lifeline::ExtraTime));

    $responseStart->assertCreated();
    $response10->assertStatus(409)
        ->assertJsonPath('error', 'question_expired')
        ->assertJsonStructure([
            'error',
            'message',
        ]);
});

it('returns 409 when using a lifeline without a started quiz', function () {
    $responseSkip = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', Lifeline::Skip));

    $responseSkip->assertStatus(409)
        ->assertJsonPath('error', 'no_active_quiz')
        ->assertJsonStructure([
            'error',
            'message',
        ]);
});

it('returns 404 for an unknown lifeline', function () {
    $response = $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', 'abc'));

    $response->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
});

it('returns 409 on start while another quiz request holds the lock', function () {
    // Simulate a concurrent request that is still being processed
    $lock = Cache::lock("quiz:lock:user:{$this->user->id}", 10);
    $lock->get();

    $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), ['mode' => 'country-capitals'])
        ->assertStatus(409)
        ->assertJsonPath('message', 'Another quiz request is in progress.');

    $lock->release();

    $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), ['mode' => 'country-capitals'])
        ->assertCreated();
});

it('returns 409 during a quiz while another request holds the lock', function (string $routeName, array $params, array $body) {
    // Start a quiz first so answer/lifeline have something to act on
    $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), ['mode' => 'country-capitals'])
        ->assertCreated();

    // Simulate a concurrent request that is still being processed
    $lock = Cache::lock("quiz:lock:user:{$this->user->id}", 10);
    $lock->get();

    $this->withToken($this->token)
        ->postJson(route($routeName, $params), $body)
        ->assertStatus(409)
        ->assertJsonPath('message', 'Another quiz request is in progress.');

    $lock->release();
})->with([
    'answer' => ['api.v1.quiz.answer', [], ['option_id' => null]],
    'lifeline' => ['api.v1.quiz.lifeline', ['lifeline' => 'extra-time'], []],
]);

it('releases the quiz lock when a lifeline fails', function () {
    // No quiz -> LifelineUnavailable is thrown inside the lock
    $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.lifeline', Lifeline::Skip))
        ->assertStatus(409)
        ->assertJsonPath('error', 'no_active_quiz');

    // The lock must be free again, otherwise this would be 409 too
    $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), ['mode' => 'country-capitals'])
        ->assertCreated();
});
