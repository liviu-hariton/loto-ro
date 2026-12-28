<?php

namespace LHDev\LotoRo\Tests;

use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use LHDev\LotoRo\LotoRoServiceProvider;

class PublishMigrationsTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir().'/lotoro-migrations-'.getmypid();
        File::ensureDirectoryExists($this->path.'/migrations');
        $this->app->useDatabasePath($this->path);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);

        parent::tearDown();
    }

    /**
     * @return string[] The names of the files that would be published
     */
    private function publishable(): array
    {
        unset(ServiceProvider::$publishGroups['loto-ro-migrations']);
        (new LotoRoServiceProvider($this->app))->boot();

        return array_map(basename(...), array_values(ServiceProvider::pathsToPublish(null, 'loto-ro-migrations')));
    }

    public function test_a_new_application_gets_all_the_migrations_in_order(): void
    {
        $names = $this->publishable();
        $sorted = $names;
        sort($sorted);

        $this->assertCount(2, $names);
        $this->assertSame($names, $sorted);
        $this->assertStringEndsWith('_create_lotoro_tables.php', $names[0]);
        $this->assertStringStartsWith(date('Y_m_d_'), $names[0]);
    }

    public function test_an_existing_application_gets_only_the_missing_migrations(): void
    {
        File::put($this->path.'/migrations/2025_03_01_101010_create_lotoro_tables.php', '<?php');

        $names = $this->publishable();

        $this->assertCount(1, $names);
        $this->assertStringEndsWith('_add_special_to_lotoro_draws_table.php', $names[0]);
    }
}
