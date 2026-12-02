<?php

namespace App\Services;

final class BudgetStatus
{
    /**
     * @return array{percent: int, status: string, remaining_cents: int, available_cents: int}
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
        ];
    }
}
