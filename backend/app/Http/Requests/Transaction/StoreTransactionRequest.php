<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['expense', 'income'])],
            'amount_cents' => ['required', 'integer', 'min:1', 'max:9999999999'],
            'category_id' => ['required', 'uuid'],
            'occurred_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:200'],
            'allow_duplicate' => ['sometimes', 'boolean'],
            'acknowledge_limit' => ['sometimes', 'boolean'],
            'defer_overage' => ['sometimes', 'boolean'],
        ];
    }
}
