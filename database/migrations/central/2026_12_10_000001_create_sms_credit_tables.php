<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Prompt 18 (SMS-01–SMS-05, NOT-03; §12.5, §12.6, §9.2, D-29–D-32; ADR 0023). The central SMS credit records: quantities
 * only, never message content or phone numbers (§9.2.1). Message history stays in each school's database.
 *
 * - sms_credit_accounts: one per school, plus the single AfroLandTech platform account (D18-2). The row is the lock
 *   anchor for atomic reservation; cached_balance is a convenience copy of SUM(ledger), reconciled nightly.
 * - sms_credit_ledger: append-only (triggers refuse UPDATE and DELETE). No expiry entry type exists (D-29).
 * - sms_reservations: credits held between send time and the provider's answer (ADR 0023 §3).
 * - sms_emergency_allowances: the D-31 allowance per school per academic term (D18-1).
 * - sms_platform_terms: the platform term table used when a school has no calendar term (D18-1).
 * - sms_capacity_purchases: capacity bought from the provider, entered by hand (reconciliation, §12.5).
 * - sms_provider_messages: provider message id → school and delivery, for delivery reports; no content, no number.
 * - sms_alerts: low-balance, unusual-consumption, emergency-use and platform-pool alerts for AfroLandTech.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('sms_credit_accounts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('account_type', 16)->comment('school | platform (D18-2)');
            $table->char('tenant_id', 26)->nullable()->unique()->comment('Registry reference for a school account; null for the platform account');
            $table->bigInteger('cached_balance')->default(0)->comment('Copy of SUM(sms_credit_ledger.quantity); reconciled nightly');
            $table->unsignedInteger('low_balance_threshold')->nullable()->comment('Set by the school (D18-6); null = no alert');
            $table->boolean('initial_allocation_pending')->default(false)->comment('D18-4: listed on the platform console until the first allocation');
            $table->dateTime('reconciled_at')->nullable();
            $table->string('reconcile_status', 16)->nullable()->comment('ok | mismatch');
            $table->timestamps();

            $table->unique(['account_type', 'tenant_id']);
        });

        Schema::connection('central')->create('sms_credit_ledger', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained('sms_credit_accounts')->restrictOnDelete();
            $table->char('tenant_id', 26)->nullable()->index()->comment('Reference only (school accounts)');
            $table->string('entry_type', 24)->comment('plan_allocation | topup_allocation | adjustment | consumption | refund | emergency_use | emergency_recovery (no expiry, D-29)');
            $table->bigInteger('quantity')->comment('Signed credits; balance = SUM(quantity)');
            $table->unsignedBigInteger('recovered_quantity')->nullable()->comment('emergency_recovery only: credits of this allocation that covered the negative balance');
            $table->text('reason')->nullable()->comment('Mandatory for adjustments');
            $table->string('reference', 120)->nullable()->comment('Top-up agreement or receipt reference (D-32)');
            $table->decimal('agreed_amount', 19, 4)->nullable()->comment('Top-ups: the agreed amount, recorded by hand (D-32); never computed');
            $table->char('agreed_currency', 3)->nullable();
            $table->string('source_module', 48)->nullable()->comment('Consumption: the module that raised the message');
            $table->string('billing', 24)->nullable()->comment('school | platform | platform_security');
            $table->char('message_ref', 26)->nullable()->comment('sms_messages.id in the school (or platform) store; no content');
            $table->char('reservation_id', 26)->nullable()->index();
            $table->char('related_entry_id', 26)->nullable()->comment('emergency_recovery: the allocation it came from');
            $table->string('term_key', 64)->nullable()->comment('Emergency entries: the D-31 term');
            $table->char('sender_id', 26)->nullable()->comment('User who sent (consumption, emergency_use) or recorded the entry');
            $table->string('actor_type', 16)->comment('platform | school | system');
            $table->string('actor_display', 191)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->dateTime('created_at', 6);

            $table->index(['account_id', 'occurred_at']);
            $table->index(['entry_type', 'occurred_at']);
            $table->index(['tenant_id', 'source_module', 'occurred_at']);
            $table->index(['account_id', 'term_key', 'entry_type']);
        });

        Schema::connection('central')->create('sms_reservations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained('sms_credit_accounts')->restrictOnDelete();
            $table->char('tenant_id', 26)->nullable()->index();
            $table->char('message_ref', 26)->unique()->comment('One reservation per message');
            $table->string('billing', 24);
            $table->string('source_module', 48);
            $table->char('sender_id', 26)->nullable();
            $table->boolean('emergency')->default(false);
            $table->string('term_key', 64)->nullable();
            $table->unsignedBigInteger('reserved_quantity')->comment('segments × recipients at send time');
            $table->unsignedBigInteger('emergency_quantity')->default(0)->comment('Part of reserved_quantity beyond the ordinary balance (D-31)');
            $table->unsignedBigInteger('consumed_quantity')->default(0);
            $table->unsignedBigInteger('released_quantity')->default(0);
            $table->unsignedBigInteger('emergency_consumed')->default(0)->comment('Part of consumed_quantity recorded as emergency_use');
            $table->unsignedBigInteger('emergency_released')->default(0)->comment('Part of released_quantity taken from the emergency part');
            $table->string('status', 16)->comment('open | settled');
            $table->dateTime('scheduled_for')->nullable()->comment('D18-5: reserved when scheduled');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->dateTime('settled_at', 6)->nullable();

            $table->index(['account_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::connection('central')->create('sms_platform_terms', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('label', 60);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->char('created_by', 26);
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
        });

        Schema::connection('central')->create('sms_emergency_allowances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained('sms_credit_accounts')->restrictOnDelete();
            $table->char('tenant_id', 26)->index();
            $table->string('term_key', 64)->comment('school_node:<id> | school_year:<id> | platform_term:<id> (D18-1)');
            $table->string('term_label', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedInteger('allowance_credits')->comment('D-31 value when the term was first used (central configuration)');
            $table->timestamps();

            $table->unique(['account_id', 'term_key']);
        });

        Schema::connection('central')->create('sms_capacity_purchases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedBigInteger('quantity');
            $table->string('provider', 32)->comment('orange at launch (§12.4)');
            $table->date('purchased_on');
            $table->string('reference', 120);
            $table->decimal('agreed_amount', 19, 4)->nullable()->comment('Recorded by hand; never computed (D-32, EV-11)');
            $table->char('agreed_currency', 3)->nullable();
            $table->text('note')->nullable();
            $table->char('recorded_by', 26);
            $table->dateTime('created_at', 6);
        });

        Schema::connection('central')->create('sms_provider_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('provider', 32);
            $table->string('provider_message_id', 120);
            $table->char('tenant_id', 26)->nullable()->comment('Null for platform messages');
            $table->char('delivery_id', 26)->comment('notification_deliveries.id in the school or platform store');
            $table->char('reservation_id', 26)->nullable();
            $table->unsignedInteger('segments');
            $table->string('status', 16)->comment('accepted | delivered | undelivered');
            $table->dateTime('reported_at')->nullable();
            $table->dateTime('goodwill_reviewed_at')->nullable()->comment('Post-acceptance undelivered: reviewed for a goodwill adjustment (D-30, EV-10)');
            $table->timestamps();

            $table->unique(['provider', 'provider_message_id']);
            $table->index(['status', 'goodwill_reviewed_at']);
            $table->index(['delivery_id', 'tenant_id']);
        });

        Schema::connection('central')->create('sms_alerts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 32)->comment('low_balance | unusual_consumption | emergency_use | platform_negative');
            $table->char('tenant_id', 26)->nullable()->index();
            $table->string('dedupe_key', 120)->unique()->comment('One alert per kind, school and day (or term)');
            $table->json('details')->comment('Quantities only');
            $table->dateTime('raised_at');
            $table->dateTime('acknowledged_at')->nullable();
            $table->char('acknowledged_by', 26)->nullable();
            $table->timestamps();

            $table->index(['acknowledged_at', 'raised_at']);
        });

        // Platform-set SMS values (D-31 "a central configuration value set by authorized AfroLandTech platform
        // administrators"; D18-6 alert thresholds). A missing key uses the default in config('alt.sms.defaults').
        Schema::connection('central')->create('sms_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->unsignedInteger('value');
            $table->char('updated_by', 26);
            $table->timestamps();
        });

        // Append-only in the database as well as in the models (§12.5 "append-only ledger"): no UPDATE or DELETE.
        foreach (['sms_credit_ledger', 'sms_capacity_purchases'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = $table.'_no_'.strtolower($operation);
                DB::connection('central')->unprepared("DROP TRIGGER IF EXISTS {$name}");
                DB::connection('central')->unprepared("CREATE TRIGGER {$name} BEFORE {$operation} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
            }
        }

        // The single AfroLandTech platform account (D18-2). Created here, never at run time: MySQL's unique index allows
        // several NULL tenant_id rows, so two processes must never race to create it.
        DB::connection('central')->table('sms_credit_accounts')->insert([
            'id' => (string) Str::ulid(), 'account_type' => 'platform', 'tenant_id' => null, 'cached_balance' => 0,
            'initial_allocation_pending' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        throw new LogicException('The SMS credit ledger is a commercial record (§12.5) and is never dropped by a rollback.');
    }
};
