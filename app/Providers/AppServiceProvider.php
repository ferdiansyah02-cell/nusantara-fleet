<?php

namespace App\Providers;

use App\Contracts\NotificationChannelInterface;
use App\Services\WhatsAppGatewayService;
use App\Support\Testing\RunTestSuiteCommand;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Mendaftarkan binding layanan aplikasi.
     *
     * @return void
     */
    public function register(): void
    {
        $this->app->bind(NotificationChannelInterface::class, WhatsAppGatewayService::class);
    }

    /**
     * Memaksa skema HTTPS pada environment production dan mendaftarkan fallback command test.
     *
     * @return void
     */
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        if (
            $this->app->runningInConsole()
            && ! class_exists(\NunoMaduro\Collision\Adapters\Laravel\Commands\TestCommand::class)
        ) {
            $this->commands([RunTestSuiteCommand::class]);
        }
    }
}
