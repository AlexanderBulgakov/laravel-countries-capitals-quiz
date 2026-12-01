<?php

namespace App\Services\Quiz\State;

use Illuminate\Support\Facades\Cache;

class CacheQuizStateStore implements QuizStateStore
{
    public const TTL_MINUTES = 60;

    /** @var array<string, mixed>|null */
    private ?array $state = null;

    private bool $loaded = false;

    public function __construct(private int $userId) {}

    private function key(): string
    {
        return "quiz:user:{$this->userId}";
    }

    public function get(): ?array
    {
        if (! $this->loaded) {
            $this->state = Cache::get($this->key());
            $this->loaded = true;
        }

        return $this->state;
    }

    public function put(array $state): void
    {
        $this->state = $state;
        $this->loaded = true;

        Cache::put($this->key(), $state, now()->addMinutes(self::TTL_MINUTES));
    }
}
