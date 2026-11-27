<?php

declare(strict_types=1);

use Tests\TestCase;

// Every test belongs to exactly one group by its directory (Prompt 03 task 2). CI runs the isolation group as its
// own step so its result is visible on its own: `php artisan test --group=isolation` / `make isolation`.
pest()->group('unit')->in('Unit');
pest()->group('arch')->in('Arch');
pest()->extend(TestCase::class)->group('feature')->in('Feature');
pest()->extend(TestCase::class)->group('acceptance')->in('Acceptance');
pest()->extend(TestCase::class)->group('isolation')->in('Isolation');
// Prompt 07 (AC6): the role × route permission matrix (tests/Authorization/matrix.php).
pest()->extend(TestCase::class)->group('authorization')->in('Authorization');
