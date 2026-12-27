<?php

declare(strict_types=1);

namespace TwelveHappy\Laravel\Commands;

use Illuminate\Console\Command;
use TwelveHappy\Laravel\Client;
use TwelveHappy\Laravel\TwelveHappyException;
use TwelveHappy\Laravel\Url;

final class CheckCommand extends Command
{
    protected $signature = '12happy:check {url? : The address to check, APP_URL when left out} {--json : Print the result as JSON}';

    protected $description = 'Check that the site is up, from every 12happy location. No account needed';

    /** 0: up from every location. 1: not up from at least one. 2: the check could not run. */
    public function handle(Client $client): int
    {
        try {
            $url = Url::ofApp($this->argument('url'));
            $check = $client->check($url);
        } catch (TwelveHappyException $e) {
            $this->components->error($e->getMessage());

            return self::INVALID;
        }

        $rows = $check['regions'] ?? [];
        $answered = array_filter($rows, fn (array $r): bool => ($r['up'] ?? null) !== null);
        $up = array_filter($rows, fn (array $r): bool => ($r['up'] ?? null) === true);

        // No location answered us in time: that says nothing about the site.
        if ($answered === []) {
            $this->components->error('No location answered in time, so the site was not checked. Try again in a minute.');

            return self::INVALID;
        }

        $ok = count($up) === count($rows);

        if ($this->option('json')) {
            $this->line((string) json_encode(['url' => $url, 'ok' => $ok, 'locations' => array_map(
                fn (array $r): array => array_intersect_key($r, array_flip(['label', 'up', 'status_code', 'response_time_ms', 'error'])), $rows,
            )], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        $line = sprintf('%s is up from %d of %d locations', Url::host($url), count($up), count($rows));
        $ok ? $this->components->info($line) : $this->components->error($line);

        foreach ($rows as $r) {
            $this->components->twoColumnDetail((string) $r['label'], match ($r['up'] ?? null) {
                true => trim(sprintf('<fg=green>up</> %s %d ms', $r['status_code'] ?? '', $r['response_time_ms'] ?? 0)),
                false => '<fg=red>down</> '.($r['status_code'] ?? $this->plain((string) ($r['error'] ?? 'no answer'))),
                default => 'no answer from this location in time',
            });
        }

        if (! $client->hasKey() && $this->output->isDecorated() && ($check['claim_token'] ?? null) !== null) {
            $this->newLine();
            $this->line('Get an alert when it goes down, with a free 12happy account:');
            $this->line('https://app.12hpy.com/signup?'.http_build_query([
                'claim' => $check['claim_token'], 'preview' => $check['id'],
                'utm_source' => 'packagist', 'utm_medium' => 'terminal', 'utm_campaign' => 'world-stores',
            ]));
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /** Text from the network, safe to print: no control characters and no console tags. */
    private function plain(string $text): string
    {
        return \Symfony\Component\Console\Formatter\OutputFormatter::escape((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text));
    }
}
