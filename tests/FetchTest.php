<?php

namespace LHDev\LotoRo\Tests;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use LHDev\LotoRo\Models\LotoRoDraw;
use LHDev\LotoRo\Models\LotoRoResult;

class FetchTest extends TestCase
{
    public function test_it_requests_only_the_months_in_the_period(): void
    {
        $this->fakeSource();

        $this->artisan('lotoro:fetch', [
            '--type' => '649', '--from-year' => '2019', '--from-month' => '11', '--to-year' => '2020', '--to-month' => '2',
        ])->assertSuccessful()->run();

        $this->assertSame(['2019-11', '2019-12', '2020-1', '2020-2'], $this->requestedMonths());
    }

    public function test_it_stops_when_the_period_ends_in_december(): void
    {
        $this->fakeSource();

        $this->artisan('lotoro:fetch', [
            '--type' => '649', '--from-year' => '2020', '--from-month' => '11', '--to-year' => '2020', '--to-month' => '12',
        ])->assertSuccessful()->run();

        $this->assertSame(['2020-11', '2020-12'], $this->requestedMonths());
    }

    public function test_it_does_not_request_future_months(): void
    {
        $this->fakeSource();
        $year = date('Y');

        $this->artisan('lotoro:fetch', [
            '--type' => '540', '--from-year' => $year, '--from-month' => date('n'), '--to-year' => (string)($year + 1), '--to-month' => '12',
        ])->assertSuccessful()->run();

        $this->assertSame([date('Y-n')], $this->requestedMonths());
    }

    public function test_it_keeps_both_draws_of_the_same_date(): void
    {
        $this->fakeSource();
        $this->fetchMonth('649', 2024, 3);

        $draws = LotoRoDraw::where('draw_date', '2024-03-10')->orderBy('special')->get();

        $this->assertSame(['39,8,31,9,20,24', '10,4,3,12,1,39'], $draws->pluck('numbers')->all());
        $this->assertSame([false, true], $draws->pluck('special')->all());
    }

    public function test_fetching_twice_does_not_duplicate_the_data(): void
    {
        $this->fakeSource();
        $this->fetchMonth('649', 2024, 3);
        $results = LotoRoResult::count();
        $this->fetchMonth('649', 2024, 3);

        $this->assertSame(10, LotoRoDraw::count());
        $this->assertSame($results, LotoRoResult::count());
    }

    public function test_it_reports_the_months_that_failed(): void
    {
        Http::fake(fn($request) => $request['select-month'] == 1
            ? Http::response('', 500)
            : Http::response(self::fixture('649-2024-03')));

        $this->artisan('lotoro:fetch', [
            '--type' => '649', '--from-year' => '2024', '--from-month' => '1', '--to-year' => '2024', '--to-month' => '2',
        ])->expectsOutputToContain('could not be fetched for: 2024-01')->assertFailed()->run();

        $this->assertSame(10, LotoRoDraw::count());

        $this->login()->postJson('/lotoro-649?from-year=2024&from-month=1&to-year=2024&to-month=2')
            ->assertStatus(502)
            ->assertJson(['draws' => 10, 'failed' => ['2024-01']]);
    }

    public function test_the_fetch_routes_require_authentication(): void
    {
        $this->fakeSource();
        Route::get('/login', fn() => '')->name('login');

        foreach(['/lotoro-649', '/lotoro-540'] as $path) {
            $url = $path.'?from-year=2024&from-month=3&to-year=2024&to-month=3';

            $this->postJson($url)->assertUnauthorized();
            $this->post($url)->assertRedirect('/login');
        }

        Http::assertNothingSent();

        $this->login()->postJson($url)->assertOk()->assertJson(['draws' => 10, 'failed' => []]);
    }

    public function test_the_fetch_routes_do_not_accept_get_requests(): void
    {
        Http::preventStrayRequests();
        $this->login();

        $this->get('/lotoro-649')->assertMethodNotAllowed();
        $this->get('/lotoro-540')->assertMethodNotAllowed();
    }

    public function test_the_fetch_routes_require_a_csrf_token(): void
    {
        $this->fakeSource();
        $this->login();
        $this->app['env'] = 'production'; // Laravel skips the CSRF check while testing

        $period = ['from-year' => 2024, 'from-month' => 3, 'to-year' => 2024, 'to-month' => 3];

        $this->post('/lotoro-649', $period)->assertStatus(419);
        Http::assertNothingSent();

        $this->withSession(['_token' => 'secret'])
            ->post('/lotoro-649', [...$period, '_token' => 'secret'])
            ->assertOk()
            ->assertJson(['draws' => 10]);
        $this->assertSame(['2024-3'], $this->requestedMonths());
    }

    public function test_the_published_routes_have_the_same_protection(): void
    {
        $stub = file_get_contents(__DIR__.'/../stubs/routes/lotoro_routes.stub');
        $routes = file_get_contents(__DIR__.'/../routes/web.php');
        $code = fn(string $source) => array_values(preg_grep('/^\s*(Route|\})/', explode("\n", $source)));

        $this->assertSame($code($routes), $code($stub));
    }

    public function test_it_rejects_invalid_input(): void
    {
        Http::preventStrayRequests();

        $this->artisan('lotoro:fetch')->assertFailed()->run();
        $this->artisan('lotoro:fetch', ['--type' => '649', '--from-month' => '13'])->assertFailed()->run();

        $this->login();
        $this->postJson('/lotoro-649?from-year=abc')->assertStatus(422);
        $this->postJson('/lotoro-649?from-year=2024&to-year=2023')->assertStatus(422);
    }
}
