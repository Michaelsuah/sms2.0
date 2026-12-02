<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Console;

use App\Modules\Identity\Activation\AccountActivations;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\Onboarding\Models\OnboardingStatus;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Illuminate\Console\Command;

/**
 * Sends a new invitation to the first School Administrator of a provisioned school whose link expired before they
 * activated (runbook "Onboard a school", step 9). Server operators only; needs a reason; audited in the platform log
 * and, through the activation record, in the school's log. Refuses once the account has activated.
 */
final class ReinviteAdministratorCommand extends Command
{
    protected $signature = 'onboarding:reinvite {code : The school\'s 8-digit code} {--reason= : Why a new invitation is sent (required)}';

    protected $description = 'Send a new single-use invitation to a provisioned school\'s first administrator who has not activated yet';

    public function handle(TenantDatabaseResolver $resolver, AccountActivations $activations, AuditLogger $audit): int
    {
        $reason = trim((string) $this->option('reason'));
        if (mb_strlen($reason) < 10) {
            $this->error('Give --reason (at least 10 characters).');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('school_code', (string) $this->argument('code'))->first();
        $record = $tenant === null ? null : OnboardingRecord::query()->where('tenant_id', $tenant->id)->first();
        if ($tenant === null || $record === null || $record->status !== OnboardingStatus::Provisioned) {
            $this->error('No provisioned onboarding record has that school code.');

            return self::FAILURE;
        }

        $sent = $resolver->run($tenant, ResolutionPurpose::Provisioning, function () use ($record, $activations) {
            $user = SchoolUser::query()->where('email', mb_strtolower((string) $record->admin_email))->first();
            if ($user === null || ! $user->activationRequired()) {
                return null;
            }

            return $activations->issue($user, AccountActivations::INVITATION, AuditActor::system('Console: onboarding:reinvite'));
        });

        if ($sent === null) {
            $this->error('The first administrator has already activated the account (or no longer exists). Use the normal password reset instead.');

            return self::FAILURE;
        }

        $audit->record('onboarding.administrator_reinvited', $record, reason: $reason, tenant: $tenant->tenantKey(), actor: AuditActor::system('Console: onboarding:reinvite'));
        $this->info($sent ? 'A new invitation was sent. Earlier links no longer work.' : 'The account has no email address: nothing was sent.');

        return $sent ? self::SUCCESS : self::FAILURE;
    }
}
