<?php

declare(strict_types=1);

namespace TwelveHappy\Laravel;

use Illuminate\Filesystem\Filesystem;

/**
 * `php artisan down` pauses the site's monitors, `php artisan up` resumes them. Only monitors this package paused are
 * resumed: one that somebody paused by hand stays paused. Their ids wait in storage/framework, next to Laravel's own "down".
 */
final class MaintenancePause
{
    public function __construct(private readonly Client $client, private readonly Filesystem $files, private readonly string $file) {}

    /** @return int how many monitors were paused */
    public function pause(): int
    {
        $ids = config('12happy.monitors') ?: [];
        $monitors = $ids === []
            ? $this->client->monitorsOn(Url::host(Url::ofApp()))
            : array_map(fn (string $id): array => $this->client->monitor(trim($id)), $ids);

        $count = 0;

        foreach ($monitors as $monitor) {
            if ($monitor['is_paused'] ?? false) {
                continue;
            }

            // Written first: if this process dies after the pause, `up` still knows what to resume.
            $this->remember([...$this->paused(), (string) $monitor['id']]);
            $this->client->pause((string) $monitor['id']);
            $count++;
        }

        return $count;
    }

    /** @return int how many monitors were resumed */
    public function resume(): int
    {
        $count = 0;
        $failed = null;

        foreach ($this->paused() as $id) {
            try {
                $this->client->resume($id);
                $count++;
            } catch (TwelveHappyException $e) {
                // A monitor deleted meanwhile (404) has nothing to resume. Any other stays on the list for
                // 12happy:resume, and the rest are still resumed.
                if ($e->getCode() !== 404) {
                    $failed = $e;

                    continue;
                }
            }

            $this->remember(array_diff($this->paused(), [$id]));
        }

        if ($failed !== null) {
            throw $failed;
        }

        return $count;
    }

    /** @return list<string> */
    public function paused(): array
    {
        $ids = $this->files->exists($this->file) ? json_decode($this->files->get($this->file), true) : [];

        return is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }

    /** @param array<string> $ids */
    private function remember(array $ids): void
    {
        $ids = array_values(array_unique($ids));
        $ids === [] ? $this->files->delete($this->file) : $this->files->put($this->file, json_encode($ids), true);
    }
}
