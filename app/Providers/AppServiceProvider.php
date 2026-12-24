<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use App\Services\Smtp\NativeSmtpConnectionFactory;
use App\Services\Smtp\SmtpConnectionFactory;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmtpConnectionFactory::class, NativeSmtpConnectionFactory::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        config(['excel.transactions.handler' => 'null']);
    }
}
