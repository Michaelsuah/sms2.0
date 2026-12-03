<?php

declare(strict_types=1);

namespace App\Modules\TenantExport\Structured;

/**
 * The datasets of the school's structured self-service export (§9.10.5 "spreadsheet/CSV for records, document exports
 * for generated academic documents"; OFF-05). Each module prompt adds its records here, with an EXPLICIT column list:
 * secrets, hashes and tokens are never exported (tests/Feature/TenantExport/StructuredExportTest.php checks the
 * columns against the sensitive patterns). The feature key decides inclusion through FeatureAction::ArchiveExport, so
 * the data of a module the school no longer uses is still exported on request (§8.7.4, P08-F4).
 *
 * Issued documents (PDFs) are added by Prompt 27 as a document dataset; until then there are none to export.
 */
final class StructuredDatasets
{
    /** @return array<string, array{table: string, columns: list<string>, feature: string, title: string}> */
    public static function all(): array
    {
        return [
            'users' => ['table' => 'users', 'columns' => ['id', 'user_type', 'name', 'username', 'email', 'phone', 'status', 'created_at'], 'feature' => 'users_roles', 'title' => 'User accounts'],
            'roles' => ['table' => 'roles', 'columns' => ['id', 'key', 'name', 'created_at'], 'feature' => 'users_roles', 'title' => 'Roles'],
            'user_roles' => ['table' => 'user_roles', 'columns' => ['user_id', 'role_id', 'created_at'], 'feature' => 'users_roles', 'title' => 'Role assignments'],
            'school_settings' => ['table' => 'school_settings', 'columns' => ['key', 'value', 'updated_at'], 'feature' => 'school_configuration', 'title' => 'School settings'],
            'document_number_patterns' => ['table' => 'document_number_patterns', 'columns' => ['document_type', 'type_code', 'pattern', 'prefix'], 'feature' => 'school_configuration', 'title' => 'Document numbering'],
            'setup_checklist' => ['table' => 'setup_checklist_items', 'columns' => ['key', 'status', 'completed_at'], 'feature' => 'dashboard', 'title' => 'Set-up checklist'],
            'audit_log' => ['table' => 'audit_events', 'columns' => ['occurred_at', 'actor_type', 'actor_display', 'action', 'subject_type', 'subject_id', 'reason'], 'feature' => 'foundation.audit', 'title' => 'School audit log'],
            'files' => ['table' => 'file_objects', 'columns' => ['id', 'module', 'mime_type', 'extension', 'size_bytes', 'checksum_sha256', 'created_at'], 'feature' => 'foundation.files', 'title' => 'File list (metadata)'],
        ];
    }
}
