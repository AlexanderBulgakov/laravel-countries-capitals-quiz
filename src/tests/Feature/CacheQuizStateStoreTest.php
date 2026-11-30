<?php

use App\Services\Quiz\State\CacheQuizStateStore;

it('returns null when nothing is stored', function () {
    $userId = 1;
    $store = new CacheQuizStateStore($userId);

    expect($store->get())->toBeNull();
});

it('persists state across instances', function () {
    $userId = 1;
    $state = ['test' => 1];

    (new CacheQuizStateStore($userId))->put($state);

    $store = new CacheQuizStateStore($userId);

    expect($store->get())->toBe($state);
});

it('isolates state between users', function () {
    $userId1 = 1;
    $userId2 = 2;
    $state = ['test' => 1];

    (new CacheQuizStateStore($userId1))->put($state);

    $store1 = new CacheQuizStateStore($userId1);
    $store2 = new CacheQuizStateStore($userId2);

    expect($store1->get())->toBe($state);
    expect($store2->get())->toBeNull();
});

it('returns the latest put state from the same instance', function () {
    $userId = 1;
    $state1 = ['test' => 1];
    $state2 = ['test' => 2];

    $store = new CacheQuizStateStore($userId);

    expect($store->get())->toBeNull();

    $store->put($state1);
    $result1 = $store->get();

    expect($result1)->toBe($state1);

    $store->put($state2);
    $result2 = $store->get();

    expect($result2)->toBe($state2);
});

it('expires state after the TTL', function () {
    $userId = 1;
    $state = ['test' => 1];

    (new CacheQuizStateStore($userId))->put($state);

    $this->travel(CacheQuizStateStore::TTL_MINUTES - 1)->minutes();

    expect((new CacheQuizStateStore($userId))->get())->toBe($state);

    // travel() is relative: (TTL - 1) + 2 = TTL + 1 minutes after put()
    $this->travel(2)->minutes();

    expect((new CacheQuizStateStore($userId))->get())->toBeNull();
});
