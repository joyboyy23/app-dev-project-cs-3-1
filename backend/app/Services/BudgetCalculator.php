<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\BudgetAdjustment;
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
     *     base_limit_cents: int|null,
     *     adjustment_in_cents: int,
     *     adjustment_out_cents: int,
     *     rollover: bool,
     *     carry_in_cents: int,
     *     available_cents: int|null,
     *     spent_cents: int,
     *     remaining_cents: int|null,
     *     percent: int|null,
     *     status: string|null,
     *     max_hit: bool,
     *     overage_cents: int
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

        $empty = [
            'limit_cents' => null,
            'base_limit_cents' => null,
            'adjustment_in_cents' => 0,
            'adjustment_out_cents' => 0,
            'rollover' => false,
            'carry_in_cents' => 0,
            'available_cents' => null,
            'spent_cents' => $spentAtTarget,
            'remaining_cents' => null,
            'percent' => null,
            'status' => null,
            'max_hit' => false,
            'overage_cents' => 0,
        ];

        if ($budgetRows->isEmpty()) {
            return $empty;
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

        $adjustments = $this->monthlyAdjustments(
            $userId,
            $categoryId,
            $computeStart->toDateString(),
            $target->toDateString(),
        );

        $carryIn = 0;
        $available = 0;
        $spent = 0;
        $baseLimit = null;
        $adjustmentIn = 0;
        $adjustmentOut = 0;
        $rollover = false;
        $previousAvailable = 0;
        $previousSpent = 0;
        $isFirst = true;
        $cursor = $computeStart->copy();

        while ($cursor->lte($target)) {
            $resolved = $this->resolveFromRows($budgetRows, $cursor);
            $baseLimit = $resolved['limit_cents'];
            $rollover = $resolved['rollover'];
            $monthKey = $cursor->format('Y-m');
            $spent = (int) ($spends[$monthKey] ?? 0);
            $adjustmentIn = (int) ($adjustments[$monthKey]['in'] ?? 0);
            $adjustmentOut = (int) ($adjustments[$monthKey]['out'] ?? 0);

            if ($isFirst) {
                $carryIn = 0;
                $isFirst = false;
            } else {
                $carryIn = $rollover ? max(0, $previousAvailable - $previousSpent) : 0;
            }

            $effectiveLimit = $baseLimit === null
                ? null
                : $baseLimit + $adjustmentIn - $adjustmentOut;

            $available = $effectiveLimit === null ? 0 : $effectiveLimit + $carryIn;
            $previousAvailable = $available;
            $previousSpent = $spent;
            $cursor->addMonth();
        }

        if ($baseLimit === null) {
            return [
                'limit_cents' => null,
                'base_limit_cents' => null,
                'adjustment_in_cents' => $adjustmentIn,
                'adjustment_out_cents' => $adjustmentOut,
                'rollover' => false,
                'carry_in_cents' => 0,
                'available_cents' => null,
                'spent_cents' => $spent,
                'remaining_cents' => null,
                'percent' => null,
                'status' => null,
                'max_hit' => false,
                'overage_cents' => 0,
            ];
        }

        $effectiveLimit = $baseLimit + $adjustmentIn - $adjustmentOut;
        $metrics = BudgetStatus::compute($effectiveLimit, $carryIn, $spent);

        return [
            'limit_cents' => $baseLimit,
            'base_limit_cents' => $baseLimit,
            'adjustment_in_cents' => $adjustmentIn,
            'adjustment_out_cents' => $adjustmentOut,
            'rollover' => $rollover,
            'carry_in_cents' => $carryIn,
            'available_cents' => $metrics['available_cents'],
            'spent_cents' => $spent,
            'remaining_cents' => $metrics['remaining_cents'],
            'percent' => $metrics['percent'],
            'status' => $metrics['status'],
            'max_hit' => $metrics['max_hit'],
            'overage_cents' => $metrics['overage_cents'],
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

    /**
     * Load in/out adjustments for a category across months in one grouped query pair.
     *
     * @return array<string, array{in: int, out: int}>
     */
    private function monthlyAdjustments(string $userId, string $categoryId, string $from, string $to): array
    {
        $result = [];

        $ins = BudgetAdjustment::query()
            ->forUser($userId)
            ->where('to_category_id', $categoryId)
            ->whereDate('month', '>=', $from)
            ->whereDate('month', '<=', $to)
            ->selectRaw("to_char(month, 'YYYY-MM') as month_key")
            ->selectRaw('SUM(amount_cents) as total')
            ->groupByRaw('month')
            ->pluck('total', 'month_key');

        foreach ($ins as $key => $total) {
            $result[$key]['in'] = (int) $total;
            $result[$key]['out'] = $result[$key]['out'] ?? 0;
        }

        $outs = BudgetAdjustment::query()
            ->forUser($userId)
            ->where('from_category_id', $categoryId)
            ->whereDate('month', '>=', $from)
            ->whereDate('month', '<=', $to)
            ->selectRaw("to_char(month, 'YYYY-MM') as month_key")
            ->selectRaw('SUM(amount_cents) as total')
            ->groupByRaw('month')
            ->pluck('total', 'month_key');

        foreach ($outs as $key => $total) {
            $result[$key]['out'] = (int) $total;
            $result[$key]['in'] = $result[$key]['in'] ?? 0;
        }

        return $result;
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
