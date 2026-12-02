<?php

namespace App\Http\Requests\Budget;

use Illuminate\Foundation\Http\FormRequest;

class UpsertBudgetRequest extends FormRequest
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
            'limit_cents' => ['required', 'integer', 'min:0'],
            'rollover' => ['sometimes', 'boolean'],
        ];
    }
}
