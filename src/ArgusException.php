<?php

declare(strict_types=1);

namespace ArgusSDK;

use RuntimeException;

final class ArgusException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly ?int $httpStatusCode = null,
        private readonly ?string $apiErrorCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getHttpStatusCode(): ?int
    {
        return $this->httpStatusCode;
    }

    public function getApiErrorCode(): ?string
    {
        return $this->apiErrorCode;
    }

    public static function fromHttpError(int $status, string $body, ?string $retryAfter = null): self
    {
        $decoded = json_decode($body, true);
        $apiCode = $decoded['error']['code'] ?? null;
        $apiMessage = $decoded['error']['message'] ?? $body;

        if ($status === 429) {
            $retryInfo = $retryAfter !== null ? " Retry after {$retryAfter} seconds." : '';
            return new self("Rate limit exceeded (429).{$retryInfo}", $status, $apiCode);
        }

        return new self("Argus API error {$status}: {$apiMessage}", $status, $apiCode);
    }
}
