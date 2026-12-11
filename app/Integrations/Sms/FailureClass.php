<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

/**
 * D-30 refund classes. PreAcceptance: the provider never accepted the message (validation failure, outage, no route):
 * refunded automatically. PostAcceptance: accepted, then reported undelivered: refunded only once the Orange agreement
 * says AfroLandTech is not charged (EV-10); until then listed for a goodwill adjustment.
 */
enum FailureClass: string
{
    case PreAcceptance = 'pre_acceptance';
    case PostAcceptance = 'post_acceptance';
}
