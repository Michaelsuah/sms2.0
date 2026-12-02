<?php

declare(strict_types=1);

namespace App\Modules\Registry\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Models\CentralUser;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;

/**
 * Server-side authority for every registry and governance-assignment change (§8.5 "only AfroLandTech platform
 * administrators create, edit and deactivate", §8.6.4, §16.3). Checked inside the actions, not only on routes, so no
 * other path can skip it: platform domain + permission + feature state (write). Console actors exist only for
 * commands run on the server.
 */
final class RegistryAuthority
{
    public const REGISTRY = 'registry.manage';

    public const ASSIGNMENTS = 'governance.users_manage';

    /**
     * The only artisan commands that may act on the registry without a signed-in user (code review C10-2, security
     * review S10-2). runningConsoleCommand() reads the command line of THIS process, so a queue worker, the scheduler
     * or tinker never qualifies, and tests/Arch/RegistryConsoleActorTest.php keeps console actors inside
     * app/Modules/Registry/Console and the tests. The testing environment is allowed for the test suite and its
     * concurrency child processes.
     */
    public const CONSOLE_COMMANDS = ['registries:import-counties'];

    public static function consoleActorAllowed(string $command): bool
    {
        $app = app();
        if (! $app->runningInConsole()) {
            return false;
        }
        if ($app->environment('testing')) {
            return true;
        }

        return in_array($command, self::CONSOLE_COMMANDS, true) && $app->runningConsoleCommand($command);
    }

    private const FEATURES = [self::REGISTRY => 'platform.geography', self::ASSIGNMENTS => 'governance.assignments'];

    /** Prompt 12: what a provisioning actor needs instead of registry.manage, and the only change it may make. */
    public const PROVISION = 'tenant.provision';

    public const SCHOOL_REGISTRATION = 'school_registration';

    public function __construct(private readonly Permissions $permissions, private readonly FeatureGate $features) {}

    public function require(RegistryActor $actor, string $permission, ?string $operation = null): void
    {
        if ($actor->provisioning) {
            if ($operation !== self::SCHOOL_REGISTRATION || $actor->user === null || $actor->user->domain !== 'platform'
                || ! $this->permissions->has($actor->user, self::PROVISION)
                || ! $this->features->allows('platform.tenancy', FeatureAction::Write->value)
                || ! $this->features->allows('platform.geography', FeatureAction::Write->value)) {
                throw new AuthorizationException('Provisioning can only register the school of an approved onboarding record, by a holder of tenant.provision.');
            }

            return;
        }

        if ($actor->user === null) {
            if (! self::consoleActorAllowed($actor->console)) {
                throw new LogicException('A console registry actor is only possible in an allow-listed artisan command.');
            }

            return;
        }

        if (! $this->allows($actor->user, $permission, FeatureAction::Write)) {
            throw new AuthorizationException('Only an AfroLandTech platform administrator with the right permission can do this.');
        }
    }

    public function allows(CentralUser $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        return $user->domain === 'platform'
            && $this->permissions->has($user, $permission)
            && $this->features->allows(self::FEATURES[$permission], $action->value);
    }
}
