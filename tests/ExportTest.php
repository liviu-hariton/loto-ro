<?php

namespace LHDev\LotoRo\Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class ExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->useStoragePath(sys_get_temp_dir().'/lotoro-tests-'.getmypid());

        $this->fakeSource();
        $this->fetchMonth('649', 1998, 1);
        $this->fetchMonth('540', 2024, 3);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(sys_get_temp_dir().'/lotoro-tests-'.getmypid());

        parent::tearDown();
    }

    public function test_the_command_saves_the_requested_format(): void
    {
        $this->artisan('lotoro:export', ['--format' => 'CSV'])->assertSuccessful()->run();
        $this->artisan('lotoro:export', ['--format' => 'JSON'])->assertSuccessful()->run();

        $csv = File::lines(storage_path('app/exports/lotoro_data.csv'));
        $this->assertStringStartsWith('"Draw Date",Numbers,Category', $csv->first());
        $this->assertSame('1998-01-04,"17,23,5,35,34,24","I (6/6)",11,36669.0941,0,,6/49,0', $csv->get(1));

        $this->assertCount(14, File::json(storage_path('app/exports/lotoro_data.json')));
    }

    public function test_the_command_prints_only_the_data_in_view_mode(): void
    {
        Artisan::call('lotoro:export', ['--mode' => 'view', '--type' => '540']);
        $draws = json_decode(Artisan::output(), true);

        $this->assertCount(10, $draws);
        $this->assertSame(['5/40'], array_values(array_unique(array_column($draws, 'draw_type'))));
    }

    public function test_the_endpoint_delivers_each_mode(): void
    {
        $this->get('/lotoro-export')->assertDownload('lotoro_data.json');
        $this->get('/lotoro-export?format=CSV')->assertDownload('lotoro_data.csv');
        $this->get('/lotoro-export?mode=view&to-year=1998')->assertOk()->assertJsonCount(4)->assertJsonPath('0.total_prize', 1410243.4298);
    }

    public function test_the_endpoint_does_not_write_files(): void
    {
        $this->get('/lotoro-export?mode=save')->assertStatus(422);
        $this->get('/lotoro-export?mode=view')->assertOk();
        $this->get('/lotoro-export')->assertOk();

        $this->assertDirectoryDoesNotExist(storage_path('app/exports'));
    }

    public function test_invalid_options_are_rejected(): void
    {
        $this->get('/lotoro-export?format=xml')->assertStatus(422);
        $this->get('/lotoro-export?mode=print')->assertStatus(422);
        $this->get('/lotoro-export?from-month=13')->assertStatus(422);

        $this->artisan('lotoro:export', ['--format' => 'xml'])->assertFailed()->run();
        $this->artisan('lotoro:export', ['--mode' => 'print'])->assertFailed()->run();
    }
}
