<?php

use App\Models\QuizAttempt;
use App\Models\User;

it('returns ranks and counts as numbers', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    QuizAttempt::factory()->completed()->count(2)->for($user1)->create();
    QuizAttempt::factory()->completed()->for($user2)->create();

    $this->getJson(route('api.v1.leaderboard.index'))
        ->assertOk()
        ->assertJsonPath('data', [
            [
                'user' => [
                    'id' => $user1->id,
                    'name' => $user1->name,
                ],
                'completed_count' => 2,
                'rank' => 1,
            ],
            [
                'user' => [
                    'id' => $user2->id,
                    'name' => $user2->name,
                ],
                'completed_count' => 1,
                'rank' => 2,
            ],
        ]);
});

it('returns null me for guests', function () {
    $user = User::factory()->create();

    QuizAttempt::factory()->completed()->count(2)->for($user)->create();

    $this->getJson(route('api.v1.leaderboard.index'))
        ->assertOk()
        ->assertJsonPath('me', null);
});

it('returns the token owner position in me', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    QuizAttempt::factory()->completed()->count(2)->for($user1)->create();
    QuizAttempt::factory()->completed()->for($user2)->create();

    $token = $user2->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson(route('api.v1.leaderboard.index'))
        ->assertOk()
        ->assertJsonPath('me', [
            'user' => [
                'id' => $user2->id,
                'name' => $user2->name,
            ],
            'completed_count' => 1,
            'rank' => 2,
        ]);
});

it('returns null me for a user outside the rankings', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    QuizAttempt::factory()->completed()->count(2)->for($user1)->create();

    $token = $user2->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson(route('api.v1.leaderboard.index'))
        ->assertOk()
        ->assertJsonPath('me', null);
});
