<?php

namespace LHDev\LotoRo\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LHDev\LotoRo\LotoRoServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [LotoRoServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        // needed by the sessions
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    /**
     * The routes that fetch data are available only to the authenticated users.
     */
    protected function login(): static
    {
        return $this->actingAs(new User());
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected static function fixture(string $name): string
    {
        return file_get_contents(__DIR__."/Fixtures/$name.html");
    }

    /**
     * Answer with the saved pages, and with a page without draws for the other months.
     */
    protected function fakeSource(): void
    {
        Http::preventStrayRequests();

        Http::fake(function(Request $request) {
            $game = str_contains($request->url(), '649_si_noroc') ? '649' : '540';
            $file = sprintf('%s-%d-%02d', $game, $request['select-year'], $request['select-month']);

            return Http::response(
                file_exists(__DIR__."/Fixtures/$file.html") ? self::fixture($file) : '<html><body></body></html>'
            );
        });
    }

    /**
     * @return string[] The requested months, as YYYY-M
     */
    protected function requestedMonths(): array
    {
        return Http::recorded()
            ->map(fn($pair) => $pair[0]['select-year'].'-'.$pair[0]['select-month'])
            ->all();
    }

    protected function fetchMonth(string $type, int $year, int $month): void
    {
        $this->artisan('lotoro:fetch', [
            '--type' => $type,
            '--from-year' => (string)$year,
            '--from-month' => (string)$month,
            '--to-year' => (string)$year,
            '--to-month' => (string)$month,
        ])->assertSuccessful()->run();
    }
}
