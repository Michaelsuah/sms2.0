<?php

declare(strict_types=1);

use App\Modules\Notifications\Catalog\NotificationTypes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Prompt 18 (NOT-01, NOT-02, COM-04, COM-05; §12, §12.2, §12.3, §22; ADR 0023). The Notification Engine's school
 * records: every request a module raised, one delivery per recipient and channel (unique: the idempotency rule
 * "no duplicate notification per event, recipient and channel"), each provider attempt, the in-app inbox, SMS history
 * (message content and recipients stay in the school's database, §12.5/§9.2.1), templates and channel preferences
 * (§22), push subscriptions (adapter now, PWA delivery in Prompt 30) and scheduled sends. Contact addresses are stored
 * encrypted and shown masked; they never appear in URLs or logs.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::create('notification_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('type_key', 64)->comment('NotificationTypes catalog key');
            $table->string('source_module', 48)->comment('The module that raised it (§12.3 reporting by module)');
            $table->string('source_type', 64)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->string('idempotency_key', 128)->nullable();
            $table->string('priority', 16)->comment('normal | emergency');
            $table->string('billing', 24)->comment('school | platform (§12.6, D18-2)');
            $table->text('recipients_encrypted')->comment('Recipient specification (ids, groups, numbers), encrypted');
            $table->text('data_encrypted')->nullable()->comment('Template values, encrypted');
            $table->json('channels')->nullable()->comment('Requested channels; null = the type and school preference decide');
            $table->char('sender_id', 26)->nullable();
            $table->string('sender_display', 191)->nullable();
            $table->string('status', 16)->comment('pending | scheduled | processed | cancelled | failed');
            $table->dateTime('scheduled_for')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->string('error', 191)->nullable()->comment('Plain reason, never personal data');
            $table->timestamps();

            $table->unique(['source_module', 'idempotency_key']);
            $table->index(['status', 'created_at']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('request_id')->constrained('notification_requests')->restrictOnDelete();
            $table->string('channel', 16)->comment('sms | push | in_app | email (§12.1)');
            $table->string('recipient_kind', 16)->comment('user | guardian | staff | phone | email');
            $table->string('recipient_id', 64)->nullable();
            $table->char('recipient_key', 64)->comment('Keyed hash of kind and id (or number): one delivery per request, recipient and channel');
            $table->string('recipient_label', 191)->nullable()->comment('Name shown to the sender');
            $table->text('address_encrypted')->nullable()->comment('Phone number or email address, encrypted');
            $table->string('address_hint', 40)->nullable()->comment('Masked, for screens: +231 •••• 4567');
            $table->text('subject_encrypted')->nullable()->comment('Rendered subject (email, in-app, push), encrypted');
            $table->text('body_encrypted')->nullable()->comment('Rendered text for this recipient, encrypted');
            $table->string('status', 16)->comment('queued | sending | sent | delivered | failed | skipped | cancelled');
            $table->string('failure_class', 16)->nullable()->comment('pre_acceptance | post_acceptance (D-30)');
            $table->string('failure_reason', 64)->nullable();
            $table->unsignedSmallInteger('segments')->nullable()->comment('SMS only');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->char('sms_message_id', 26)->nullable()->index();
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->timestamps();

            $table->unique(['request_id', 'channel', 'recipient_key'], 'one_delivery_per_recipient_channel');
            $table->index(['channel', 'status', 'created_at']);
        });

        Schema::create('notification_attempts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('delivery_id')->constrained('notification_deliveries')->restrictOnDelete();
            $table->unsignedSmallInteger('attempt');
            $table->string('outcome', 16)->comment('accepted | rejected | transient | delivered | undelivered | skipped');
            $table->string('code', 64)->nullable();
            $table->dateTime('occurred_at', 6);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('user_id', 26)->comment('School user account');
            $table->char('request_id', 26)->nullable();
            $table->string('type_key', 64);
            $table->string('title', 191);
            $table->text('body');
            $table->string('url', 255)->nullable()->comment('A path inside the app; never personal data');
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at', 'created_at']);
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('request_id')->unique()->constrained('notification_requests')->restrictOnDelete();
            $table->text('body')->comment('As composed, encrypted (personalised placeholders are filled per recipient)');
            $table->string('encoding', 8)->comment('gsm7 | ucs2');
            $table->unsignedSmallInteger('max_segments');
            $table->unsignedInteger('recipient_count');
            $table->unsignedInteger('cost_credits')->comment('Segments × recipients reserved at send time (§12.5)');
            $table->boolean('emergency')->default(false);
            $table->string('billing', 24);
            $table->string('source_module', 48);
            $table->string('audience', 32)->comment('individual | bulk | class | level | parents | teachers | staff | school | system');
            $table->char('sender_id', 26)->nullable();
            $table->char('reservation_id', 26)->nullable()->comment('Central sms_reservations.id');
            $table->string('status', 16)->comment('scheduled | queued | completed | cancelled | refused');
            $table->dateTime('scheduled_for')->nullable();
            $table->timestamps();

            $table->index(['created_at', 'source_module']);
            $table->index(['sender_id', 'created_at']);
            $table->index(['status', 'scheduled_for']);
        });

        Schema::create('sms_recipients', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('sms_message_id')->constrained('sms_messages')->restrictOnDelete();
            $table->foreignUlid('delivery_id')->unique()->constrained('notification_deliveries')->restrictOnDelete();
            $table->unsignedSmallInteger('segments');
            $table->string('provider', 32)->nullable();
            $table->string('provider_message_id', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('type_key', 64);
            $table->string('channel', 16);
            $table->string('subject', 191)->nullable()->comment('Email and in-app title');
            $table->text('body');
            $table->boolean('is_default')->default(true)->comment('Still the platform wording (§22)');
            $table->char('updated_by', 26)->nullable();
            $table->timestamps();

            $table->unique(['type_key', 'channel']);
        });

        // §12.3 "SMS templates (reusable message bodies with placeholders)": the school's own saved messages.
        Schema::create('sms_templates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 80)->unique();
            $table->text('body');
            $table->char('created_by', 26);
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('retired_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->string('type_key', 64)->primary();
            $table->json('channels')->comment('Channels the school chose for this type, within what the platform allows (§22)');
            $table->char('updated_by', 26);
            $table->timestamps();
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('user_id', 26)->index();
            $table->char('endpoint_hash', 64)->unique();
            $table->text('endpoint_encrypted');
            $table->text('public_key_encrypted');
            $table->text('auth_token_encrypted');
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('scheduled_notifications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('request_id')->unique()->constrained('notification_requests')->restrictOnDelete();
            $table->dateTime('scheduled_for');
            $table->string('status', 16)->comment('pending | dispatched | cancelled');
            $table->dateTime('dispatched_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->char('cancelled_by', 26)->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_for']);
        });

        // §22 "SMS templates for common notification types": the platform's plain-English defaults, which the school
        // may edit. Types added by later prompts use the catalog default until the school edits them.
        $now = now();
        $rows = [];
        foreach (NotificationTypes::defaultsForSchools() as [$type, $channel, $subject, $body]) {
            $rows[] = ['id' => (string) Str::ulid(), 'type_key' => $type, 'channel' => $channel, 'subject' => $subject, 'body' => $body,
                'is_default' => true, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('notification_templates')->insert($rows);
    }

    public function down(): void
    {
        foreach (['scheduled_notifications', 'push_subscriptions', 'notification_preferences', 'sms_templates', 'notification_templates', 'sms_recipients', 'sms_messages',
            'notifications', 'notification_attempts', 'notification_deliveries', 'notification_requests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
