<?php

declare(strict_types=1);

namespace App\Modules\Registry\Console;

use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Codes\RegistryRefused;
use App\Modules\Registry\Models\Country;
use App\Modules\Registry\Models\County;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads counties in the order AfroLandTech specifies (§8.5 "the initial county list is loaded in the order AfroLandTech
 * specifies so that the intended codes are produced", GEO-01, EV-05). Codes are generated in FILE ORDER through
 * RegistryService (locked counter, audit); nobody types them.
 *
 * File: UTF-8 CSV with a header row "name" and an optional "expected_code" column. Lines starting with # are comments.
 * When expected_code is given, every generated code must equal it, otherwise NOTHING is imported (one transaction):
 * this is how AfroLandTech confirms "06 = Bong County" before the list is committed. Names that already exist are
 * refused (re-run on a fresh registry, or remove them from the file).
 *
 * A file marked "# ALT-EXAMPLE-ONLY" (database/seeders/data/counties.example.csv) is refused outside local and testing:
 * the example is not an official list (EV-05).
 */
final class ImportCountiesCommand extends Command
{
    protected $signature = 'registries:import-counties {file : CSV file, in the order AfroLandTech specifies} {--country=LR : Country code} {--dry-run : Check the file and show the codes it would produce, then roll back}';

    protected $description = 'Import counties in file order; codes follow that order (§8.5, EV-05)';

    public const EXAMPLE_MARKER = '# ALT-EXAMPLE-ONLY';

    public function handle(RegistryService $registry): int
    {
        $path = (string) $this->argument('file');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('The file cannot be read.');

            return self::FAILURE;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];
        if (in_array(self::EXAMPLE_MARKER, array_map('trim', $lines), true) && ! app()->environment(['local', 'testing'])) {
            $this->error('This is the EXAMPLE county file. It is not an official list (EV-05) and is refused outside local and testing.');

            return self::FAILURE;
        }

        try {
            $rows = $this->parse($lines);
        } catch (RegistryRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $country = Country::query()->where('code', (string) $this->option('country'))->first();
        if ($country === null) {
            $this->error('Unknown country code.');

            return self::FAILURE;
        }

        $existing = County::query()->where('country_id', $country->id)->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all();
        foreach ($rows as $row) {
            if (in_array(mb_strtolower($row['name']), $existing, true)) {
                $this->error("County \"{$row['name']}\" is already in the registry. Nothing was imported.");

                return self::FAILURE;
            }
        }

        $this->warn('AfroLandTech-maintained registry: county codes follow the order of this file. The official county list is not yet verified (EV-05).');
        $actor = RegistryActor::console('registries:import-counties');
        $created = [];

        try {
            DB::connection('central')->transaction(function () use ($rows, $registry, $actor, $country, &$created) {
                foreach ($rows as $i => $row) {
                    $result = $registry->registerCounty($actor, $row['name'], $country->code);
                    $code = $result->record->code;
                    if ($row['expected_code'] !== null && $row['expected_code'] !== $code) {
                        throw new RegistryRefused('Row '.($i + 1)." ({$row['name']}) would receive code {$code}, not the expected {$row['expected_code']}. Nothing was imported.");
                    }
                    $created[] = [$code, $row['name']];
                    foreach ($result->warnings as $warning) {
                        $this->warn($warning);
                    }
                }

                if ($this->option('dry-run')) {
                    throw new DryRun;
                }
            });
        } catch (DryRun) {
            $this->table(['Code', 'County'], $created);
            $this->info('Dry run: nothing was imported.');

            return self::SUCCESS;
        } catch (RegistryRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Code', 'County'], $created);
        $this->info(count($created).' counties imported in file order.');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{name: string, expected_code: ?string}>
     */
    private function parse(array $lines): array
    {
        $data = array_values(array_filter($lines, fn (string $l) => trim($l) !== '' && ! str_starts_with(ltrim($l), '#')));
        if ($data === []) {
            throw new RegistryRefused('The file has no header row.');
        }

        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), str_getcsv(preg_replace('/^\xEF\xBB\xBF/', '', $data[0]) ?? '', ',', '"', ''));
        $nameAt = array_search('name', $header, true);
        $codeAt = array_search('expected_code', $header, true);
        if ($nameAt === false) {
            throw new RegistryRefused('The header row must contain a "name" column.');
        }

        $rows = [];
        $seen = [];
        foreach (array_slice($data, 1) as $n => $line) {
            $cells = str_getcsv($line, ',', '"', '');
            $name = trim((string) ($cells[$nameAt] ?? ''));
            $code = $codeAt === false ? null : trim((string) ($cells[$codeAt] ?? ''));
            if ($name === '') {
                throw new RegistryRefused('Row '.($n + 1).' has no county name.');
            }
            if ($code !== null && $code !== '' && preg_match('/^\d{2}$/', $code) !== 1) {
                throw new RegistryRefused('Row '.($n + 1).': expected_code must be 2 digits, for example 06.');
            }
            if (isset($seen[mb_strtolower($name)])) {
                throw new RegistryRefused("County \"{$name}\" appears twice in the file.");
            }
            $seen[mb_strtolower($name)] = true;
            $rows[] = ['name' => $name, 'expected_code' => $code === '' ? null : $code];
        }

        if ($rows === []) {
            throw new RegistryRefused('The file has no counties.');
        }

        return $rows;
    }
}
