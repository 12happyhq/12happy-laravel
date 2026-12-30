# 12happy for Laravel

Uptime monitoring for your Laravel site:

- **`php artisan 12happy:check`** checks the site from New York, Amsterdam and Tel Aviv, right after a deploy. No account needed.
- **`php artisan down` pauses your 12happy monitors** and `php artisan up` resumes them, so maintenance doesn't send you alerts.
- **`php artisan 12happy:watch`** adds the site to 12happy, unless a monitor already watches it.

PHP 8.2 or newer, Laravel 11, 12 or 13. MIT licensed.

```
composer require 12happy/laravel
```

## Check the site after a deploy

```
php artisan 12happy:check
```

```
 INFO  example.com is up from 3 of 3 locations.

 Amsterdam ............... up 200 35 ms
 New York ................ up 200 19 ms
 Tel Aviv ................ up 200 177 ms
```

It checks `APP_URL`, or the address you name: `php artisan 12happy:check https://example.com`. Add `--json` for a script.

| Exit code | Meaning |
| --- | --- |
| 0 | Up from every location |
| 1 | Not up from at least one location |
| 2 | The check could not run: a local address, a limit, or no connection to 12happy |

Code 2 says nothing about your site, so a deploy script can let it pass:

```bash
php artisan 12happy:check || [ $? -eq 2 ]
```

The free check is shared and limited: ten checks per connection every ten minutes.

## Quiet maintenance

Make an API key at <https://app.12hpy.com/apikeys> (the free plan has one) that can read and change monitors, and put it in `.env`:

```
TWELVEHAPPY_API_KEY=
```

From then on `php artisan down` pauses every monitor on your site's host, and `php artisan up` resumes them. A monitor that was already paused stays paused.

- `down` and `up` never fail because of 12happy. If a monitor could not be paused or resumed, you see one line on the terminal and in the log.
- If `up` could not resume a monitor, `php artisan 12happy:resume` tries again.
- The host must match exactly: `www.example.com` and `example.com` are two hosts.
- Run `down` and `up` on the same server. With several servers, set the key on one of them: the list of paused monitors is a file in `storage/framework`.
- While a monitor is paused nothing is checked. If you never run `up`, it stays paused.
- [Visual monitors](https://www.12hpy.com/visual-monitoring) on that host are paused and resumed too. They are on 12happy's Pro and Agency plans: a visual monitor takes screenshots of a page on a schedule, compares them with a reference screenshot, and alerts you when the page is blank or changed more than the limit you set. Create one in the 12happy console; `12happy:watch` adds an uptime monitor.

## Add the site

```
php artisan 12happy:watch
```

Then check in 12happy who gets the alerts.

## Settings

| `.env` | Default | |
| --- | --- | --- |
| `TWELVEHAPPY_API_KEY` | none | Needed for everything except `12happy:check` |
| `TWELVEHAPPY_URL` | `APP_URL` | The site's public address |
| `TWELVEHAPPY_PAUSE_WHEN_DOWN` | `true` | Pause monitors on `php artisan down` |
| `TWELVEHAPPY_MONITORS` | every monitor on the host | Pause only these monitor ids, separated by commas |

## What it sends

Nothing on a web request, and nothing in the background. Only the commands above, and `down` and `up` when a key is set, talk to `be.12hpy.com`. They send the site's address, monitor ids, the key (never with the free check), and a User-Agent with this package's version and your PHP version. Privacy policy: <https://www.12hpy.com/privacy>.

## About

Made by [12happy](https://www.12hpy.com/?utm_source=packagist&utm_medium=readme&utm_campaign=world-stores), uptime monitoring, visual monitoring and status pages. The free plan has 50 monitors, checked every 5 minutes; visual monitors are on Pro and Agency. Questions: support@12hpy.com.
