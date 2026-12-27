<?php

declare(strict_types=1);

namespace TwelveHappy\Laravel\Commands;

use Illuminate\Console\Command;
use TwelveHappy\Laravel\Client;
use TwelveHappy\Laravel\TwelveHappyException;
use TwelveHappy\Laravel\Url;

final class WatchCommand extends Command
{
    protected $signature = '12happy:watch {url? : The address to watch, APP_URL when left out}';

    protected $description = 'Add the site to 12happy, unless a monitor already watches it';

    public function handle(Client $client): int
    {
        try {
            $url = Url::ofApp($this->argument('url'));
            $existing = $client->monitorsOn(Url::host($url));

            if ($existing !== []) {
                $this->components->info(Url::host($url).' is already watched.');

                return self::SUCCESS;
            }

            $monitor = $client->add($url);
        } catch (TwelveHappyException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(Url::host($url).' is now watched.');
        // A monitor made with a key alerts nobody by itself, unless it is the account's first.
        $this->line('Check who gets its alerts: https://app.12hpy.com/monitors/'.$monitor['id']);

        return self::SUCCESS;
    }
}
