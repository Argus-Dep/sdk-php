<?php

declare(strict_types=1);

namespace ArgusSDK\Tests\Reporters;

use ArgusSDK\ArgusClient;
use ArgusSDK\ArgusException;
use ArgusSDK\Reporters\NpmReporter;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class NpmReporterTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/argus_npm_test_' . uniqid();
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
                'snapshot_id'       => 'snap-npm-1',
                'project_id'        => 'proj-npm-2',
                'project_name'      => 'Node App',
                'ecosystem'         => 'npm',
                'packages_received' => 10,
                'status'            => 'queued',
            ],
        ]));
    }

    public function test_sends_correct_lock_and_manifest_content(): void
    {
        $lockData = [
            'name' => 'my-app',
            'lockfileVersion' => 3,
            'packages' => [
                'node_modules/lodash' => ['version' => '4.17.21'],
            ],
        ];
        $manifestData = [
            'name' => 'my-app',
            'dependencies' => ['lodash' => '^4.17'],
        ];

        $lockPath = $this->writeFixture('package-lock.json', $lockData);
        $manifestPath = $this->writeFixture('package.json', $manifestData);

        $container = [];
        $mock = new MockHandler([$this->make202Response()]);
        $client = $this->makeArgusClient($mock, $container);

        $reporter = new NpmReporter(
            client:           $client,
            projectName:      'Node App',
            lockFilePath:     $lockPath,
            manifestFilePath: $manifestPath,
        );

        $response = $reporter->send();

        $this->assertSame('snap-npm-1', $response->snapshotId);
        $this->assertSame('npm', $response->ecosystem);

        /** @var \GuzzleHttp\Psr7\Request $req */
        $req = $container[0]['request'];
        $sentBody = json_decode((string) $req->getBody(), true);

        $this->assertSame($lockData, $sentBody['lock_file']);
        $this->assertSame($manifestData, $sentBody['manifest_file']);
        $this->assertSame('npm', $sentBody['ecosystem']);
    }

    public function test_falls_back_to_null_runtime_version_when_node_not_found(): void
    {
        $lockPath = $this->writeFixture('package-lock.json', ['packages' => []]);
        $manifestPath = $this->writeFixture('package.json', ['name' => 'my-app']);

        $container = [];
        $mock = new MockHandler([$this->make202Response()]);
        $client = $this->makeArgusClient($mock, $container);

        // Subclass overrides detectNodeVersion to simulate node not being on PATH
        $reporter = new class(
            $client,
            'Node App',
            $lockPath,
            $manifestPath,
        ) extends NpmReporter {
            protected function detectNodeVersion(): ?string
            {
                return null;
            }
        };

        $reporter->send();

        /** @var \GuzzleHttp\Psr7\Request $req */
        $req = $container[0]['request'];
        $sentBody = json_decode((string) $req->getBody(), true);

        // ReportPayload omits runtime_version when null
        $this->assertArrayNotHasKey('runtime_version', $sentBody);
    }

    public function test_throws_when_lock_file_missing(): void
    {
        $manifestPath = $this->writeFixture('package.json', ['name' => 'my-app']);

        $mock = new MockHandler([]);
        $client = $this->makeArgusClient($mock);

        $reporter = new NpmReporter(
            client:           $client,
            projectName:      'Node App',
            lockFilePath:     $this->tmpDir . '/nonexistent.lock',
            manifestFilePath: $manifestPath,
        );

        $this->expectException(ArgusException::class);
        $this->expectExceptionMessageMatches('/package-lock\.json/');

        $reporter->send();
    }
}
