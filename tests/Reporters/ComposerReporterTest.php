<?php

declare(strict_types=1);

namespace ArgusSDK\Tests\Reporters;

use ArgusSDK\ArgusClient;
use ArgusSDK\ArgusException;
use ArgusSDK\ReportPayload;
use ArgusSDK\ReportResponse;
use ArgusSDK\Reporters\ComposerReporter;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ComposerReporterTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/argus_test_' . uniqid();
        mkdir($this->tmpDir, 0755, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmpDir . '/*') ?: []);
        rmdir($this->tmpDir);
    }

    private function writeFixture(string $filename, mixed $data): string
    {
        $path = $this->tmpDir . '/' . $filename;
        file_put_contents($path, json_encode($data));
        return $path;
    }

    private function makeArgusClient(MockHandler $mock, array &$container = []): ArgusClient
    {
        $history = Middleware::history($container);
        $stack = HandlerStack::create($mock);
        $stack->push($history);
        $http = new Client(['handler' => $stack]);
        return new ArgusClient('test-token', 'https://app.argus-dep.app', $http);
    }

    private function make202Response(): Response
    {
        return new Response(202, [], json_encode([
            'data' => [
                'snapshot_id'       => 'snap-123',
                'project_id'        => 'proj-456',
                'project_name'      => 'Test App',
                'ecosystem'         => 'composer',
                'packages_received' => 5,
                'status'            => 'queued',
            ],
        ]));
    }

    public function test_sends_correct_lock_and_manifest_content(): void
    {
        $lockData = [
            '_readme' => ['This file locks dependencies'],
            'packages' => [
                ['name' => 'vendor/package', 'version' => '1.0.0'],
            ],
        ];
        $manifestData = [
            'name' => 'my/app',
            'require' => ['vendor/package' => '^1.0'],
        ];

        $lockPath = $this->writeFixture('composer.lock', $lockData);
        $manifestPath = $this->writeFixture('composer.json', $manifestData);

        $container = [];
        $mock = new MockHandler([$this->make202Response()]);
        $client = $this->makeArgusClient($mock, $container);

        $reporter = new ComposerReporter(
            client:           $client,
            projectName:      'Test App',
            lockFilePath:     $lockPath,
            manifestFilePath: $manifestPath,
        );

        $response = $reporter->send();

        $this->assertSame('snap-123', $response->snapshotId);
        $this->assertSame(5, $response->packagesReceived);

        // Verify the exact file content was forwarded
        /** @var \GuzzleHttp\Psr7\Request $req */
        $req = $container[0]['request'];
        $sentBody = json_decode((string) $req->getBody(), true);

        $this->assertSame($lockData, $sentBody['lock_file']);
        $this->assertSame($manifestData, $sentBody['manifest_file']);
        $this->assertSame('composer', $sentBody['ecosystem']);
    }

    public function test_detects_php_runtime_version(): void
    {
        $lockPath = $this->writeFixture('composer.lock', ['packages' => []]);
        $manifestPath = $this->writeFixture('composer.json', ['name' => 'my/app']);

        $container = [];
        $mock = new MockHandler([$this->make202Response()]);
        $client = $this->makeArgusClient($mock, $container);

        $reporter = new ComposerReporter(
            client:           $client,
            projectName:      'Test App',
            lockFilePath:     $lockPath,
            manifestFilePath: $manifestPath,
        );
        $reporter->send();

        /** @var \GuzzleHttp\Psr7\Request $req */
        $req = $container[0]['request'];
        $sentBody = json_decode((string) $req->getBody(), true);

        $this->assertSame(phpversion(), $sentBody['runtime_version']);
    }

    public function test_throws_when_lock_file_missing(): void
    {
        $manifestPath = $this->writeFixture('composer.json', ['name' => 'my/app']);

        $mock = new MockHandler([]);
        $client = $this->makeArgusClient($mock);

        $reporter = new ComposerReporter(
            client:           $client,
            projectName:      'Test App',
            lockFilePath:     $this->tmpDir . '/nonexistent.lock',
            manifestFilePath: $manifestPath,
        );

        $this->expectException(ArgusException::class);
        $this->expectExceptionMessageMatches('/composer\.lock/');

        $reporter->send();
    }

    public function test_environment_override_is_used(): void
    {
        $lockPath = $this->writeFixture('composer.lock', ['packages' => []]);
        $manifestPath = $this->writeFixture('composer.json', ['name' => 'my/app']);

        $container = [];
        $mock = new MockHandler([$this->make202Response()]);
        $client = $this->makeArgusClient($mock, $container);

        $reporter = new ComposerReporter(
            client:              $client,
            projectName:         'Test App',
            lockFilePath:        $lockPath,
            manifestFilePath:    $manifestPath,
            environmentOverride: 'staging',
        );
        $reporter->send();

        /** @var \GuzzleHttp\Psr7\Request $req */
        $req = $container[0]['request'];
        $sentBody = json_decode((string) $req->getBody(), true);

        $this->assertSame('staging', $sentBody['environment']);
    }
}
