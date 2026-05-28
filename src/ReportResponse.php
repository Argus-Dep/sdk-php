<?php

declare(strict_types=1);

namespace ArgusSDK;

final class ReportResponse
{
    public function __construct(
        public readonly string $snapshotId,
        public readonly string $projectId,
        public readonly string $projectName,
        public readonly string $ecosystem,
        public readonly int $packagesReceived,
        public readonly string $status,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            snapshotId:        (string) ($data['snapshot_id'] ?? ''),
            projectId:         (string) ($data['project_id'] ?? ''),
            projectName:       (string) ($data['project_name'] ?? ''),
            ecosystem:         (string) ($data['ecosystem'] ?? ''),
            packagesReceived:  (int) ($data['packages_received'] ?? 0),
            status:            (string) ($data['status'] ?? ''),
        );
    }
}
