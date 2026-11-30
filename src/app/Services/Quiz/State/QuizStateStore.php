<?php

namespace App\Services\Quiz\State;

interface QuizStateStore
{
    public function get(): ?array;

    public function put(array $state): void;
}
