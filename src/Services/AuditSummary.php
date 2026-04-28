<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Generates a single human-readable sentence for every audit log entry.
 *
 * Rules:
 *  - If $details already contains a 'summary' key it is returned verbatim
 *    (backward-compat for callers that craft their own text).
 *  - Otherwise a sentence is composed from the action type + details fields.
 *  - Unknown actions fall back to title-casing the action string.
 */
final class AuditSummary
{
    public static function generate(string $action, array $details): string
    {
        // Honour an existing hand-crafted summary
        if (isset($details['summary']) && $details['summary'] !== '') {
            return (string)$details['summary'];
        }

        $name  = self::fullName($details);
        $badge = (string)($details['badge_number'] ?? '');
        $who   = $name !== ''
            ? $name . ($badge !== '' ? " (Badge: {$badge})" : '')
            : ($badge !== '' ? "Badge {$badge}" : 'Unknown');

        return match ($action) {

            // ── HR lifecycle ─────────────────────────────────────
            'new_hire' =>
                "New Hire submitted: {$who} — start date " . self::d($details, 'effective_date'),

            'transfer' =>
                "Transfer submitted: {$who} — effective " . self::d($details, 'effective_date'),

            'termination' =>
                "Termination submitted: {$who} — effective " . self::d($details, 'effective_date'),

            'rehire' =>
                "Rehire submitted: {$who} — start date " . self::d($details, 'effective_date'),

            // ── IT workflow ──────────────────────────────────────
            'never_started' => (function () use ($details, $who): string {
                $reqId = $details['request_id'] ?? '?';
                $due   = self::d($details, 'it_due_by');
                return "New Hire #{$reqId} marked Never Started: {$who} — IT access revocation due {$due}";
            })(),

            'request_status_change' => (function () use ($details, $who): string {
                $reqId  = $details['request_id'] ?? '?';
                $status = ucwords(str_replace('_', ' ', (string)($details['new_status'] ?? '?')));
                return "Request #{$reqId} status → {$status}: {$who}";
            })(),

            'request_completed' => (function () use ($details, $who): string {
                $reqId = $details['request_id'] ?? '?';
                $kind  = ucwords(str_replace('_', ' ', (string)($details['action_type'] ?? '')));
                return "Request #{$reqId} completed" . ($kind !== '' ? " ({$kind})" : '') . ": {$who}";
            })(),

            'system_action' => (function () use ($details, $who): string {
                $reqId  = $details['request_id'] ?? '?';
                $sys    = (string)($details['system_name'] ?? "System #{$details['system_id']}");
                $act    = match ($details['action'] ?? '') {
                    'access_added'     => 'Access Added',
                    'access_removed'   => 'Access Removed',
                    'no_access_needed' => 'No Access Needed',
                    default            => 'Action Logged',
                };
                return "Request #{$reqId}: {$sys} — {$act} for {$who}";
            })(),

            // ── Reconciliation ───────────────────────────────────
            'reconciliation_link_manual' => (function () use ($details): string {
                $extId  = $details['external_id'] ?? 'account';
                $src    = $details['source'] ?? '';
                $person = $details['person_name'] ?? 'person';
                return "{$extId}" . ($src !== '' ? " ({$src})" : '') . " manually linked to {$person}";
            })(),

            'reconciliation_bulk_link_manual' => (function () use ($details): string {
                $person = $details['person_name'] ?? 'person';
                $count  = $details['count'] ?? count((array)($details['result_ids'] ?? []));
                return "{$count} account(s) bulk-linked to {$person}";
            })(),

            'reconciliation_unlink_manual' => (function () use ($details): string {
                $count = $details['unlinked'] ?? count((array)($details['result_ids'] ?? []));
                $from  = $details['person_name'] ?? '';
                return "{$count} account(s) unlinked" . ($from !== '' ? " from {$from}" : '');
            })(),

            'reconciliation_mark_service_account' => (function () use ($details): string {
                $accts = $details['accounts_label'] ?? ($details['external_id'] ?? 'account(s)');
                return "Marked {$accts} as Service Account";
            })(),

            'reconciliation_unmark_service_account' => (function () use ($details): string {
                $accts = $details['accounts_label'] ?? ($details['external_id'] ?? 'account(s)');
                return "Unmarked {$accts} as Service Account";
            })(),

            'reconciliation_started'   => 'Reconciliation run started',
            'reconciliation_completed' => (function () use ($details): string {
                $rows = $details['rows'] ?? $details['processed'] ?? '';
                return 'Reconciliation completed' . ($rows !== '' ? " ({$rows} rows)" : '');
            })(),

            // ── Admin ────────────────────────────────────────────
            'update_access_matrix' => 'Access Matrix updated',

            'create_system' => 'System created: ' . self::d($details, 'system_name'),
            'update_system' => 'System updated: ' . self::d($details, 'system_name'),
            'delete_system' => 'System deleted: ' . self::d($details, 'system_name'),

            'create_job_code' => 'Job Code created: ' . self::d($details, 'job_code'),
            'update_job_code' => 'Job Code updated: ' . self::d($details, 'job_code'),
            'delete_job_code' => 'Job Code deleted: ' . self::d($details, 'job_code'),

            'create_department' => 'Department created: ' . self::d($details, 'department_name'),
            'update_department' => 'Department updated: ' . self::d($details, 'department_name'),
            'delete_department' => 'Department deleted: ' . self::d($details, 'department_name'),

            'run_connector'            => 'Connector run: ' . self::d($details, 'connector_name'),
            'connector_mapping_added'  => 'Connector mapping added',
            'connector_mapping_removed'=> 'Connector mapping removed',

            'create_custom_field' => 'Custom Field created: ' . self::d($details, 'label'),
            'update_custom_field' => 'Custom Field updated: ' . self::d($details, 'label'),
            'delete_custom_field' => 'Custom Field deleted: ' . self::d($details, 'label'),

            'report_export' => (function () use ($details): string {
                $s = $details['summary'] ?? $details['report'] ?? '';
                return 'Report exported' . ($s !== '' ? ": {$s}" : '');
            })(),

            default => ucwords(str_replace('_', ' ', $action)),
        };
    }

    // ── helpers ──────────────────────────────────────────────────

    private static function fullName(array $d): string
    {
        $first = trim((string)($d['first_name'] ?? ''));
        $last  = trim((string)($d['last_name'] ?? ''));
        return trim("{$first} {$last}");
    }

    private static function d(array $d, string $key): string
    {
        $v = $d[$key] ?? '';
        return $v !== '' ? (string)$v : '?';
    }
}
