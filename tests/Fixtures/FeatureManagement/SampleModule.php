<?php

declare(strict_types=1);

namespace Tests\Fixtures\FeatureManagement;

use App\Modules\FeatureManagement\Preview\PendingItemsProvider;
use App\Modules\Identity\Models\SchoolUser;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * A sample module that exists ONLY in the test suite (Prompt 08 §12, §33.6 "feature-state tests: inactive and read-only
 * modules block new transactions server-side"). It belongs to the real catalog entry `library` and has:
 *   - its own table in the school database (p08_sample_loans), so "data is never deleted" can be counted;
 *   - a read route and a write route behind feature:library,read / feature:library,write;
 *   - a PendingItemsProvider (loans with status "pending") and a feature-aware job (SampleLoanJob).
 */
final class SampleModule
{
    public const FEATURE = 'library';

    public const TABLE = 'p08_sample_loans';

    public static function db(): Connection
    {
        return (new SchoolUser)->getConnection();
    }

    /** Creates the module's table in the resolved school (idempotent). */
    public static function install(): void
    {
        if (! self::db()->getSchemaBuilder()->hasTable(self::TABLE)) {
            self::db()->getSchemaBuilder()->create(self::TABLE, function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->string('title', 120);
                $table->string('status', 16);
                $table->string('cancel_reason', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public static function add(string $title, string $status = 'returned'): string
    {
        $id = (string) Str::ulid();
        self::db()->table(self::TABLE)->insert(['id' => $id, 'title' => $title, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public static function count(): int
    {
        return self::db()->table(self::TABLE)->count();
    }

    /** Routes as a real module would declare them. The school is already resolved by the test (no identity chain). */
    public static function routes(): void
    {
        Route::middleware(['web', 'feature:'.self::FEATURE.',read'])->get('/_p08/loans', fn () => response()->json(['loans' => self::count()]));
        Route::middleware(['web', 'feature:'.self::FEATURE.',write'])->post('/_p08/loans', function (Request $request) {
            return response()->json(['id' => self::add((string) $request->input('title', 'Book'))], 201);
        });
        Route::middleware(['web', 'feature:'.self::FEATURE.',read'])->get('/_p08/loans/print', fn () => response('Printable list of '.self::count().' loans'));
    }

    public static function registerPendingItems(): void
    {
        app()->tag([SamplePendingItems::class], PendingItemsProvider::TAG);
    }
}
