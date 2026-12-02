<?php

namespace App\Support;

use App\Models\User;

class DefaultCategories
{
    /**
     * Seed default expense and income categories for a newly registered user.
     * Call inside the same DB transaction as user creation when possible.
     */
    public static function seedFor(User $user): void
    {
        $expense = [
            ['name' => 'Food', 'icon' => 'food', 'color' => '#FF5C7A'],
            ['name' => 'Transport', 'icon' => 'car', 'color' => '#A78BFA'],
            ['name' => 'Bills', 'icon' => 'receipt', 'color' => '#FFC25C'],
            ['name' => 'Shopping', 'icon' => 'bag', 'color' => '#22C1DC'],
            ['name' => 'Others', 'icon' => 'dots', 'color' => '#7DD8F0'],
        ];

        $income = [
            ['name' => 'Salary', 'icon' => 'wallet', 'color' => '#2DD4A4'],
            ['name' => 'Allowance', 'icon' => 'gift', 'color' => '#2DD4A4'],
            ['name' => 'Other income', 'icon' => 'coins', 'color' => '#2DD4A4'],
        ];

        foreach ($expense as $index => $category) {
            $user->categories()->create([
                ...$category,
                'type' => 'expense',
                'sort_order' => $index + 1,
            ]);
        }

        foreach ($income as $index => $category) {
            $user->categories()->create([
                ...$category,
                'type' => 'income',
                'sort_order' => $index + 1,
            ]);
        }
    }
}
