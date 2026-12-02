<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;

class BudgetReporter
{
    /**
     * @return list<array<string, mixed>>
     */
    public function forMonth(User $user, string $month): array
    {
        $monthDate = $month.'-01';
        $start = Carbon::parse($monthDate, 'Asia/Manila')->startOfMonth()->toDateString();
        $end = Carbon::parse($monthDate, 'Asia/Manila')->endOfMonth()->toDateString();
        $prevStart = Carbon::parse($monthDate, 'Asia/Manila')->subMonth()->startOfMonth()->toDateString();
        $prevEnd = Carbon::parse($monthDate, 'Asia/Manila')->subMonth()->endOfMonth()->toDateString();

        $categories = Category::query()
            ->forUser($user)
            ->active()
            ->where('type', 'expense')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $spentByCategory = Transaction::query()
            ->forUser($user)
            ->where('type', 'expense')
            ->whereBetween('occurred_on', [$start, $end])
            ->selectRaw('category_id, SUM(amount_cents) as spent')
            ->groupBy('category_id')
            ->pluck('spent', 'category_id');

        $lastMonthSpent = Transaction::query()
            ->forUser($user)
            ->where('type', 'expense')
            ->whereBetween('occurred_on', [$prevStart, $prevEnd])
            ->selectRaw('category_id, SUM(amount_cents) as spent')
            ->groupBy('category_id')
            ->pluck('spent', 'category_id');

        $rows = [];
        foreach ($categories as $category) {
            $resolved = $this->resolveBudget($user->id, $category->id, $monthDate);
            $limit = $resolved['limit_cents'];
            $rollover = $resolved['rollover'];
            $spent = (int) ($spentByCategory[$category->id] ?? 0);
            $carryIn = 0;
            $metrics = $limit === null
                ? [
                    'available_cents' => null,
                    'remaining_cents' => null,
                    'percent' => null,
                    'status' => null,
                ]
                : BudgetStatus::compute((int) $limit, $carryIn, $spent);

            $rows[] = [
                'category' => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'color' => $category->color,
                    'icon' => $category->icon,
                ],
                'limit_cents' => $limit,
                'rollover' => $rollover,
                'carry_in_cents' => $carryIn,
                'available_cents' => $metrics['available_cents'],
                'spent_cents' => $spent,
                'remaining_cents' => $metrics['remaining_cents'],
                'percent' => $metrics['percent'],
                'status' => $metrics['status'],
                'last_month_spent_cents' => (int) ($lastMonthSpent[$category->id] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * @return array{limit_cents: int|null, rollover: bool}
     */
    public function resolveBudget(string $userId, string $categoryId, string $monthDate): array
    {
        $exact = Budget::query()
            ->forUser($userId)
            ->where('category_id', $categoryId)
            ->whereDate('month', $monthDate)
            ->first();

        if ($exact) {
            return [
                'limit_cents' => (int) $exact->limit_cents,
                'rollover' => (bool) $exact->rollover,
            ];
        }

        $fallback = Budget::query()
            ->forUser($userId)
            ->where('category_id', $categoryId)
            ->whereDate('month', '<', $monthDate)
            ->orderByDesc('month')
            ->first();

        if ($fallback) {
            return [
                'limit_cents' => (int) $fallback->limit_cents,
                'rollover' => (bool) $fallback->rollover,
            ];
        }

        return [
            'limit_cents' => null,
            'rollover' => false,
        ];
    }
}
