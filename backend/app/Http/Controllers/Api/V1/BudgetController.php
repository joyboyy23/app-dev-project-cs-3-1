<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Budget\UpsertBudgetRequest;
use App\Models\Budget;
use App\Models\Category;
use App\Services\BudgetReporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BudgetController extends Controller
{
    public function __construct(private BudgetReporter $budgets) {}

    public function index(Request $request): JsonResponse
    {
        $month = $this->parseMonth($request);
        $items = $this->budgets->forMonth($request->user(), $month);

        return response()->json(['items' => $items]);
    }

    public function upsert(UpsertBudgetRequest $request, string $categoryId): JsonResponse
    {
        $month = $this->parseMonth($request);
        $monthDate = $month.'-01';
        $user = $request->user();

        $category = Category::query()
            ->forUser($user)
            ->whereKey($categoryId)
            ->firstOrFail();

        if ($category->type !== 'expense') {
            throw ValidationException::withMessages([
                'category_id' => ['Only expense categories can have budgets.'],
            ]);
        }

        $budget = Budget::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'category_id' => $category->id,
                'month' => $monthDate,
            ],
            [
                'limit_cents' => (int) $request->validated('limit_cents'),
                'rollover' => $request->boolean('rollover', false),
            ],
        );

        return response()->json([
            'category_id' => $budget->category_id,
            'month' => $month,
            'limit_cents' => (int) $budget->limit_cents,
            'rollover' => (bool) $budget->rollover,
        ]);
    }

    public function destroy(Request $request, string $categoryId): JsonResponse
    {
        $month = $this->parseMonth($request);
        $monthDate = $month.'-01';
        $user = $request->user();

        Category::query()
            ->forUser($user)
            ->whereKey($categoryId)
            ->firstOrFail();

        Budget::query()
            ->forUser($user)
            ->where('category_id', $categoryId)
            ->whereDate('month', $monthDate)
            ->delete();

        return response()->json(['message' => 'Budget removed.']);
    }

    private function parseMonth(Request $request): string
    {
        $month = $request->input('month', now('Asia/Manila')->format('Y-m'));

        if (! preg_match('/^\d{4}-\d{2}$/', (string) $month)) {
            throw ValidationException::withMessages([
                'month' => ['Month must be in YYYY-MM format.'],
            ]);
        }

        return (string) $month;
    }
}
