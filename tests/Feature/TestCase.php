<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\FlipbookServiceProvider;
use FlipbookKit\Tests\Support\TemporaryFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;

/** Runs in a small Laravel application, on the database named by FLIPBOOK_TEST_DB. */
abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    use RefreshDatabase;
    use TemporaryFiles;

    protected function getPackageProviders($app): array
    {
        return [FlipbookServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $name = getenv('FLIPBOOK_TEST_DB') ?: 'sqlite';
        $server = ['host' => $name, 'database' => getenv('FLIPBOOK_TEST_SCHEMA') ?: 'flipbook', 'password' => 'flipbook', 'prefix' => ''];
        $app['config']->set('app.key', str_repeat('k', 32));
        $app['config']->set('database.default', 'flipbook_test');
        $app['config']->set('database.connections.flipbook_test', match ($name) {
            'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'mysql', 'mariadb' => $server + ['driver' => $name, 'username' => 'root', 'charset' => 'utf8mb4', 'strict' => true,
                'collation' => $name === 'mysql' ? 'utf8mb4_0900_ai_ci' : 'utf8mb4_unicode_ci'],
            'pgsql' => $server + ['driver' => 'pgsql', 'username' => 'postgres', 'charset' => 'utf8', 'search_path' => 'public'],
        });
    }
}
