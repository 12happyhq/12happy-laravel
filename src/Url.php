<?php

declare(strict_types=1);

namespace TwelveHappy\Laravel;

final class Url
{
    /** The host in "https://Acme.com/x" or "acme.com:8080", in lower case; '' when there is none. */
    public static function host(string $address): string
    {
        $address = trim($address);
        $host = parse_url(preg_match('~^[a-z][a-z0-9+.-]*://~i', $address) ? $address : 'https://'.$address, PHP_URL_HOST);

        return rtrim(strtolower((string) $host), '.');
    }

    /** The site this app is: 12happy.url, else APP_URL. A local address is refused, because the checks come from the internet. */
    public static function ofApp(?string $given = null): string
    {
        $url = trim((string) ($given ?: config('12happy.url') ?: config('app.url')));
        $host = self::host($url);

        if ($host === '' || ! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) || preg_match('/\.(test|local|localhost|internal)$/', $host)) {
            throw new TwelveHappyException(($url === '' ? 'There is no address' : "$url is not a public address").' to check. Set APP_URL or TWELVEHAPPY_URL, or name one: php artisan 12happy:check https://example.com');
        }

        return $url;
    }
}
