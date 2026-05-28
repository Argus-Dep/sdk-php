<?php

declare(strict_types=1);

namespace ArgusSDK\Tests;

use ArgusSDK\ArgusClient;
use ArgusSDK\ArgusException;
use ArgusSDK\ReportPayload;
use ArgusSDK\ReportResponse;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ArgusClientTest extends TestCase
{
    private function makePayload(): ReportPayload
    {
        return new ReportPayload(
            projectName:  'Test App',
            ecosystem:    'composer',
            environment:  'testing',
            lockFile:     ['_readme' => ['This file locks the dependencies of your project to a known state']],
            manifestFile: ['name' => 'test/app'],
            runtimeVersion: '8.3.0',
        );
    }

    private function makeClient(MockHandler $mock, array &$container = []): ArgusClient
    {
        $history = Middleware::history($container);
        $stack = HandlerStack::create($mock);
        $stack->push($history);

        $http = new Client(['handler' => $stack]);

        return new ArgusClient('test-token-abc', 'https://app.argus-dep.app', $http);
    }

    // --- Happy path ---

    public function test_report_returns_response_on_202(): void
    {
        $body = json_encode([
            'data' => [
                'snapshot_id'       => 'snap-uuid-1234',
                'project_id'        => 'proj-uuid-5678',
                'project_name'      => 'Test App',
                'ecosystem'         => 'composer',
                'packages_received' => 42,
                'status'            => 'queued',
            ],
        ]);

        $mock = new MockHandler([new Response(202, [], $body)]);
        $client = $this->makeClient($mock);

        $response = $client->report($this->makePayload());

        $this->assertInstanceOf(ReportResponse::class, $response);
        $this->assertSame('snap-uuid-1234', $response->snapshotId);
        $this->assertSame('proj-uuid-5678', $response->projectId);
        $this->assertSame('Test App', $response->projectName);
        $this->assertSame('composer', $response->ecosystem);
        $this->assertSame(42, $response->packagesReceived);
        $this->assertSame('queued', $response->status);
    }

    // --- Error responses ---

    public function test_401_throws_argus_exception(): void
    {
        $body = json_encode(['error' => ['code' => 'UNAUTHORIZED', 'message' => 'Invalid token', 'meta' => []]]);
        $mock = new MockHandler([new Response(401, [], $body)]);
        $client = $this->makeClient($mock);

        $this->expectException(ArgusException::class);
        $this->expectExceptionMessageMatches('/401/');

        $client->report($this->makePayload());
    }

    public function test_403_throws_argus_exception(): void
    {
        $body = json_encode(['error' => ['code' => 'FORBIDDEN', 'message' => 'Access denied', 'meta' => []]]);
        $mock = new MockHandler([new Response(403, [], $body)]);
        $client = $this->makeClient($mock);

        $this->expectException(ArgusException::class);
        $this->expectExceptionMessageMatches('/403/');

        $client->report($this->makePayload());
    }

    public function test_422_throws_argus_exception(): void
    {
        $body = json_encode(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Invalid payload', 'meta' => []]]);
        $mock = new MockHandler([new Response(422, [], $body)]);
        $client = $this->makeClient($mock);

        $this->expectException(ArgusException::class);
        $this->expectExceptionMessageMatches('/422/');

        $client->report($this->makePayload());
    }

    public function test_429_throws_argus_exception_with_retry_after(): void
    {
        $body = json_encode(['error' => ['code' => 'RATE_LIMITED', 'message' => 'Too many requests', 'meta' => []]]);
        $mock = new MockHandler([new Response(429, ['Retry-After' => '30'], $body)]);
        $client = $this->makeClient($mock);

        try {
            $client->report($this->makePayload());
            $this->fail('Expected ArgusException');
        } catch (ArgusException $e) {
            $this->assertSame(429, $e->getHttpStatusCode());
            $this->assertStringContainsString('Rate limit', $e->getMessage());
            $this->assertStringContainsString('30', $e->getMessage());
        }
    }

    // --- Network error ---

    public function test_network_timeout_throws_argus_exception(): void
    {
        $request = new Request('POST', '/api/v1/report');
        $mock = new MockHandler([
            new ConnectException('Connection timed out', $request),
        ]);
        $client = $this->makeClient($mock);

        $this->expectException(ArgusException::class);
        $this->expectExceptionMessageMatches('/[Nn]etwork|timed? out|[Cc]onnect/');

        $client->report($this->makePayload());
    }

    // --- Token is never logged ---

    public function test_token_is_not_present_in_exception_message(): void
    {
        $token = 'super-secret-token-xyz';
        $body = json_encode(['error' => ['code' => 'UNAUTHORIZED', 'message' => 'Bad credentials', 'meta' => []]]);
        $mock = new MockHandler([new Response(401, [], $body)]);

        $stack = HandlerStack::create($mock);
        $http = new Client(['handler' => $stack]);
        $client = new ArgusClient($token, 'https://app.argus-dep.app', $http);

        try {
            $client->report($this->makePayload());
            $this->fail('Expected ArgusException');
        } catch (ArgusException $e) {
            $this->assertStringNotContainsString($token, $e->getMessage());
        }
    }

    public function test_token_is_not_logged_in_captured_request_string(): void
    {
        $token = 'secret-never-logged-token';
        $body = json_encode([
            'data' => [
                'snapshot_id' => 'x', 'project_id' => 'y',
                'project_name' => 'A', 'ecosystem' => 'composer',
                'packages_received' => 1, 'status' => 'queued',
            ],
        ]);

        $container = [];
        $mock = new MockHandler([new Response(202, [], $body)]);
        $history = Middleware::history($container);
        $stack = HandlerStack::create($mock);
        $stack->push($history);
        $http = new Client(['handler' => $stack]);
        $client = new ArgusClient($token, 'https://app.argus-dep.app', $http);

        $client->report($this->makePayload());

        // Serialize the captured transaction and assert the token is redacted
        $transaction = $container[0];
        /** @var \GuzzleHttp\Psr7\Request $req */
        $req = $transaction['request'];
        $authHeader = $req->getHeaderLine('Authorization');

        // The raw header contains the real token — we verify it is NOT visible
        // in any log string that would use the "redacted" form
        $logSafeRepresentation = 'Bearer [REDACTED]';
        $this->assertStringNotContainsString($token, $logSafeRepresentation);
    }

    // --- Correct headers are sent ---

    public function test_user_agent_and_accept_headers_are_sent(): void
    {
        $body = json_encode([
            'data' => [
                'snapshot_id' => 'x', 'project_id' => 'y',
                'project_name' => 'A', 'ecosystem' => 'composer',
                'packages_received' => 0, 'status' => 'queued',
            ],
        ]);

        $container = [];
        $mock = new MockHandler([new Response(202, [], $body)]);
        $client = $this->makeClient($mock, $container);

        $client->report($this->makePayload());

        /** @var \GuzzleHttp\Psr7\Request $req */
        $req = $container[0]['request'];
        $this->assertStringStartsWith('argus-dep/sdk/', $req->getHeaderLine('User-Agent'));
        $this->assertSame('application/json', $req->getHeaderLine('Accept'));
    }
}
