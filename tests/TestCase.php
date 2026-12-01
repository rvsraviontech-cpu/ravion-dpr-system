<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Validate and isolate the testing environment before
     * Laravel initializes database testing traits.
     */
    protected function setUpTraits()
    {
        $this->ensureSafeTestingDatabase();

        $this->isolateTestingServices();

        return parent::setUpTraits();
    }

    /**
     * Isolate filesystem and outbound HTTP operations.
     */
    private function isolateTestingServices(): void
    {
        Storage::fake('local');

        Storage::fake('public');

        Storage::fake('s3');

        Http::preventStrayRequests();
    }

    /**
     * Prevent automated tests from accidentally refreshing
     * the normal Ravion ERP database.
     */
    private function ensureSafeTestingDatabase(): void
    {
        $expectedDatabase = 'ravion_dpr_testing';
        $expectedUsername = 'ravion_test_user';
        $expectedHost = '127.0.0.1';
        $expectedPort = '3306';

        if (! $this->app->environment('testing')) {
            throw new RuntimeException(
                'TEST SAFETY: Application environment must be testing.'
            );
        }

        $config = $this->app->make('config');

        if ($config->get('database.default') !== 'mysql') {
            throw new RuntimeException(
                'TEST SAFETY: Default database connection must be mysql.'
            );
        }

        $connectionConfig = $config->get(
            'database.connections.mysql',
            []
        );

        if (($connectionConfig['driver'] ?? null) !== 'mysql') {
            throw new RuntimeException(
                'TEST SAFETY: Invalid database driver.'
            );
        }

        if (($connectionConfig['database'] ?? null) !== $expectedDatabase) {
            throw new RuntimeException(
                'TEST SAFETY: Incorrect testing database name.'
            );
        }

        if (($connectionConfig['username'] ?? null) !== $expectedUsername) {
            throw new RuntimeException(
                'TEST SAFETY: Incorrect testing database username.'
            );
        }

        if (($connectionConfig['host'] ?? null) !== $expectedHost) {
            throw new RuntimeException(
                'TEST SAFETY: Testing database must use the local host.'
            );
        }

        if ((string) ($connectionConfig['port'] ?? '') !== $expectedPort) {
            throw new RuntimeException(
                'TEST SAFETY: Incorrect testing database port.'
            );
        }

        if (! empty($connectionConfig['url'])) {
            throw new RuntimeException(
                'TEST SAFETY: Database URL overrides are not permitted.'
            );
        }

        $connection = $this->app->make('db')->connection('mysql');

        $identity = $connection->selectOne(
            'SELECT DATABASE() AS database_name,
                    CURRENT_USER() AS database_user',
            [],
            false
        );

        if (($identity->database_name ?? null) !== $expectedDatabase) {
            throw new RuntimeException(
                'TEST SAFETY: Actual connected database is incorrect.'
            );
        }

        if (
            ($identity->database_user ?? null)
            !== $expectedUsername . '@' . $expectedHost
        ) {
            throw new RuntimeException(
                'TEST SAFETY: Actual authenticated database user is incorrect.'
            );
        }
    }
}
