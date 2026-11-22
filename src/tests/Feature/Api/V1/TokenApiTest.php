<?php

use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create([
        'name' => 'test123',
        'email' => 'test123@test.test',
        'password' => 'test123',
    ]);
});

it('issues a token that authenticates /me', function () {
    $response = $this->postJson(route('api.v1.tokens.store'), [
        'email' => 'test123@test.test',
        'password' => 'test123',
        'device_name' => 'test',
    ]);

    $response->assertStatus(201)
        ->assertJsonStructure(['token']);

    $token = $response->json('token');

    $responseMe = $this->withToken($token)
        ->getJson(route('api.v1.user.me'));

    $responseMe->assertOk()
        ->assertExactJson([
            'data' => [
                'id' => $this->user->id,
                'name' => 'test123',
                'email' => 'test123@test.test',
            ],
        ]);
});

it('rejects invalid credentials with the same error', function (string $email, string $password) {
    $response = $this->postJson(route('api.v1.tokens.store'), [
        'email' => $email,
        'password' => $password,
        'device_name' => 'test',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['email' => __('auth.failed')]);
})->with([
    'wrong password' => ['test123@test.test', 'password'],
    'wrong email' => ['email@test.test', 'test123'],
]);

it('requires device_name', function () {
    $response = $this->postJson(route('api.v1.tokens.store'), [
        'email' => 'test123@test.test',
        'password' => 'test123',
        'device_name' => '',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors('device_name');
});

it('revokes only the current token', function () {
    $responsePhone = $this->postJson(route('api.v1.tokens.store'), [
        'email' => 'test123@test.test',
        'password' => 'test123',
        'device_name' => 'Phone',
    ]);

    $responseTablet = $this->postJson(route('api.v1.tokens.store'), [
        'email' => 'test123@test.test',
        'password' => 'test123',
        'device_name' => 'Tablet',
    ]);

    $tokenPhone = $responsePhone->json('token');
    $tokenTablet = $responseTablet->json('token');

    $responseMePhone = $this->withToken($tokenPhone)
        ->getJson(route('api.v1.user.me'));
    $responseMePhone->assertOk();

    $responseMePhoneDelete = $this->withToken($tokenPhone)
        ->deleteJson(route('api.v1.tokens.destroy'));
    $responseMePhoneDelete->assertStatus(204);

    $this->app['auth']->forgetGuards();

    $responseMePhone2 = $this->withToken($tokenPhone)
        ->getJson(route('api.v1.user.me'));
    $responseMePhone2->assertStatus(401);

    $responseMeTablet = $this->withToken($tokenTablet)
        ->getJson(route('api.v1.user.me'));
    $responseMeTablet->assertOk();
});

it('rejects /me without a token', function () {
    $response = $this->getJson(route('api.v1.user.me'));
    $response->assertStatus(401);
});
