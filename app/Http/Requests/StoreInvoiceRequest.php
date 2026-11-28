<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize incoming fields before validation.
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
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'contact_id' => ['required', 'integer', 'exists:contacts,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
            'due_date' => ['required', 'date', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:5000'],
            'status' => ['required', 'string', Rule::in(Invoice::STATUSES)],
        ];
    }
}
