<?php

namespace App\Services;

final class BudgetStatus
{
    /**
     * @return array{
     *     percent: int,
     *     status: string,
     *     remaining_cents: int,
     *     available_cents: int,
     *     max_hit: bool,
     *     overage_cents: int
     * }
     */
    public static function compute(int $limitCents, int $carryInCents, int $spentCents): array
    {
        $available = $limitCents + $carryInCents;
        $remaining = $available - $spentCents;

        if ($available === 0) {
            $percent = 0;
            $status = $spentCents > 0 ? 'over' : 'ok';
        } else {
            $percent = (int) round(($spentCents * 100) / $available);
            $status = match (true) {
                $percent < 80 => 'ok',
                $percent <= 100 => 'warning',
                default => 'over',
            };
        }

        return [
            'available_cents' => $available,
            'remaining_cents' => $remaining,
            'percent' => $percent,
            'status' => $status,
            'max_hit' => self::maxHit($available, $spentCents),
            'overage_cents' => self::overageCents($available, $spentCents),
        ];
    }

    public static function maxHit(int $availableCents, int $spentCents): bool
    {
        if ($availableCents <= 0 && $spentCents <= 0) {
            return false;
        }

        return $spentCents >= $availableCents;
    }

    public static function overageCents(int $availableCents, int $spentCents): int
    {
        return max(0, $spentCents - max(0, $availableCents));
    }
}
