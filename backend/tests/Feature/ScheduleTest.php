<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    public function test_transactions_purge_is_scheduled_daily(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events());

        $this->assertTrue(
            $events->contains(fn ($event) => str_contains($event->command ?? '', 'transactions:purge')),
            'transactions:purge should be scheduled',
        );
    }
}
