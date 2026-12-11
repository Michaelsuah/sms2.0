<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;
use Tests\Support\DropsProvisionedSchools;

abstract class TestCase extends BaseTestCase
{
    use DropsProvisionedSchools;

    /**
     * Refuse to run against anything but a testing database. Cached configuration ignores the values forced in
     * phpunit.xml, so it is refused too. This runs before any database trait can touch data.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        if ($app->configurationIsCached()) {
            throw new RuntimeException('Tests refused: configuration is cached. Run php artisan config:clear first.');
        }

        $database = $app->make('db')->connection()->getDatabaseName();

        if (! str_starts_with($database, 'alt_central_testing')) {
            throw new RuntimeException("Tests refused: {$database} is not a testing database. Use make test.");
        }

        // Prompt 04 (ADR 0006): a fresh sensitive-field key for every test run. No key is ever committed.
        $app['config']->set('alt.encryption.field_key', 'base64:'.base64_encode(random_bytes(32)));

        return $app;
    }
}
