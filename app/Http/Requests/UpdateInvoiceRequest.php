<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInvoiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize only the fields present in the request payload before validation.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['due_date', 'description'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }

        if ($this->has('status') && is_string($this->input('status'))) {
            $normalized['status'] = mb_strtolower(trim($this->input('status')));
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     * PUT requires all invoice fields; PATCH supports partial updates via sometimes|required.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $isPatch = $this->isMethod('PATCH');
        $presence = $isPatch ? ['sometimes', 'required'] : ['required'];

        return [
            'contact_id' => [...$presence, 'integer', 'exists:contacts,id'],
            'amount' => [...$presence, 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
            'due_date' => [...$presence, 'date', 'date_format:Y-m-d'],
            'description' => [...$presence, 'string', 'max:5000'],
            'status' => [...$presence, 'string', Rule::in(Invoice::STATUSES)],
        ];
    }
}
