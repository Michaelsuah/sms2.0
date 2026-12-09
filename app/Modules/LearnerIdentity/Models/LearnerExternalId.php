<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Models;

use App\Support\Database\CentralModel;

/**
 * An external or national identifier (§10.2.2 E): issuing authority, number and verification method. Optional and
 * never required for registration; AfroLandTech does not assume a national system exists (EV-07).
 *
 * @property string $id
 * @property string $learner_id
 * @property string $authority
 * @property string $authority_key
 * @property string $number
 * @property string $number_key
 * @property string $verification_method
 * @property string|null $recorded_by_tenant_id
 */
final class LearnerExternalId extends CentralModel
{
    public const METHODS = ['seen_document' => 'I saw the document', 'authority_confirmed' => 'The issuing authority confirmed it', 'declared' => 'Declared by the family (not checked)'];

    protected $table = 'learner_external_ids';

    protected $guarded = ['id'];
}
