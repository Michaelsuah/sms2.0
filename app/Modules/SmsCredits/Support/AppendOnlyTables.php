<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Database-level append-only protection for commercial records (SMS-01, §12.5 "entries are append-only and are never
 * edited"; same layer as audit_events, ADR 0005): BEFORE UPDATE and BEFORE DELETE triggers raise an error, so even a raw
 * query through the application user cannot change a ledger row. The models add the AppendOnly trait on top.
 */
final class AppendOnlyTables
{
    /** @param list<string> $tables */
    public static function protect(string $connection, array $tables): void
    {
        $db = DB::connection($connection);
        foreach ($tables as $table) {
            if (preg_match('/^[a-z_]{1,48}$/', $table) !== 1) {
                throw new LogicException('Unexpected table name.');
            }
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = $table.'_no_'.strtolower($operation);
                $db->unprepared("DROP TRIGGER IF EXISTS {$name}");
                $db->unprepared(<<<SQL
                    CREATE TRIGGER {$name} BEFORE {$operation} ON {$table} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'
                    SQL);
            }
        }
    }
}
