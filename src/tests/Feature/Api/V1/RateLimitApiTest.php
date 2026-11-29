<?php

use App\Models\Capital;
use App\Models\Country;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->token = $this->user->createToken('test')->plainTextToken;

    Country::factory()
        ->count(20)
        ->has(Capital::factory())
        ->create();
});

function tokenCredentials(string $email): array
{
    return ['email' => $email, 'password' => 'wrong-password', 'device_name' => 'test'];
}

it('returns 429 after 5 token requests per minute', function () {
    foreach (range(1, 5) as $_) {
        $response = $this->postJson(route('api.v1.tokens.store'), tokenCredentials('test@test.test'));

        $response->assertStatus(422);
    }

    $response6 = $this->postJson(route('api.v1.tokens.store'), tokenCredentials('test@test.test'));

    $response6->assertTooManyRequests()
        ->assertHeader('Retry-After');
});

it('counts the token limit per email, not per ip only', function () {
    foreach (range(1, 5) as $_) {
        $response = $this->postJson(route('api.v1.tokens.store'), tokenCredentials('a@test.test'));

        $response->assertStatus(422);
    }

    $this->postJson(route('api.v1.tokens.store'), tokenCredentials('a@test.test'))->assertTooManyRequests();

    $this->postJson(route('api.v1.tokens.store'), tokenCredentials('b@test.test'))->assertStatus(422);
});

it('returns 429 after 60 quiz requests per minute', function () {
    $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ])->assertCreated();

    foreach (range(1, 59) as $_) {
        $this->withToken($this->token)
            ->getJson(route('api.v1.quiz.show'))
            ->assertOk();
    }

    $this->withToken($this->token)
        ->getJson(route('api.v1.quiz.show'))
        ->assertTooManyRequests();
});

it('keeps a separate quiz limit for each user', function () {
    $user2 = User::factory()->create();
    $token2 = $user2->createToken('test2')->plainTextToken;

    $this->withToken($this->token)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ])->assertCreated();

    foreach (range(1, 59) as $_) {
        $this->withToken($this->token)
            ->getJson(route('api.v1.quiz.show'))
            ->assertOk();
    }

    $this->withToken($this->token)
        ->getJson(route('api.v1.quiz.show'))
        ->assertTooManyRequests();

    Auth::forgetGuards();

    $this->withToken($token2)
        ->postJson(route('api.v1.quiz.store'), [
            'mode' => 'country-capitals',
        ])->assertCreated();

    $this->withToken($token2)
        ->getJson(route('api.v1.quiz.show'))
        ->assertOk();
});

it('applies the general limit to public endpoints', function () {
    $this->getJson(route('api.v1.countries.index'))
        ->assertOk()
        ->assertHeader('X-RateLimit-Limit', 120);
});
