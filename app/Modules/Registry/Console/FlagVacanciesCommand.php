<?php

declare(strict_types=1);

namespace App\Modules\Registry\Console;

use App\Modules\Registry\Assignments\VacancyDetector;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Flags unfilled governance assignments to AfroLandTech (§8.6.4, GOV-01). Scheduled daily. The flag is a warning in
 * the application log (read by monitoring), an audit event, and the list on the governance assignment screen. Sending
 * it to people through the Notification Engine (built in Prompt 18) is not wired yet: recorded as follow-up P18-F2.
 */
final class FlagVacanciesCommand extends Command
{
    protected $signature = 'registries:flag-vacancies';

    protected $description = 'Flag districts without a DEO and counties without a County Education Officer (§8.6.4)';

    public function handle(VacancyDetector $detector, AuditLogger $audit): int
    {
        $vacancies = $detector->vacancies();

        if ($vacancies === []) {
            $this->info('No vacant district or county assignments.');

            return self::SUCCESS;
        }

        $codes = array_map(fn (array $v) => $v['level'].' '.$v['code'], $vacancies);
        Log::warning('governance.vacancies', ['count' => count($vacancies), 'posts' => $codes]);
        $audit->record('governance.vacancies_flagged', null, after: ['count' => count($vacancies), 'posts' => $codes], domain: AuditDomain::Platform);
        $this->table(['Level', 'Code', 'Name', 'Acting cover until'], array_map(fn (array $v) => [$v['level'], $v['code'], $v['name'], $v['acting_until'] ?? '—'], $vacancies));

        return self::SUCCESS;
    }
}
