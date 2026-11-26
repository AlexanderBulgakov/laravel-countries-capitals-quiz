<?php

namespace App\Services\Quiz\State;

class SessionQuizStateStore implements QuizStateStore
{
    public function get(): ?array
    {
        return session('quiz');
    }

    public function put(array $state): void
    {
        session(['quiz' => $state]);
    }
}
