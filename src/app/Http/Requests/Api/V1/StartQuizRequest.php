<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\QuizMode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartQuizRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(QuizMode::class)],
        ];
    }

    /**
     * Body parameter docs for Scribe.
     *
     * @return array<string, array{description: string, example: mixed}>
     */
    public function bodyParameters(): array
    {
        return [
            'mode' => [
                'description' => 'Quiz mode: `country-capitals` — guess the capital of a country, '
                    .'`capital-countries` — guess the country by its capital.',
                'example' => 'country-capitals',
            ],
        ];
    }
}
