<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreTokenRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:255'],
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
            'email' => [
                'description' => 'Email the user registered with.',
                'example' => 'test@example.com',
            ],
            'password' => [
                'description' => 'Account password.',
                'example' => 'secret-password',
            ],
            'device_name' => [
                'description' => 'A label for the token, e.g. the device it is used on. '
                    .'Helps the user tell their tokens apart.',
                'example' => 'iPhone 15',
            ],
        ];
    }
}
