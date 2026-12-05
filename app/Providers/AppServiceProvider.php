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
        // Ensure persistent deploy-safe SQLite database exists for both web & artisan CLI
        if (config('database.default') === 'sqlite') {
            $dbPath = config('database.connections.sqlite.database');
            $persistentPath = storage_path('app/touchstains.sqlite');
            if ($dbPath === $persistentPath && (!file_exists($persistentPath) || filesize($persistentPath) === 0)) {
                $dir = dirname($persistentPath);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $legacy = database_path('database.sqlite');
                $default = database_path('database.sqlite.default');
                if (file_exists($legacy) && filesize($legacy) > 0) {
                    @copy($legacy, $persistentPath);
                } elseif (file_exists($default) && filesize($default) > 0) {
                    @copy($default, $persistentPath);
                } else {
                    @touch($persistentPath);
                }
                @chmod($persistentPath, 0664);
            }
        }
    }
}
