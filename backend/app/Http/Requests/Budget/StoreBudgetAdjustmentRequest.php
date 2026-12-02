<?php

namespace App\Http\Requests\Budget;

use Illuminate\Foundation\Http\FormRequest;

class StoreBudgetAdjustmentRequest extends FormRequest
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
            'month' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'from_category_id' => ['required', 'uuid'],
            'to_category_id' => ['required', 'uuid', 'different:from_category_id'],
            'amount_cents' => ['required', 'integer', 'min:1'],
        ];
    }
}
