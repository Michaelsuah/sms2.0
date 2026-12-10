<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * Maps a provider message id to the school and delivery it belongs to, so a delivery report can be routed (NOT-02).
 * No content and no phone number. Post-acceptance undelivered rows are listed for goodwill review (D-30, EV-10).
 *
 * @property string $id
 * @property string $provider
 * @property string $provider_message_id
 * @property string|null $tenant_id
 * @property string $delivery_id
 * @property string|null $reservation_id
 * @property int $segments
 * @property string $status
 * @property CarbonImmutable|null $reported_at
 * @property CarbonImmutable|null $goodwill_reviewed_at
 */
final class ProviderMessage extends CentralModel
{
    public const ACCEPTED = 'accepted';

    public const DELIVERED = 'delivered';

    public const UNDELIVERED = 'undelivered';

    protected $table = 'sms_provider_messages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['segments' => 'integer', 'reported_at' => 'immutable_datetime', 'goodwill_reviewed_at' => 'immutable_datetime'];
    }
}
