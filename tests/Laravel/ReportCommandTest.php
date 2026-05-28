<?php

declare(strict_types=1);

namespace ArgusSDK\Tests\Laravel;

use ArgusSDK\ArgusClient;
use ArgusSDK\ArgusException;
use ArgusSDK\Laravel\ArgusServiceProvider;
use ArgusSDK\ReportResponse;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Orchestra\Testbench\TestCase;

final class ReportCommandTest extends TestCase
{
    private string $tmpDir;

    protected function getPackageProviders($app): array
    {
        return [ArgusServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('argus.token', 'test-token-laravel');
        $app['config']->set('argus.url', 'https://app.argus-dep.app');
        $app['config']->set('argus.project_name', 'Laravel Test App');
        $app['config']->set('argus.timeout', 10);
        $app['config']->set('argus.composer.enabled', true);
        $app['config']->set('argus.composer.lock_file', $this->tmpDir . '/composer.lock');
        $app['config']->set('argus.composer.manifest_file', $this->tmpDir . '/composer.json');
        $app['config']->set('argus.npm.enabled', false);
    }

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/argus_laravel_test_' . uniqid();
        mkdir($this->tmpDir, 0755, true);

        file_put_contents($this->tmpDir . '/composer.lock', json_encode(['packages' => []]));
        file_put_contents($this->tmpDir . '/composer.json', json_encode(['name' => 'laravel/app']));

        parent::setUp();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmpDir . '/*') ?: []);
        rmdir($this->tmpDir);
        parent::tearDown();
    }

    private function bindMockClient(int $status, array $body): void
    {
        $mock = new MockHandler([new Response($status, [], json_encode($body))]);
        $stack = HandlerStack::create($mock);
        $http = new Client(['handler' => $stack]);
        $client = new ArgusClient('test-token-laravel', 'https://app.argus-dep.app', $http);

        $this->app->instance(ArgusClient::class, $client);
    }

    public function test_command_exits_0_on_success(): void
    {
        $this->bindMockClient(202, [
            'data' => [
                'snapshot_id'       => 'snap-laravel-1',
                'project_id'        => 'proj-laravel-1',
                'project_name'      => 'Laravel Test App',
                'ecosystem'         => 'composer',
                'packages_received' => 3,
                'status'            => 'queued',
            ],
        ]);

        $this->artisan('argus:report', ['--ecosystem' => 'composer'])
            ->expectsOutputToContain('snap-laravel-1')
            ->expectsOutputToContain('packages_received: 3')
            ->assertExitCode(0);
    }

    public function test_command_exits_1_on_argus_exception(): void
    {
        $this->bindMockClient(401, [
            'error' => ['code' => 'UNAUTHORIZED', 'message' => 'Bad token', 'meta' => []],
        ]);

        $this->artisan('argus:report', ['--ecosystem' => 'composer'])
            ->assertExitCode(1);
    }

    public function test_command_exits_1_on_rate_limit(): void
    {
        $mock = new MockHandler([
            new Response(429, ['Retry-After' => '60'], json_encode([
                'error' => ['code' => 'RATE_LIMITED', 'message' => 'Too many requests', 'meta' => []],
            ])),
        ]);
        $stack = HandlerStack::create($mock);
        $http = new Client(['handler' => $stack]);
        $client = new ArgusClient('test-token-laravel', 'https://app.argus-dep.app', $http);
        $this->app->instance(ArgusClient::class, $client);

        $this->artisan('argus:report', ['--ecosystem' => 'composer'])
            ->expectsOutputToContain('Rate limit')
            ->assertExitCode(1);
    }

    public function test_all_ecosystem_option_runs_both(): void
    {
        $npmLock = $this->tmpDir . '/package-lock.json';
        $npmManifest = $this->tmpDir . '/package.json';
        file_put_contents($npmLock, json_encode(['packages' => []]));
        file_put_contents($npmManifest, json_encode(['name' => 'my-app']));

        $this->app['config']->set('argus.npm.enabled', true);
        $this->app['config']->set('argus.npm.lock_file', $npmLock);
        $this->app['config']->set('argus.npm.manifest_file', $npmManifest);

        $mock = new MockHandler([
            new Response(202, [], json_encode([
                'data' => [
                    'snapshot_id' => 'snap-composer', 'project_id' => 'p1',
                    'project_name' => 'A', 'ecosystem' => 'composer',
                    'packages_received' => 1, 'status' => 'queued',
                ],
            ])),
            new Response(202, [], json_encode([
                'data' => [
                    'snapshot_id' => 'snap-npm', 'project_id' => 'p2',
                    'project_name' => 'A', 'ecosystem' => 'npm',
                    'packages_received' => 2, 'status' => 'queued',
                ],
            ])),
        ]);
        $stack = HandlerStack::create($mock);
        $http = new Client(['handler' => $stack]);
        $client = new ArgusClient('test-token-laravel', 'https://app.argus-dep.app', $http);
        $this->app->instance(ArgusClient::class, $client);

        $this->artisan('argus:report', ['--ecosystem' => 'all'])
            ->expectsOutputToContain('snap-composer')
            ->assertExitCode(0);
    }

    public function test_env_option_overrides_environment(): void
    {
        $captured = [];
        $mock = new MockHandler([
            new Response(202, [], json_encode([
                'data' => [
                    'snapshot_id' => 'x', 'project_id' => 'y',
                    'project_name' => 'A', 'ecosystem' => 'composer',
                    'packages_received' => 0, 'status' => 'queued',
                ],
            ])),
        ]);
        $history = \GuzzleHttp\Middleware::history($captured);
        $stack = HandlerStack::create($mock);
        $stack->push($history);
        $http = new Client(['handler' => $stack]);
        $client = new ArgusClient('test-token-laravel', 'https://app.argus-dep.app', $http);
        $this->app->instance(ArgusClient::class, $client);

        $this->artisan('argus:report', ['--ecosystem' => 'composer', '--env' => 'staging'])
            ->assertExitCode(0);

        $body = json_decode((string) $captured[0]['request']->getBody(), true);
        $this->assertSame('staging', $body['environment']);
    }
}
