<?php

declare(strict_types=1);

namespace ArgusSDK\Reporters;

use ArgusSDK\ArgusClient;
use ArgusSDK\ArgusException;
use ArgusSDK\ReportPayload;
use ArgusSDK\ReportResponse;

class NpmReporter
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
        $this->lockFilePath = $lockFilePath ?? (getcwd() . '/package-lock.json');
        $this->manifestFilePath = $manifestFilePath ?? (getcwd() . '/package.json');
    }

    public function send(): ReportResponse
    {
        $lockFile = $this->readJson($this->lockFilePath, 'package-lock.json');
        $manifestFile = $this->readJson($this->manifestFilePath, 'package.json');

        $payload = new ReportPayload(
            projectName:    $this->projectName,
            ecosystem:      'npm',
            environment:    $this->environmentOverride ?? (getenv('NODE_ENV') ?: 'production'),
            lockFile:       $lockFile,
            manifestFile:   $manifestFile,
            runtimeVersion: $this->detectNodeVersion(),
        );

        return $this->client->report($payload);
    }

    protected function detectNodeVersion(): ?string
    {
        try {
            $output = shell_exec('node --version 2>/dev/null');
            if ($output === null || $output === false) {
                return null;
            }

            $version = trim($output);
            // node returns "v20.11.0" — strip the leading "v"
            return ltrim($version, 'v') ?: null;
        } catch (\Throwable) {
            return null;
        }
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
