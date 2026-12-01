<?php

namespace App\Services\Quiz;

use App\Models\Country;
use Illuminate\Support\Collection;

class QuestionPresenter
{
    /**
     * @return array{prompt: string, options: Collection<int, array{id: int, label: string}>}
     */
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
