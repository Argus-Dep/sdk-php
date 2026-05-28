<?php

declare(strict_types=1);

namespace ArgusSDK\Laravel;

use ArgusSDK\ArgusClient;
use ArgusSDK\Laravel\Commands\ReportCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

// TODO: Add a Symfony Bundle equivalent (ArgusBundle) in a future release.

final class ArgusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../../config/argus.php',
            'argus',
        );

        $this->app->singleton(ArgusClient::class, function ($app) {
            return new ArgusClient(
                token:   (string) config('argus.token', ''),
                baseUrl: (string) config('argus.url', 'https://app.argus-dep.app'),
                timeout: (int) config('argus.timeout', 10),
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/argus.php' => config_path('argus.php'),
            ], 'argus-config');

            $this->commands([ReportCommand::class]);
        }

        $this->registerSchedule();
    }

    private function registerSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (config('argus.composer.enabled') && config('argus.composer.schedule')) {
                $this->scheduleCommand(
                    $schedule,
                    'argus:report --ecosystem=composer',
                    (string) config('argus.composer.schedule'),
                );
            }

            if (config('argus.npm.enabled') && config('argus.npm.schedule')) {
                $this->scheduleCommand(
                    $schedule,
                    'argus:report --ecosystem=npm',
                    (string) config('argus.npm.schedule'),
                );
            }
        });
    }

    private function scheduleCommand(Schedule $schedule, string $command, string $frequency): void
    {
        $event = $schedule->command($command)->withoutOverlapping();

        match ($frequency) {
            'hourly' => $event->hourly(),
            'weekly' => $event->weekly(),
            default  => $event->daily(),
        };
    }
}
