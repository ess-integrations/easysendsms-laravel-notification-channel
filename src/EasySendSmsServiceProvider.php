<?php

declare(strict_types=1);

namespace EasySendSms\Laravel;

use Illuminate\Support\ServiceProvider;

final class EasySendSmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/easysendsms.php', 'easysendsms');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/easysendsms.php' => config_path('easysendsms.php'),
            ], 'easysendsms-config');
        }
    }
}
