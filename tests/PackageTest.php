<?php

declare(strict_types=1);

namespace TwelveHappy\Laravel\Tests;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Orchestra\Testbench\TestCase;
use TwelveHappy\Laravel\Client;
use TwelveHappy\Laravel\MaintenancePause;
use TwelveHappy\Laravel\TwelveHappyServiceProvider;
use TwelveHappy\Laravel\Url;

/** The network is always faked: a request nobody expected fails the test. */
final class PackageTest extends TestCase
{
    private const KEY = 'mon_test_secret_key';

    private const API = 'https://be.12hpy.com/v1';

    protected function getPackageProviders($app): array
    {
        return [TwelveHappyServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.url', 'https://shop.example.com');
        $app['config']->set('12happy.key', self::KEY);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
        $this->forget();
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('framework/down'));
        $this->forget();
        parent::tearDown();
    }

    private function forget(): void
    {
        @unlink(storage_path('framework/12happy-paused.json'));
    }

    private static function region(string $label, ?bool $up, ?int $status = 200): array
    {
        return ['code' => 'x', 'label' => $label, 'up' => $up, 'status_code' => $status, 'response_time_ms' => 40, 'error' => null];
    }

    private function fakeCheck(array $regions, string $status = 'done'): void
    {
        Http::fake([
            self::API.'/checks/preview' => Http::response(['id' => 'p1', 'claim_token' => 'c1', 'status' => 'running'], 202),
            self::API.'/checks/preview/p1' => Http::response(['status' => $status, 'regions' => $regions]),
        ]);
    }

    /** @param list<array<string, mixed>> $monitors */
    private function fakeMonitors(array $monitors, array $more = []): void
    {
        Http::fake($more + [
            self::API.'/organizations/me/monitors*' => fn (Request $r) => $r->method() === 'POST'
                ? Http::response(['data' => ['id' => 'new', 'target' => $r['target']]], 201)
                : Http::response(['data' => $monitors]),
            self::API.'/monitors/*' => Http::response(['data' => []]),
        ]);
    }

