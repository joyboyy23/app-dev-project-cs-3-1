<?php

namespace Tests\Unit;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_money_math_stays_integer(): void
    {
        $expenses = 333;
        $income = 1000;
        $percent = $income === 0 ? 0 : (int) round(($expenses * 100) / $income);

        $this->assertSame(33, $percent);
        $this->assertIsInt($percent);
    }
}
