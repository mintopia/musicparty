<?php

use App\Enums\ScheduleFrequency;
use App\Models\AiReview;
use App\Mods\ModScheduler;
use App\Services\Dashboard\SystemHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();
Schedule::command('queue:prune-failed --hours=168')->daily()->onOneServer();
Schedule::command('artwork:prune')->daily()->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
Schedule::command('model:prune', ['--model' => [AiReview::class]])->daily()->onOneServer();
Schedule::command('party:fallback')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('party:force')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('party:problems')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('party:contextplaylist')->everyFifteenMinutes()->onOneServer();
Schedule::command('party:refreshaccesstokens')->everyMinute()->onOneServer();
Schedule::call(fn () => app(ModScheduler::class)->run(ScheduleFrequency::Minute))
    ->name('mods:minute')->everyMinute()->onOneServer();
Schedule::call(fn () => app(ModScheduler::class)->run(ScheduleFrequency::Hour))
    ->name('mods:hour')->hourly()->onOneServer();
Schedule::call(fn () => app(ModScheduler::class)->run(ScheduleFrequency::Day))
    ->name('mods:day')->daily()->onOneServer();
Schedule::call(fn () => Cache::put(SystemHealth::SCHEDULER_HEARTBEAT_KEY, now()->timestamp, 3600))
    ->name('admin:scheduler-heartbeat')->everyMinute()->onOneServer();
