<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Prompt 18 (NOT-01, NOT-03; §12.6, §9.2 "other AfroLandTech platform-level records"; ADR 0023 §1). The Notification
 * Engine's records for messages with no school behind them: AfroLandTech platform staff and governance officers (central
 * identities), onboarding applicants (§15.7) and security messages. Same shape as the school tables; content of security
 * messages (codes, links) is never stored. Charged to the AfroLandTech platform account (D18-2).
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('platform_notification_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('type_key', 64)->comment('NotificationTypes catalog key');
            $table->string('source_module', 48)->comment('The module that raised it (§12.3 reporting by module)');
            $table->string('source_type', 64)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->string('idempotency_key', 128)->nullable();
            $table->string('priority', 16)->comment('normal | emergency');
            $table->string('billing', 24)->comment('platform | platform_security (§12.6, D18-2)');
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

            $table->unique(['source_module', 'idempotency_key'], 'pnr_module_idempotency_unique');
            $table->index(['status', 'created_at']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::connection('central')->create('platform_notification_deliveries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('request_id')->constrained('platform_notification_requests')->restrictOnDelete();
            $table->string('channel', 16)->comment('sms | push | in_app | email (§12.1)');
            $table->string('recipient_kind', 16)->comment('central_user | contact');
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

            $table->unique(['request_id', 'channel', 'recipient_key'], 'platform_one_delivery_per_recipient_channel');
            $table->index(['channel', 'status', 'created_at'], 'pnd_channel_status_created_index');
        });

        Schema::connection('central')->create('platform_notification_attempts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('delivery_id')->constrained('platform_notification_deliveries')->restrictOnDelete();
            $table->unsignedSmallInteger('attempt');
            $table->string('outcome', 16)->comment('accepted | rejected | transient | delivered | undelivered | skipped');
            $table->string('code', 64)->nullable();
            $table->dateTime('occurred_at', 6);
        });

        Schema::connection('central')->create('platform_notifications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('user_id', 26)->comment('Central user account (platform or governance)');
            $table->char('request_id', 26)->nullable();
            $table->string('type_key', 64);
            $table->string('title', 191);
            $table->text('body');
            $table->string('url', 255)->nullable()->comment('A path inside the app; never personal data');
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at', 'created_at']);
        });

        Schema::connection('central')->create('platform_sms_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('request_id')->unique()->constrained('platform_notification_requests')->restrictOnDelete();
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

        Schema::connection('central')->create('platform_sms_recipients', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('sms_message_id')->constrained('platform_sms_messages')->restrictOnDelete();
            $table->foreignUlid('delivery_id')->unique()->constrained('platform_notification_deliveries')->restrictOnDelete();
            $table->unsignedSmallInteger('segments');
            $table->string('provider', 32)->nullable();
            $table->string('provider_message_id', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['platform_sms_recipients', 'platform_sms_messages', 'platform_notifications', 'platform_notification_attempts',
            'platform_notification_deliveries', 'platform_notification_requests'] as $table) {
            Schema::connection('central')->dropIfExists($table);
        }
    }
};
