<?php

namespace App\Http\Requests;

use App\Services\PublicImageStorageService;
use Illuminate\Foundation\Http\FormRequest;

class StoreContactRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize incoming string fields before validation.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['name', 'phone', 'company'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }

        if ($this->has('email') && is_string($this->input('email'))) {
            $normalized['email'] = mb_strtolower(trim($this->input('email')));
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+\-\s().]+$/'],
            'company' => ['required', 'string', 'max:180'],
            'profile_image' => PublicImageStorageService::validationRules(false),
        ];
    }

    /**
     * Return only the contact database attributes from validated input.
     *
     * @return array<string, string>
     */
    public function contactAttributes(): array
    {
        /** @var array<string, string> $attributes */
        $attributes = $this->safe()->only(['name', 'email', 'phone', 'company']);

        return $attributes;
    }

    /**
     * Custom validation error messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'The phone field may only contain digits, spaces, and standard telephone symbols (+, -, (, ), .).',
        ];
    }
}
