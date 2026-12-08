<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Approvals;

use App\Support\Audit\AuditDomain;

/**
 * The ten D-60 maker-checker operations (§18.5 "Maker-checker (two-person) approval", D-60), in the document's order,
 * with the domain that owns each, the default approver permission, and the prompt that wires it to its module. The
 * wiring table is kept in planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md ("D-60 maker-checker wiring").
 */
enum ApprovalOperation: string
{
    case TenantDeletion = 'tenant_deletion';
    case ManualTenantExport = 'manual_tenant_export';
    case LearnerIdentityChange = 'learner_identity_change';
    case SubscriptionPaymentControl = 'subscription_payment_control';
    case RestrictedFundTransfer = 'restricted_fund_transfer';
    case SchoolPayment = 'school_payment';
    case AcademicDocumentIssuance = 'academic_document_issuance';
    case LocationVerification = 'location_verification';
    case IdentifiableRecordGrant = 'identifiable_record_grant';
    case LockedStructureChange = 'locked_structure_change';

    public function domain(): AuditDomain
    {
        return match ($this) {
            self::RestrictedFundTransfer, self::SchoolPayment, self::AcademicDocumentIssuance, self::LockedStructureChange => AuditDomain::School,
            default => AuditDomain::Platform,
        };
    }

    /** Default permission an approver must hold at approval time; an owning prompt may name a narrower one. */
    public function approverPermission(): string
    {
        return match ($this) {
            self::TenantDeletion => 'tenant.approve_deletion',
            self::ManualTenantExport => 'tenant.export_approve',
            self::LearnerIdentityChange => 'learner_identity.manage',
            self::SubscriptionPaymentControl => 'billing.refund',
            self::RestrictedFundTransfer => 'finance.fund_transfer',
            self::SchoolPayment => 'finance.expenditure_approve',
            self::AcademicDocumentIssuance => 'documents.approve',
            self::LocationVerification => 'location.verify',
            self::IdentifiableRecordGrant => 'governance.grant_records',
            self::LockedStructureChange => 'academic.structure_correction_approve',
        };
    }

    /**
     * The fewest distinct approvers an owning prompt may configure (security review S7-10). Tenant deletion needs a
     * Super Administrator and a second holder of the deletion approval permission (D-21, §9.10.8): two.
     */
    public function minimumApprovals(): int
    {
        return $this === self::TenantDeletion ? 2 : 1;
    }

    /**
     * Domains whose identities may OPEN a request (the maker). The approver is always in domain() and holds the
     * approver permission. Location verification (Prompt 14, ADR 0019 §3): a school proposes a correction of its own
     * location (§8.8.2) and only AfroLandTech verifies it; every other operation is opened in its own domain.
     *
     * @return list<AuditDomain>
     */
    public function requesterDomains(): array
    {
        return $this === self::LocationVerification ? [AuditDomain::Platform, AuditDomain::School] : [$this->domain()];
    }

    /** §18.5 wording, for the register and audit readers. */
    public function label(): string
    {
        return match ($this) {
            self::TenantDeletion => 'Tenant deletion',
            self::ManualTenantExport => 'Manual tenant export',
            self::LearnerIdentityChange => 'Learner identity merge/correction',
            self::SubscriptionPaymentControl => 'Subscription refunds, reversals and manual payment verification above a threshold',
            self::RestrictedFundTransfer => 'Restricted-fund transfers',
            self::SchoolPayment => 'School payments above a threshold',
            self::AcademicDocumentIssuance => 'Transcript, diploma and transfer-certificate issuance and reissue',
            self::LocationVerification => 'Location verification (capturer cannot verify)',
            self::IdentifiableRecordGrant => 'Grants of identifiable-record access to governance users',
            self::LockedStructureChange => 'Changes to locked academic structures',
        };
    }

    public function owningPrompt(): string
    {
        return match ($this) {
            self::TenantDeletion, self::ManualTenantExport => '13',
            self::LearnerIdentityChange => '16',
            self::SubscriptionPaymentControl => '26',
            self::RestrictedFundTransfer, self::SchoolPayment => '24',
            self::AcademicDocumentIssuance => '27',
            self::LocationVerification => '14',
            self::IdentifiableRecordGrant => '34',
            self::LockedStructureChange => '15',
        };
    }
}
