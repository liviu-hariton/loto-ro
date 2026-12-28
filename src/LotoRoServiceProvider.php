<?php

namespace LHDev\LotoRo;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use LHDev\LotoRo\Commands\FetchLotoRo;
use LHDev\LotoRo\Commands\ExportLotoRo;
use LHDev\LotoRo\Commands\InstallLotoRo;

class LotoRoServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Merge the default config
        $this->mergeConfigFrom(__DIR__.'/../config/lotoro.php', 'lotoro');
    }

    public function boot()
    {
        // Publish the config file
        $this->publishes([
            __DIR__.'/../config/lotoro.php' => config_path('lotoro.php'),
        ], 'loto-ro-config');

        // Publish migrations and register commands
        if($this->app->runningInConsole()) {
            $this->publishes($this->unpublishedMigrations(), 'loto-ro-migrations');

            $this->commands([
                FetchLotoRo::class,
                ExportLotoRo::class,
                InstallLotoRo::class
            ]);
        }

        // Check user configuration for route registration
        if(config('lotoro.register_routes', true)) {
            Route::middleware(config('lotoro.middleware', []))
                ->group(fn() => $this->loadRoutesFrom(__DIR__.'/../routes/web.php'));
        } else {
            // If user published routes, load them instead
            $routesPath = base_path('routes/lotoro_routes.php');
            if (file_exists($routesPath)) {
                $this->loadRoutesFrom($routesPath);
            }
        }
    }

    /**
     * The migrations that are not in the application yet, with the current date in their target name.
     * The published ones are skipped, no matter what date they have, because the user might have customized them.
     *
     * @return array<string, string>
     */
    private function unpublishedMigrations(): array
    {
        $paths = [];

        foreach(File::glob(__DIR__.'/../database/migrations/*.php') as $index => $source) {
            $name = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($source));

            if(File::glob(database_path('migrations/*_'.$name)) === []) {
                // one second apart, to keep their order
                $paths[$source] = database_path('migrations/'.now()->addSeconds($index)->format('Y_m_d_His').'_'.$name);
            }
        }

        return $paths;
    }
}
