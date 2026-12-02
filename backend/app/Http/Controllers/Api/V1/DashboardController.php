<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use App\Services\BudgetReporter;
use App\Services\OverallBudgetCalculator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    public function __construct(
        private BudgetReporter $budgets,
        private OverallBudgetCalculator $overall,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $month = $request->input('month', now('Asia/Manila')->format('Y-m'));

        if (! preg_match('/^\d{4}-\d{2}$/', (string) $month)) {
            throw ValidationException::withMessages([
                'month' => ['Month must be in YYYY-MM format.'],
            ]);
        }

        $user = $request->user();
        $start = Carbon::createFromFormat('Y-m', $month, 'Asia/Manila')->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $month, 'Asia/Manila')->endOfMonth()->toDateString();

        $isEmpty = ! Transaction::query()->forUser($user)->exists();

        $totals = Transaction::query()
            ->forUser($user)
            ->whereBetween('occurred_on', [$start, $end])
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount_cents ELSE 0 END), 0) as income_cents")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount_cents ELSE 0 END), 0) as expenses_cents")
            ->first();

        $incomeCents = (int) ($totals->income_cents ?? 0);
        $expensesCents = (int) ($totals->expenses_cents ?? 0);
        $netCents = $incomeCents - $expensesCents;
        $spentPercentOfIncome = $incomeCents === 0
            ? 0
            : (int) round(($expensesCents * 100) / $incomeCents);

        $categorySpend = Transaction::query()
            ->forUser($user)
            ->where('transactions.type', 'expense')
            ->whereBetween('occurred_on', [$start, $end])
            ->join('categories', 'categories.id', '=', 'transactions.category_id')
            ->selectRaw('categories.id as category_id, categories.name, categories.color, SUM(transactions.amount_cents) as amount_cents')
            ->groupBy('categories.id', 'categories.name', 'categories.color')
            ->orderByDesc('amount_cents')
            ->get();

        $topCategories = [];
        $top = $categorySpend->take(3);
        foreach ($top as $row) {
            $amount = (int) $row->amount_cents;
            $topCategories[] = [
                'id' => $row->category_id,
                'name' => $row->name,
                'color' => $row->color,
                'amount_cents' => $amount,
                'percent' => $expensesCents === 0 ? 0 : (int) round(($amount * 100) / $expensesCents),
            ];
        }

        if ($categorySpend->count() > 3) {
            $topSum = $top->sum(fn ($r) => (int) $r->amount_cents);
            $othersAmount = $expensesCents - $topSum;
            $topCategories[] = [
                'id' => null,
                'name' => 'Others',
                'color' => '#7DD8F0',
                'amount_cents' => $othersAmount,
                'percent' => $expensesCents === 0 ? 0 : (int) round(($othersAmount * 100) / $expensesCents),
            ];
        }

        $recent = Transaction::query()
            ->forUser($user)
            ->with('category')
            ->orderByDesc('occurred_on')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $budgetRows = collect($this->budgets->forMonth($user, (string) $month))
            ->filter(fn (array $row) => $row['percent'] !== null)
            ->sortByDesc('percent')
            ->take(3)
            ->values()
            ->all();

        return response()->json([
            'income_cents' => $incomeCents,
            'expenses_cents' => $expensesCents,
            'net_cents' => $netCents,
            'spent_percent_of_income' => $spentPercentOfIncome,
            'top_categories' => $topCategories,
            'budgets' => $budgetRows,
            'overall_budget' => $this->overall->forMonthOrNull($user, (string) $month),
            'recent' => TransactionResource::collection($recent)->resolve(),
            'is_empty' => $isEmpty,
        ]);
    }
}
