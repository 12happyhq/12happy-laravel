<?php

declare(strict_types=1);

namespace TwelveHappy\Laravel;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Sleep;

/** The few 12happy API calls this package makes. The key goes only in the Authorization header. */
final class Client
{
    public const VERSION = '0.1.0';

    private const API = 'https://be.12hpy.com/v1';

    /** The API gives up on a slow location after about 12 seconds. */
    private const CHECK_SECONDS = 20;

    public function __construct(private readonly Factory $http, #[\SensitiveParameter] private readonly ?string $key) {}

    public function hasKey(): bool
    {
        return trim((string) $this->key) !== '';
    }

    /**
     * One free check from every location. No key is sent.
     *
     * @return array<string, mixed> the check, with its claim_token
     */
    public function check(string $url): array
    {
        $start = $this->send('POST', '/checks/preview', ['url' => $url], withKey: false);
        $result = $this->send('GET', '/checks/preview/'.rawurlencode((string) $start['id']), withKey: false);

        for ($i = 0; $i < self::CHECK_SECONDS && ($result['status'] ?? '') === 'running'; $i++) {
            Sleep::for(1)->second();
            $result = $this->send('GET', '/checks/preview/'.rawurlencode((string) $start['id']), withKey: false);
        }

        return ['claim_token' => $start['claim_token'] ?? null, 'id' => $start['id']] + $result;
    }

    /**
     * The monitors that watch this host. www.example.com and example.com are two hosts.
     *
     * @return list<array<string, mixed>>
     */
    public function monitorsOn(string $host): array
    {
        $found = $this->send('GET', '/organizations/me/monitors?'.http_build_query(['q' => $host, 'per_page' => 100]))['data'] ?? [];

        return array_values(array_filter($found, fn (array $m): bool => Url::host((string) ($m['target'] ?? '')) === $host));
    }

    /** @return array<string, mixed> */
    public function monitor(string $id): array
    {
        return $this->send('GET', '/monitors/'.rawurlencode($id))['data'];
    }

    /** @return array<string, mixed> */
    public function add(string $url): array
    {
        return $this->send('POST', '/organizations/me/monitors', ['target' => $url])['data'];
    }

    public function pause(string $id): void
    {
        $this->send('POST', '/monitors/'.rawurlencode($id).'/pause');
    }

    public function resume(string $id): void
    {
        $this->send('POST', '/monitors/'.rawurlencode($id).'/resume');
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, ?array $body = null, bool $withKey = true): array
    {
        if ($withKey && ! $this->hasKey()) {
            throw new TwelveHappyException('Set TWELVEHAPPY_API_KEY in .env. Make a key at https://app.12hpy.com/apikeys.');
        }

        $request = $this->http->acceptJson()->asJson()->timeout(10)->connectTimeout(5)
            // A redirect is refused: the key never follows one to another host.
            ->withoutRedirecting()
            ->withUserAgent('12happy-laravel/'.self::VERSION.' php/'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION);

        if ($withKey) {
            $request = $request->withToken(trim((string) $this->key));
        }

        try {
            $response = $request->send($method, self::API.$path, $body === null ? [] : ['json' => $body]);
        } catch (ConnectionException) {
            throw new TwelveHappyException('12happy could not be reached. Try again in a minute.');
        }

        if ($response->successful()) {
            return (array) $response->json();
        }

        throw new TwelveHappyException(match (true) {
            $response->status() === 401 => 'The API key was not accepted. Check TWELVEHAPPY_API_KEY.',
            $response->status() === 429 => 'Too many requests for now. Try again in '.max(1, (int) $response->header('Retry-After')).' seconds.',
            in_array($response->status(), [403, 404, 422], true) => $this->clean((string) ($response->json('detail') ?? $response->json('title') ?? '')) ?: '12happy refused that.',
            default => '12happy had a problem (HTTP '.$response->status().'). Try again in a minute.',
        }, $response->status());
    }

    /** The API's own sentence, for a terminal: no control characters, and never the key. */
    private function clean(string $text): string
    {
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text);

        return mb_substr($this->hasKey() ? str_replace(trim((string) $this->key), '…', $text) : $text, 0, 300);
    }
}
