<?php

declare(strict_types=1);

namespace ArgusSDK\Reporters;

use ArgusSDK\ArgusClient;
use ArgusSDK\ArgusException;
use ArgusSDK\ReportPayload;
use ArgusSDK\ReportResponse;

final class ComposerReporter
{
    private readonly string $lockFilePath;
    private readonly string $manifestFilePath;

    public function __construct(
        private readonly ArgusClient $client,
        private readonly string $projectName,
        ?string $lockFilePath = null,
        ?string $manifestFilePath = null,
        private readonly ?string $environmentOverride = null,
    ) {
        $this->lockFilePath = $lockFilePath ?? (getcwd() . '/composer.lock');
        $this->manifestFilePath = $manifestFilePath ?? (getcwd() . '/composer.json');
    }

    public function send(): ReportResponse
    {
        $lockFile = $this->readJson($this->lockFilePath, 'composer.lock');
        $manifestFile = $this->readJson($this->manifestFilePath, 'composer.json');

        $payload = new ReportPayload(
            projectName:    $this->projectName,
            ecosystem:      'composer',
            environment:    $this->environmentOverride ?? (getenv('APP_ENV') ?: 'production'),
            lockFile:       $lockFile,
            manifestFile:   $manifestFile,
            runtimeVersion: phpversion() ?: null,
        );

        return $this->client->report($payload);
    }

    /**
     * @return array<mixed>
     */
    private function readJson(string $path, string $label): array
    {
        if (!file_exists($path)) {
            throw new ArgusException("Cannot find {$label} at path: {$path}");
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new ArgusException("Cannot read {$label} at path: {$path}");
        }

        $decoded = json_decode($contents, true);
        if (!is_array($decoded)) {
            throw new ArgusException("Cannot JSON-decode {$label} at path: {$path}");
        }

        return $decoded;
    }
}
