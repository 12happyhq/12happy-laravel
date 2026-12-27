<?php

declare(strict_types=1);

namespace TwelveHappy\Laravel;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Events\MaintenanceModeDisabled;
use Illuminate\Foundation\Events\MaintenanceModeEnabled;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Throwable;

final class TwelveHappyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/12happy.php', '12happy');
        $this->app->bind(Client::class, fn (Application $app): Client => new Client($app->make(Factory::class), config('12happy.key')));
        $this->app->bind(MaintenancePause::class, fn (Application $app): MaintenancePause => new MaintenancePause(
            $app->make(Client::class), $app->make(Filesystem::class), $app->storagePath('framework/12happy-paused.json'),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/12happy.php' => config_path('12happy.php')], '12happy-config');
            $this->commands([Commands\CheckCommand::class, Commands\WatchCommand::class, Commands\ResumeCommand::class]);
        }

        Event::listen(MaintenanceModeEnabled::class, fn () => $this->quietly(function (MaintenancePause $pause): void {
            if (config('12happy.pause_when_down')) {
                $pause->pause();
            }
        }, 'Its monitors were not all paused, so you may get an alert during this maintenance.'));

        // Whatever the setting says now: what was paused is resumed.
        Event::listen(MaintenanceModeDisabled::class, fn () => $this->quietly(
            fn (MaintenancePause $pause) => $pause->resume(),
            'Some monitors are still paused. Run: php artisan 12happy:resume',
        ));
    }

    /** `artisan down` and `up` must never fail because of 12happy: the problem is logged, and said on the terminal. */
    private function quietly(callable $work, string $meaning): void
    {
        if (! $this->app->make(Client::class)->hasKey()) {
            return;
        }

        try {
            $work($this->app->make(MaintenancePause::class));
        } catch (Throwable $e) {
            $line = '12happy: '.($e instanceof TwelveHappyException ? $e->getMessage() : 'something went wrong ('.$e::class.').').' '.$meaning;

            try {
                Log::warning($line);
            } catch (Throwable) {
                // A broken log is no reason to stop a deploy either.
            }

            if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
                fwrite(STDERR, $line.PHP_EOL);
            }
        }
    }
}
