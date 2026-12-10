<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class SchedulerOverlapTest extends TestCase
{
    public function test_scheduled_commands_skip_when_the_previous_run_holds_the_mutex(): void
    {
        $events = app(Schedule::class)->events();
        $this->assertSame('vitals:heartbeat', $events[0]->description);
        $commands = array_filter($events, fn ($event) => $event->command !== null);
        $this->assertCount(9, $commands);

        foreach ($commands as $event) {
            $this->assertTrue($event->withoutOverlapping);
            $this->assertTrue($event->mutex->create($event));
            try {
                $this->assertFalse($event->filtersPass($this->app));
            } finally {
                $event->mutex->forget($event);
            }
            $this->assertTrue($event->filtersPass($this->app));
        }

        $vt = array_values(array_filter($commands, fn ($event) => str_contains($event->command, 'malware:fetch-vt')))[0];
        $this->assertTrue($vt->runInBackground);
    }
}
