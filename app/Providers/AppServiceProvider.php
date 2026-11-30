<?php

namespace App\Providers;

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
        //
    }

    /**
     * Memaksa skema HTTPS pada environment production (Render Reverse Proxy).
     *
     * @return void
     */
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
