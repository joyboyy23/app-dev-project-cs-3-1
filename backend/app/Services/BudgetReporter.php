<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;

class BudgetReporter
{
    public function __construct(private BudgetCalculator $calculator) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function forMonth(User $user, string $month): array
    {
        $monthDate = $month.'-01';
        $prevStart = Carbon::parse($monthDate, 'Asia/Manila')->subMonth()->startOfMonth()->toDateString();
        $prevEnd = Carbon::parse($monthDate, 'Asia/Manila')->subMonth()->endOfMonth()->toDateString();

        $categories = Category::query()
            ->forUser($user)
            ->active()
            ->where('type', 'expense')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $lastMonthSpent = Transaction::query()
            ->forUser($user)
            ->where('type', 'expense')
            ->whereBetween('occurred_on', [$prevStart, $prevEnd])
            ->selectRaw('category_id, SUM(amount_cents) as spent')
            ->groupBy('category_id')
            ->pluck('spent', 'category_id');

        $rows = [];
        foreach ($categories as $category) {
            $computed = $this->calculator->forCategoryMonth($user->id, $category->id, $month);

            $rows[] = [
                'category' => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'color' => $category->color,
                    'icon' => $category->icon,
                ],
                'limit_cents' => $computed['limit_cents'],
                'base_limit_cents' => $computed['base_limit_cents'],
                'adjustment_in_cents' => $computed['adjustment_in_cents'],
                'adjustment_out_cents' => $computed['adjustment_out_cents'],
                'rollover' => $computed['rollover'],
                'carry_in_cents' => $computed['carry_in_cents'],
                'available_cents' => $computed['available_cents'],
                'spent_cents' => $computed['spent_cents'],
                'remaining_cents' => $computed['remaining_cents'],
                'percent' => $computed['percent'],
                'status' => $computed['status'],
                'max_hit' => $computed['max_hit'],
                'overage_cents' => $computed['overage_cents'],
                'last_month_spent_cents' => (int) ($lastMonthSpent[$category->id] ?? 0),
            ];
        }

        return $rows;
    }
}
