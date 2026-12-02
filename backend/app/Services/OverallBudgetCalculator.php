<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\BudgetDeferral;
use App\Models\Category;
use App\Models\OverallBudget;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class OverallBudgetCalculator
{
    /**
     * Full overall budget payload for GET /budgets/overall (and dashboard).
     *
     * @return array<string, mixed>|null Null when no resolvable overall limit exists.
     */
    public function forMonthOrNull(User|string $user, string $month): ?array
    {
        $payload = $this->forMonth($user, $month);

        return $payload['base_limit_cents'] === null ? null : $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function forMonth(User|string $user, string $month): array
    {
        $userId = $user instanceof User ? $user->id : $user;
        $target = Carbon::createFromFormat('Y-m', $month, 'Asia/Manila')->startOfMonth();
        $core = $this->coreForMonth($userId, $target);
        $currentMonth = now('Asia/Manila')->format('Y-m');
        $isCurrent = $month === $currentMonth;

        $baseLimit = $core['base_limit_cents'];
        $deferredOut = $core['deferred_out_cents'];
        $overage = $core['overage_cents'];
        $deferrable = $baseLimit === null ? 0 : max(0, $overage - $deferredOut);
        $canDefer = $isCurrent && $deferrable > 0;

        $nextPreview = null;
        if ($baseLimit !== null) {
            $next = $target->copy()->addMonth();
            $nextCore = $this->coreForMonth($userId, $next);
            if ($nextCore['base_limit_cents'] !== null) {
                $nextPreview = (int) $nextCore['available_cents'] - $deferrable;
            }
        }

        return [
            'month' => $month,
            'limit_cents' => $core['limit_cents'],
            'base_limit_cents' => $baseLimit,
            'deferred_in_cents' => $core['deferred_in_cents'],
            'available_cents' => $core['available_cents'],
            'spent_cents' => $core['spent_cents'],
            'remaining_cents' => $core['remaining_cents'],
            'percent' => $core['percent'],
            'status' => $core['status'],
            'max_hit' => $core['max_hit'],
            'overage_cents' => $overage,
            'deferred_out_cents' => $deferredOut,
            'deferrable_cents' => $deferrable,
            'can_defer' => $canDefer,
            'next_month_available_preview_cents' => $nextPreview,
            'category_limits_total_cents' => $this->categoryLimitsTotal($userId, $month),
            'deferrals_in' => $core['deferrals_in'],
            'deferrals_out' => $core['deferrals_out'],
        ];
    }

    /**
     * @return array{attention_count: int, overall_max_hit: bool, category_ids_max_hit: list<string>}
     */
    public function summary(User $user, string $month, BudgetReporter $reporter): array
    {
        $overall = $this->forMonth($user, $month);
        $categoryIds = [];

        foreach ($reporter->forMonth($user, $month) as $row) {
            if (($row['max_hit'] ?? false) === true) {
                $categoryIds[] = $row['category']['id'];
            }
        }

        $overallHit = (bool) ($overall['max_hit'] ?? false);

        return [
            'attention_count' => count($categoryIds) + ($overallHit ? 1 : 0),
            'overall_max_hit' => $overallHit,
            'category_ids_max_hit' => $categoryIds,
        ];
    }

    /**
     * @return array{percent: int, status: string, remaining_cents: int, max_hit: bool, overage_cents: int}
     */
    public function computeMetrics(int $availableCents, int $spentCents): array
    {
        $remaining = $availableCents - $spentCents;
        $overage = max(0, $spentCents - max(0, $availableCents));

        if ($availableCents <= 0) {
            $percent = 100;
            if ($spentCents > $availableCents) {
                $status = 'over';
            } elseif ($spentCents === $availableCents) {
                $status = 'reached';
            } else {
                $status = 'ok';
            }
            $maxHit = $spentCents >= $availableCents;
        } else {
            $percent = (int) round(($spentCents * 100) / $availableCents);
            if ($spentCents > $availableCents) {
                $status = 'over';
            } elseif ($spentCents === $availableCents) {
                $status = 'reached';
            } elseif ($percent >= 80) {
                $status = 'warning';
            } else {
                $status = 'ok';
            }
            $maxHit = in_array($status, ['reached', 'over'], true);
        }

        return [
            'percent' => $percent,
            'status' => $status,
            'remaining_cents' => $remaining,
            'max_hit' => $maxHit,
            'overage_cents' => $overage,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function coreForMonth(string $userId, Carbon $target): array
    {
        $monthDate = $target->toDateString();
        $month = $target->format('Y-m');

        $rows = OverallBudget::query()
            ->forUser($userId)
            ->whereDate('month', '<=', $monthDate)
            ->orderBy('month')
            ->get();

        $baseLimit = $this->resolveLimit($rows, $target);
        $exactRow = $rows->first(
            fn (OverallBudget $b) => Carbon::parse($b->month)->toDateString() === $monthDate
        );

        $deferredIn = (int) BudgetDeferral::query()
            ->forUser($userId)
            ->whereDate('to_month', $monthDate)
            ->sum('amount_cents');

        $deferredOut = (int) BudgetDeferral::query()
            ->forUser($userId)
            ->whereDate('from_month', $monthDate)
            ->sum('amount_cents');

        $spent = (int) Transaction::query()
            ->forUser($userId)
            ->where('type', 'expense')
            ->whereBetween('occurred_on', [
                $monthDate,
                $target->copy()->endOfMonth()->toDateString(),
            ])
            ->sum('amount_cents');

        $deferralsIn = $this->mapDeferrals(
            BudgetDeferral::query()
                ->forUser($userId)
                ->whereDate('to_month', $monthDate)
                ->orderBy('created_at')
                ->get()
        );
        $deferralsOut = $this->mapDeferrals(
            BudgetDeferral::query()
                ->forUser($userId)
                ->whereDate('from_month', $monthDate)
                ->orderBy('created_at')
                ->get()
        );

        if ($baseLimit === null) {
            return [
                'month' => $month,
                'limit_cents' => null,
                'base_limit_cents' => null,
                'deferred_in_cents' => $deferredIn,
                'available_cents' => null,
                'spent_cents' => $spent,
                'remaining_cents' => null,
                'percent' => null,
                'status' => null,
                'max_hit' => false,
                'overage_cents' => 0,
                'deferred_out_cents' => $deferredOut,
                'deferrals_in' => $deferralsIn,
                'deferrals_out' => $deferralsOut,
            ];
        }

        $available = $baseLimit - $deferredIn;
        $metrics = $this->computeMetrics($available, $spent);

        return [
            'month' => $month,
            'limit_cents' => $exactRow ? (int) $exactRow->limit_cents : $baseLimit,
            'base_limit_cents' => $baseLimit,
            'deferred_in_cents' => $deferredIn,
            'available_cents' => $available,
            'spent_cents' => $spent,
            'remaining_cents' => $metrics['remaining_cents'],
            'percent' => $metrics['percent'],
            'status' => $metrics['status'],
            'max_hit' => $metrics['max_hit'],
            'overage_cents' => $metrics['overage_cents'],
            'deferred_out_cents' => $deferredOut,
            'deferrals_in' => $deferralsIn,
            'deferrals_out' => $deferralsOut,
        ];
    }

    /**
     * @param  Collection<int, OverallBudget>  $rows
     */
    private function resolveLimit(Collection $rows, Carbon $month): ?int
    {
        $monthDate = $month->toDateString();

        $exact = $rows->first(
            fn (OverallBudget $b) => Carbon::parse($b->month)->toDateString() === $monthDate
        );

        if ($exact) {
            return (int) $exact->limit_cents;
        }

        $fallback = $rows
            ->filter(fn (OverallBudget $b) => Carbon::parse($b->month)->lt($month))
            ->last();

        return $fallback ? (int) $fallback->limit_cents : null;
    }

    /**
     * @param  Collection<int, BudgetDeferral>  $rows
     * @return list<array{id: string, amount_cents: int, from_month: string, to_month: string}>
     */
    private function mapDeferrals(Collection $rows): array
    {
        return $rows->map(fn (BudgetDeferral $d) => [
            'id' => $d->id,
            'amount_cents' => (int) $d->amount_cents,
            'from_month' => Carbon::parse($d->from_month)->format('Y-m'),
            'to_month' => Carbon::parse($d->to_month)->format('Y-m'),
        ])->all();
    }

    private function categoryLimitsTotal(string $userId, string $month): int
    {
        $target = Carbon::createFromFormat('Y-m', $month, 'Asia/Manila')->startOfMonth();
        $monthDate = $target->toDateString();

        $categories = Category::query()
            ->forUser($userId)
            ->active()
            ->where('type', 'expense')
            ->pluck('id');

        $total = 0;
        foreach ($categories as $categoryId) {
            $rows = Budget::query()
                ->forUser($userId)
                ->where('category_id', $categoryId)
                ->whereDate('month', '<=', $monthDate)
                ->orderBy('month')
                ->get();

            $exact = $rows->first(
                fn (Budget $b) => Carbon::parse($b->month)->toDateString() === $monthDate
            );
            if ($exact) {
                $total += (int) $exact->limit_cents;

                continue;
            }

            $fallback = $rows
                ->filter(fn (Budget $b) => Carbon::parse($b->month)->lt($target))
                ->last();
            if ($fallback) {
                $total += (int) $fallback->limit_cents;
            }
        }

        return $total;
    }
}
