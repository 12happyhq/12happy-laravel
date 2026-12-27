<?php

declare(strict_types=1);

namespace TwelveHappy\Laravel\Commands;

use Illuminate\Console\Command;
use TwelveHappy\Laravel\MaintenancePause;
use TwelveHappy\Laravel\TwelveHappyException;

final class ResumeCommand extends Command
{
    protected $signature = '12happy:resume';

    protected $description = 'Resume the monitors that php artisan down paused, if php artisan up could not';

    public function handle(MaintenancePause $pause): int
    {
        try {
            $count = $pause->resume();
        } catch (TwelveHappyException $e) {
            $this->components->error($e->getMessage().' Still paused: '.implode(', ', $pause->paused()));

            return self::FAILURE;
        }

        $this->components->info($count === 0 ? 'Nothing was waiting to be resumed.' : "Resumed $count.");

        return self::SUCCESS;
    }
}