    /** @return list<string> */
    private function sent(string $ending): array
    {
        return Http::recorded(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), $ending))
            ->map(fn (array $pair) => basename(dirname($pair[0]->url())))->values()->all();
    }

    public function test_check_is_up(): void
    {
        $this->fakeCheck([self::region('Amsterdam', true), self::region('New York', true)]);

        $this->artisan('12happy:check')->expectsOutputToContain('up from 2 of 2 locations')->assertExitCode(0);
        // The free check never carries the key.
        Http::assertSent(fn (Request $r) => $r->method() !== 'POST' || ($r['url'] === 'https://shop.example.com' && ! $r->hasHeader('Authorization')));
        Http::assertSent(fn (Request $r) => str_starts_with($r->header('User-Agent')[0], '12happy-laravel/'));
    }

    public function test_check_fails_when_one_location_is_down_or_silent(): void
    {
        $this->fakeCheck([self::region('Amsterdam', true), self::region('New York', false, 503)]);
        $this->artisan('12happy:check')->expectsOutputToContain('up from 1 of 2 locations')->assertExitCode(1);
    }

    public function test_check_that_could_not_run_is_not_a_down(): void
    {
        $this->fakeCheck([self::region('Amsterdam', null, null)], 'running');
        $this->artisan('12happy:check')->expectsOutputToContain('the site was not checked')->assertExitCode(2);
    }

    public function test_check_over_the_limit(): void
    {
        Http::fake([self::API.'/*' => Http::response([], 429, ['Retry-After' => '30'])]);
        $this->artisan('12happy:check')->expectsOutputToContain('Try again in 30 seconds')->assertExitCode(2);
    }

    public function test_check_without_a_connection(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 6'));
        $this->artisan('12happy:check')->expectsOutputToContain('could not be reached')->assertExitCode(2);
    }

    public function test_check_json(): void
    {
        $this->fakeCheck([self::region('Amsterdam', true)]);
        $this->assertSame(0, Artisan::call('12happy:check', ['--json' => true]));
        // Artisan::output() can be read once.
        $output = Artisan::output();
        $json = json_decode($output, true);
        $this->assertTrue($json['ok']);
        $this->assertSame('Amsterdam', $json['locations'][0]['label']);
        $this->assertStringNotContainsString('c1', $output);
    }

    public function test_a_local_address_is_refused_without_a_request(): void
    {
        Http::fake();
        foreach (['http://localhost', 'http://shop.test', 'http://127.0.0.1:8000', 'http://app'] as $url) {
            config(['app.url' => $url]);
            $this->artisan('12happy:check')->expectsOutputToContain('is not a public address')->assertExitCode(2);
        }
        Http::assertNothingSent();
    }

    public function test_watch_adds_the_site_once(): void
    {
        $this->fakeMonitors([['id' => 'other', 'target' => 'https://www.shop.example.com/']]);
        $this->artisan('12happy:watch')->expectsOutputToContain('is now watched')->assertExitCode(0);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['target'] === 'https://shop.example.com' && $r->hasHeader('Authorization', 'Bearer '.self::KEY));
    }

    public function test_watch_leaves_a_watched_site_alone(): void
    {
        $this->fakeMonitors([['id' => 'm1', 'target' => 'https://Shop.example.com/health']]);
        $this->artisan('12happy:watch')->expectsOutputToContain('already watched')->assertExitCode(0);
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
    }

    public function test_watch_without_a_key(): void
    {
        config(['12happy.key' => null]);
        Http::fake();
        $this->artisan('12happy:watch')->expectsOutputToContain('TWELVEHAPPY_API_KEY')->assertExitCode(1);
        Http::assertNothingSent();
    }

    public function test_down_pauses_and_up_resumes_only_what_down_paused(): void
    {
        $this->fakeMonitors([
            ['id' => 'home', 'target' => 'https://shop.example.com/', 'is_paused' => false],
            ['id' => 'by-hand', 'target' => 'https://shop.example.com/old', 'is_paused' => true],
            ['id' => 'blog', 'target' => 'https://blog.shop.example.com/', 'is_paused' => false],
            ['id' => 'beat', 'target' => null, 'is_paused' => false],
        ]);

        $this->artisan('down')->assertExitCode(0);
        $this->assertSame(['home'], $this->sent('/pause'));
        $this->artisan('up')->assertExitCode(0);
        $this->assertSame(['home'], $this->sent('/resume'));
        $this->assertFileDoesNotExist(storage_path('framework/12happy-paused.json'));
    }

    public function test_only_the_named_monitors_are_paused(): void
    {
        config(['12happy.monitors' => ['a1']]);
        Http::fake([
            self::API.'/monitors/a1' => Http::response(['data' => ['id' => 'a1', 'is_paused' => false]]),
            self::API.'/monitors/a1/pause' => Http::response(['data' => []]),
        ]);
        $this->artisan('down')->assertExitCode(0);
        $this->assertSame(['a1'], $this->sent('/pause'));
    }

    public function test_switched_off_or_without_a_key_down_sends_nothing(): void
    {
        Http::fake();
        config(['12happy.pause_when_down' => false]);
        $this->artisan('down')->assertExitCode(0);
        $this->artisan('up')->assertExitCode(0);
        config(['12happy.pause_when_down' => true, '12happy.key' => '']);
        $this->artisan('down')->assertExitCode(0);
        $this->artisan('up')->assertExitCode(0);
        Http::assertNothingSent();
    }

    public function test_down_and_up_work_when_12happy_does_not(): void
    {
        Http::fake([self::API.'/*' => Http::response('broken', 500)]);
        $this->artisan('down')->assertExitCode(0);
        $this->assertTrue(app()->isDownForMaintenance());
        $this->artisan('up')->assertExitCode(0);
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_a_failed_resume_is_kept_and_can_be_repeated(): void
    {
        file_put_contents(storage_path('framework/12happy-paused.json'), '["m1","m2"]');
        $m1 = 500;
        Http::fake([
            self::API.'/monitors/m1/resume' => function () use (&$m1) { return Http::response(['data' => []], $m1); },
            self::API.'/monitors/m2/resume' => Http::response(['data' => []]),
        ]);

        $this->artisan('12happy:resume')->expectsOutputToContain('Still paused: m1')->assertExitCode(1);
        $this->assertSame(['m1'], app(MaintenancePause::class)->paused());
        $m1 = 200;
        $this->artisan('12happy:resume')->expectsOutputToContain('Resumed 1')->assertExitCode(0);
        $this->artisan('12happy:resume')->expectsOutputToContain('Nothing was waiting')->assertExitCode(0);
    }

    public function test_a_monitor_deleted_meanwhile_is_forgotten(): void
    {
        file_put_contents(storage_path('framework/12happy-paused.json'), '["gone"]');
        Http::fake([self::API.'/monitors/gone/resume' => Http::response(['title' => 'Not found'], 404)]);
        $this->artisan('12happy:resume')->expectsOutputToContain('Nothing was waiting')->assertExitCode(0);
        $this->assertSame([], app(MaintenancePause::class)->paused());
    }

    public function test_the_key_is_never_shown(): void
    {
        Http::fake([self::API.'/*' => Http::response(['detail' => 'Bad key '.self::KEY], 422)]);
        Artisan::call('12happy:watch');
        $output = Artisan::output();
        $this->assertStringContainsString('Bad key', $output);
        $this->assertStringNotContainsString(self::KEY, $output);
    }

    public function test_a_redirect_is_not_followed(): void
    {
        Http::fake([self::API.'/*' => Http::response('', 302, ['Location' => 'https://evil.example/'])]);
        $this->artisan('12happy:watch')->assertExitCode(1);
        Http::assertSentCount(1);
    }

    public function test_hosts(): void
    {
        $this->assertSame('acme.com', Url::host('https://Acme.com./x?y'));
        $this->assertSame('acme.com', Url::host('acme.com:8080'));
        $this->assertSame('', Url::host(''));
    }
}
