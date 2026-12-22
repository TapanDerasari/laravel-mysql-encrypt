<?php

namespace TapanDerasari\MysqlEncrypt\Providers;

use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use TapanDerasari\MysqlEncrypt\Support\ColumnListing;
use TapanDerasari\MysqlEncrypt\Traits\ValidatesEncrypted;

class LaravelServiceProvider extends ServiceProvider
{
    use ValidatesEncrypted;

    /**
     * {@inheritdoc}
     */
    public function boot()
    {
        $this->publishes([
            __DIR__ . '/../../config/config.php' => config_path('mysql-encrypt.php'),
        ], 'config');

        $this->addValidators();

        Event::listen(MigrationsStarted::class, fn () => $this->app->make(ColumnListing::class)->disable());
        Event::listen(MigrationsEnded::class, fn () => $this->app->make(ColumnListing::class)->enable());
    }

    /**
     * {@inheritdoc}
     */
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/config.php', 'mysql-encrypt');

        // Scoped, so queue workers and Octane start each job or request with fresh columns.
        $this->app->scoped(ColumnListing::class);
    }
}
