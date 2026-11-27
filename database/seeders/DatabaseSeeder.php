<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Prompt 05 (TEN-07): three demo schools in the local multi-database environment. Identities are created
        // with `php artisan identity:create-user` (Prompt 06); no default account or password is ever seeded.
        if (app()->isLocal()) {
            $this->call(DemoTenantSeeder::class);
        }
    }
}
