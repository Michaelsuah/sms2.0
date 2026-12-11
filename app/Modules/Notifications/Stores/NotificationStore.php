<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Stores;

use Illuminate\Database\Eloquent\Model;

/**
 * Where a notification's records live (ADR 0023 §1). SchoolStore: the resolved school's database (school users,
 * guardians, staff). PlatformStore: the central database, for messages with no school behind them (§12.6: platform and
 * governance users, applicants, security). The engine is the same for both; each store names its own fixed-connection
 * model classes, so no connection name is ever computed (ADR 0008).
 */
interface NotificationStore
{
    /** "school" or "platform" (serialised into jobs). */
    public function key(): string;

    /** The school's id for a school store; null for the platform store. */
    public function tenantId(): ?string;

    /** @return class-string<Model> */
    public function requests(): string;

    /** @return class-string<Model> */
    public function deliveries(): string;

    /** @return class-string<Model> */
    public function attempts(): string;

    /** @return class-string<Model> */
    public function inbox(): string;

    /** @return class-string<Model> */
    public function smsMessages(): string;

    /** @return class-string<Model> */
    public function smsRecipients(): string;

    /** The database connection the models above use, for transactions only. */
    public function connection(): string;
}
