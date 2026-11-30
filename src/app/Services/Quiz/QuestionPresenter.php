<?php

namespace App\Services\Quiz;

use App\Models\Country;

class QuestionPresenter
{
    public function present(GeneratedQuestion $question): array
    {
        $countries = Country::query()
            ->with('capitals')
            ->whereIn('id', $question->optionCountryIds)
            ->get()
            ->keyBy('id');

        $target = $countries[$question->targetCountryId];

        return [
            'prompt' => $question->mode->promptLabel($target),
            'options' => collect($question->optionCountryIds)->map(fn ($id) => [
                'id' => $id,
                'label' => $question->mode->optionLabel($countries[$id]),
            ]),
        ];
    }
}
