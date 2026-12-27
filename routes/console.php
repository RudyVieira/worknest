<?php

use App\Demo\DemoSandbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('demo:refresh', function (DemoSandbox $demo): int {
    if (! $demo->enabled()) {
        $this->components->error('DEMO_MODE is not enabled.');

        return Command::FAILURE;
    }

    $demo->refreshTemplate();
    $this->components->info('Demo template rebuilt.');

    return Command::SUCCESS;
})->purpose('Rebuild the sample database of the demo');

Artisan::command('demo:prune', function (DemoSandbox $demo): int {
    $this->components->info("Expired demo databases deleted: {$demo->prune()}.");

    return Command::SUCCESS;
})->purpose('Delete the expired databases of demo visitors');

if (config('demo.enabled')) {
    Schedule::command('demo:prune')->everyTenMinutes();
    Schedule::command('demo:refresh')->dailyAt('04:00');
} else {
    Schedule::command('reservations:expire')->everyMinute()->withoutOverlapping(10);
}
