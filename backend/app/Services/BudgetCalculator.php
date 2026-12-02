<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BudgetCalculator
{
    /**
     * Compute budget metrics for a category in month M (YYYY-MM).
     *
     * @return array{
     *     limit_cents: int|null,
     *     rollover: bool,
     *     carry_in_cents: int,
     *     available_cents: int|null,
     *     spent_cents: int,
     *     remaining_cents: int|null,
     *     percent: int|null,
     *     status: string|null
     * }
     */
    public function forCategoryMonth(string $userId, string $categoryId, string $month): array
    {
        $target = Carbon::createFromFormat('Y-m', $month, 'Asia/Manila')->startOfMonth();
        $windowStart = $target->copy()->subMonths(23)->startOfMonth();

        $budgetRows = Budget::query()
            ->forUser($userId)
            ->where('category_id', $categoryId)
            ->whereDate('month', '<=', $target->toDateString())
            ->orderBy('month')
            ->get();

        $spentAtTarget = $this->spentForMonth($userId, $categoryId, $target);

        if ($budgetRows->isEmpty()) {
            return [
                'limit_cents' => null,
                'rollover' => false,
                'carry_in_cents' => 0,
                'available_cents' => null,
                'spent_cents' => $spentAtTarget,
                'remaining_cents' => null,
                'percent' => null,
                'status' => null,
            ];
        }

        $firstBudgetMonth = Carbon::parse($budgetRows->first()->month, 'Asia/Manila')->startOfMonth();
        $computeStart = $firstBudgetMonth->greaterThan($windowStart)
            ? $firstBudgetMonth->copy()
            : $windowStart->copy();

        $spends = $this->monthlySpends(
            $userId,
            $categoryId,
            $computeStart->toDateString(),
            $target->copy()->endOfMonth()->toDateString(),
        );

        $carryIn = 0;
        $available = 0;
        $spent = 0;
        $limit = null;
        $rollover = false;
        $previousAvailable = 0;
        $previousSpent = 0;
        $isFirst = true;
        $cursor = $computeStart->copy();

        while ($cursor->lte($target)) {
            $resolved = $this->resolveFromRows($budgetRows, $cursor);
            $limit = $resolved['limit_cents'];
            $rollover = $resolved['rollover'];
            $monthKey = $cursor->format('Y-m');
            $spent = (int) ($spends[$monthKey] ?? 0);

            if ($isFirst) {
                $carryIn = 0;
                $isFirst = false;
            } else {
                $carryIn = $rollover ? max(0, $previousAvailable - $previousSpent) : 0;
            }

            $available = $limit === null ? 0 : $limit + $carryIn;
            $previousAvailable = $available;
            $previousSpent = $spent;
            $cursor->addMonth();
        }

        if ($limit === null) {
            return [
                'limit_cents' => null,
                'rollover' => false,
                'carry_in_cents' => 0,
                'available_cents' => null,
                'spent_cents' => $spent,
                'remaining_cents' => null,
                'percent' => null,
                'status' => null,
            ];
        }

        $metrics = BudgetStatus::compute($limit, $carryIn, $spent);

        return [
            'limit_cents' => $limit,
            'rollover' => $rollover,
            'carry_in_cents' => $carryIn,
            'available_cents' => $metrics['available_cents'],
            'spent_cents' => $spent,
            'remaining_cents' => $metrics['remaining_cents'],
            'percent' => $metrics['percent'],
            'status' => $metrics['status'],
        ];
    }

    /**
     * @param  Collection<int, Budget>  $rows
     * @return array{limit_cents: int|null, rollover: bool}
     */
    private function resolveFromRows(Collection $rows, Carbon $month): array
    {
        $monthDate = $month->toDateString();

        $exact = $rows->first(
            fn (Budget $b) => Carbon::parse($b->month)->toDateString() === $monthDate
        );

        if ($exact) {
            return [
                'limit_cents' => (int) $exact->limit_cents,
                'rollover' => (bool) $exact->rollover,
            ];
        }

        $fallback = $rows
            ->filter(fn (Budget $b) => Carbon::parse($b->month)->lt($month))
            ->last();

        if ($fallback) {
            return [
                'limit_cents' => (int) $fallback->limit_cents,
                'rollover' => (bool) $fallback->rollover,
            ];
        }

        return ['limit_cents' => null, 'rollover' => false];
    }

    /**
     * @return array<string, int> keyed by YYYY-MM
     */
    private function monthlySpends(string $userId, string $categoryId, string $from, string $to): array
    {
        return Transaction::query()
            ->forUser($userId)
            ->where('category_id', $categoryId)
            ->where('type', 'expense')
            ->whereBetween('occurred_on', [$from, $to])
            ->selectRaw("to_char(date_trunc('month', occurred_on), 'YYYY-MM') as month_key")
            ->selectRaw('SUM(amount_cents) as spent')
            ->groupByRaw("date_trunc('month', occurred_on)")
            ->pluck('spent', 'month_key')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    private function spentForMonth(string $userId, string $categoryId, Carbon $month): int
    {
        return (int) Transaction::query()
            ->forUser($userId)
            ->where('category_id', $categoryId)
            ->where('type', 'expense')
            ->whereBetween('occurred_on', [
                $month->toDateString(),
                $month->copy()->endOfMonth()->toDateString(),
            ])
            ->sum('amount_cents');
    }
}
