<?php

declare(strict_types=1);

namespace ArgusSDK;

final class ReportPayload
{
    /**
     * @param array<mixed> $lockFile    Full parsed lock file (composer.lock or package-lock.json)
     * @param array<mixed> $manifestFile Full parsed manifest file (composer.json or package.json)
     */
    public function __construct(
        public readonly string $projectName,
        public readonly string $ecosystem,
        public readonly string $environment,
        public readonly array $lockFile,
        public readonly array $manifestFile,
        public readonly ?string $runtimeVersion = null,
        public readonly ?string $reportedAt = null,
    ) {
        if (!in_array($ecosystem, ['composer', 'npm'], true)) {
            throw new \InvalidArgumentException("Ecosystem must be 'composer' or 'npm', got '{$ecosystem}'.");
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'project_name'    => $this->projectName,
            'ecosystem'       => $this->ecosystem,
            'environment'     => $this->environment,
            'lock_file'       => $this->lockFile,
            'manifest_file'   => $this->manifestFile,
        ];

        if ($this->runtimeVersion !== null) {
            $data['runtime_version'] = $this->runtimeVersion;
        }

        if ($this->reportedAt !== null) {
            $data['reported_at'] = $this->reportedAt;
        }

        return $data;
    }
}
