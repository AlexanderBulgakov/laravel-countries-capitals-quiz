<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SubmitAnswerRequest extends FormRequest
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
            'option_id' => ['present', 'nullable', 'integer'],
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
            'option_id' => [
                'description' => 'ID of the chosen option, taken from `question.options[].id` '
                    .'(or `next_question.options[].id` after the previous answer). '
                    .'Send `null` when the timer runs out; before the deadline it counts as a wrong answer.',
                'example' => 42,
            ],
        ];
    }
}
