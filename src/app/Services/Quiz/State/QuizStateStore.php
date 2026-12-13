<?php

namespace App\Services\Quiz\State;

interface QuizStateStore
{
    /**
     * @return array<string, mixed>|null
     */
    public function get(): ?array;

    /**
     * @param  array<string, mixed>  $state
     */
    public function put(array $state): void;
}
