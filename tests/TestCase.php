<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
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

        return $app;
    }
}
