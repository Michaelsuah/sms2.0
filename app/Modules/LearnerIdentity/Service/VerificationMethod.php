<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Service;

/**
 * Positive verification that allows an existing Learner ID to be reused (§10.2.2 C): the learner or guardian presents
 * the Learner ID, a transfer reference, or a verifiable document, and the registrar confirms. Similar details are
 * never a verification method.
 */
enum VerificationMethod: string
{
    case LearnerIdPresented = 'learner_id_presented';
    case TransferReference = 'transfer_reference';
    case VerifiableDocument = 'verifiable_document';

    public function label(): string
    {
        return match ($this) {
            self::LearnerIdPresented => 'The family showed the Learner ID',
            self::TransferReference => 'A transfer reference from the previous school',
            self::VerifiableDocument => 'A document I could verify (report card, certificate, letter)',
        };
    }
}
