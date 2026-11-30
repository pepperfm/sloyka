<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fail closed on missing connection parameters at native connection creation.
        \Illuminate\Support\Facades\DB::extend('pgsql', static function (array $config, string $name) {
            foreach (['host', 'port', 'database', 'username', 'password'] as $key) {
                if (!is_scalar($config[$key] ?? null) || (string) $config[$key] === '') {
                    throw new \InvalidArgumentException('Missing PostgreSQL configuration: ' . $key);
                }
            }

            return app(\Illuminate\Database\Connectors\ConnectionFactory::class)->make($config, $name);
        });
    }
}
