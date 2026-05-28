<?php

declare(strict_types=1);

namespace ArgusSDK\Laravel\Commands;

use ArgusSDK\ArgusClient;
use ArgusSDK\ArgusException;
use ArgusSDK\Reporters\ComposerReporter;
use ArgusSDK\Reporters\NpmReporter;
use Illuminate\Console\Command;

final class ReportCommand extends Command
{
    protected $signature = 'argus:report
        {--ecosystem=composer : Which ecosystem to report: composer, npm, or all}
        {--env= : Override the environment field sent to the API}';

    protected $description = 'Push a dependency snapshot to the Argus monitoring API';

    public function handle(): int
    {
        $ecosystem = $this->option('ecosystem');
        $envOverride = $this->option('env') ?: null;

        $ecosystems = match ($ecosystem) {
            'all'      => ['composer', 'npm'],
            'composer' => ['composer'],
            'npm'      => ['npm'],
            default    => ['composer'],
        };

        $exitCode = 0;

        foreach ($ecosystems as $eco) {
            try {
                $response = $this->runEcosystem($eco, $envOverride);
                $this->info('[Argus] ' . $eco . ' snapshot queued');
                $this->line('  snapshot_id:       ' . $response->snapshotId);
                $this->line('  packages_received: ' . $response->packagesReceived);
            } catch (ArgusException $e) {
                $this->error("[Argus] Failed to report {$eco}: " . $e->getMessage());
                $exitCode = 1;
            }
        }

        return $exitCode;
    }

    private function runEcosystem(string $ecosystem, ?string $envOverride): \ArgusSDK\ReportResponse
    {
        /** @var ArgusClient $client */
        $client = $this->laravel->make(ArgusClient::class);
        $projectName = config('argus.project_name', 'My App');

        if ($ecosystem === 'composer') {
            $reporter = new ComposerReporter(
                client:           $client,
                projectName:      (string) $projectName,
                lockFilePath:     config('argus.composer.lock_file') ?: null,
                manifestFilePath: config('argus.composer.manifest_file') ?: null,
                environmentOverride: $envOverride,
            );
            return $reporter->send();
        }

        $reporter = new NpmReporter(
            client:           $client,
            projectName:      (string) $projectName,
            lockFilePath:     config('argus.npm.lock_file') ?: null,
            manifestFilePath: config('argus.npm.manifest_file') ?: null,
            environmentOverride: $envOverride,
        );
        return $reporter->send();
    }
}
