<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use RuntimeException;

/**
 * Production guard for schema-changing commands (CLAUDE.md rule 8, governance rule 7, Prompt 05 task 6).
 *
 * In production a command refuses to run unless it is given an authorization record written by AfroLandTech in
 * docs/decisions/deployments/ that names the command. Prompt 43 fixes the record format and the full runbook;
 * until then this guard only accepts an existing, non-empty record file inside that folder that names the command.
 * In local, testing, development and staging the guard does nothing; every other environment counts as production.
 * Binding a record to a date or a release so it cannot be reused is part of the Prompt 43 record format.
 */
final class DeploymentAuthorization
{
    public const NON_PRODUCTION = ['local', 'testing', 'development', 'staging'];

    public static function assertAuthorized(string $command, ?string $record): void
    {
        // Fail closed (security review S-6): only the named non-production environments skip the guard. Any other
        // value of APP_ENV ("prod", "live", a typo) is treated as production.
        if (app()->environment(self::NON_PRODUCTION)) {
            return;
        }

        $folder = realpath(base_path((string) config('alt.tenancy.deployment_authorizations_path')));
        $file = $record === null || $record === '' ? false : realpath(base_path($record));

        if ($folder === false || $file === false || ! str_starts_with($file, $folder.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            throw new RuntimeException("{$command} refuses to run in production without an AfroLandTech authorization record in docs/decisions/deployments/ (--authorization=).");
        }

        $contents = (string) file_get_contents($file);

        if (trim($contents) === '' || ! str_contains($contents, $command)) {
            throw new RuntimeException("The authorization record does not authorize {$command}.");
        }
    }
}
