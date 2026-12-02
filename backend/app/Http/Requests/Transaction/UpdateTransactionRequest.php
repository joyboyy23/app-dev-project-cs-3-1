<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTransactionRequest extends FormRequest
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
            'type' => ['sometimes', Rule::in(['expense', 'income'])],
            'amount_cents' => ['sometimes', 'integer', 'min:1', 'max:9999999999'],
            'category_id' => ['sometimes', 'uuid'],
            'occurred_on' => ['sometimes', 'date'],
            'note' => ['nullable', 'string', 'max:200'],
            'acknowledge_limit' => ['sometimes', 'boolean'],
            'defer_overage' => ['sometimes', 'boolean'],
        ];
    }
}
