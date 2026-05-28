<?php

declare(strict_types=1);

namespace ArgusSDK;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use Psr\Http\Client\ClientInterface;

final class ArgusClient
{
    private const PACKAGE_VERSION = '1.0.0';

    private readonly Client $http;

    public function __construct(
        private readonly string $token,
        private readonly string $baseUrl = 'https://app.argus-dep.app',
        ?ClientInterface $httpClient = null,
        private readonly int $timeout = 10,
    ) {
        $this->warnIfInsecureUrl($baseUrl);

        if ($httpClient instanceof Client) {
            $this->http = $httpClient;
        } else {
            $this->http = new Client([
                'base_uri' => rtrim($baseUrl, '/'),
                'timeout'  => $timeout,
            ]);
        }
    }

    public function report(ReportPayload $payload): ReportResponse
    {
        try {
            $response = $this->http->post('/api/v1/report', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->token,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                    'User-Agent'    => 'argus-dep/sdk/' . self::PACKAGE_VERSION,
                ],
                'json'    => $payload->toArray(),
                'timeout' => $this->timeout,
            ]);
        } catch (ConnectException $e) {
            throw new ArgusException(
                'Network error communicating with Argus API: ' . $e->getMessage(),
                null,
                null,
                $e,
            );
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                $resp = $e->getResponse();
                $status = $resp->getStatusCode();
                $body = (string) $resp->getBody();
                $retryAfter = $resp->getHeaderLine('Retry-After') ?: null;
                throw ArgusException::fromHttpError($status, $body, $retryAfter);
            }

            throw new ArgusException(
                'HTTP request to Argus API failed: ' . $e->getMessage(),
                null,
                null,
                $e,
            );
        }

        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status < 200 || $status >= 300) {
            throw ArgusException::fromHttpError($status, $body);
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded) || !isset($decoded['data'])) {
            throw new ArgusException("Unexpected response from Argus API: {$body}", $status);
        }

        return ReportResponse::fromArray($decoded['data']);
    }

    private function warnIfInsecureUrl(string $url): void
    {
        if (!str_starts_with($url, 'http://')) {
            return;
        }

        $env = getenv('APP_ENV') ?: getenv('NODE_ENV') ?: '';
        if (in_array($env, ['local', 'testing', 'test'], true)) {
            return;
        }

        trigger_error(
            'ArgusClient: ARGUS_URL is using HTTP instead of HTTPS. '
            . 'Your project token may be exposed in transit. Use HTTPS in non-local environments.',
            E_USER_WARNING,
        );
    }
}
