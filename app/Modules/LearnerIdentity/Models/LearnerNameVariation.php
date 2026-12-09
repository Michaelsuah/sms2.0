<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Models;

use App\Support\Database\CentralModel;

/**
 * A known name variation of a learner (§10.2.2 A).
 *
 * @property string $id
 * @property string $learner_id
 * @property string $full_name
 * @property string $name_key
 * @property string $source registration | merge | correction
 * @property string|null $merge_event_id
 */
final class LearnerNameVariation extends CentralModel
{
    protected $table = 'learner_name_variations';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;
}
