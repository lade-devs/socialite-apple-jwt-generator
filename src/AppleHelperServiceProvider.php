<?php

namespace LadeDevs\Apple;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use LadeDevs\Apple\Console\Commands\AppleKeyGenerate;

class AppleHelperServiceProvider extends ServiceProvider
{
    /**
     * The Artisan commands provided by this package.
     *
     * @var array<int, class-string>
     */
    protected array $commands = [
        AppleKeyGenerate::class,
    ];

    /**
     * Bootstrap any package services.
     */
    public function boot(): void
    {
        $this->commands($this->commands);
        $this->registerScheduler();
    }

    /**
     * Register any package services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Register the package's scheduled tasks directly on the application scheduler.
     *
     * Uses callAfterResolving so this works with deferred service providers and
     * avoids the tight coupling that comes from extending App\Console\Kernel.
     */
    protected function registerScheduler(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('socialite:apple --refresh')
                ->everyMinute()
                ->when(function (): bool {
                    $intervalDays = config('services.apple.refresh_token_interval_days');
                    $updatedAt    = config('services.apple.client_secret_updated_at');

                    if (! $intervalDays || ! $updatedAt) {
                        return false;
                    }

                    return (((int) $intervalDays * 86400) + (int) $updatedAt) < time();
                })
                ->appendOutputTo(storage_path('logs/schedule.log'));
        });
    }
}
