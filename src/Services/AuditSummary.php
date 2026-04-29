<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Generates a single human-readable sentence for every audit log entry.
 *
 * Rules:
 *  - If $details already contains a non-empty 'summary' key it is returned
 *    verbatim (backward-compat for callers that craft their own text).
 *  - Otherwise a sentence is composed from the action type + details fields.
 *  - Unknown actions fall back to title-casing the action string.
 */
final class AuditSummary
{
    public static function generate(string $action, array $details): string
    {
        // Honour an existing hand-crafted summary
        if (!empty($details['summary'])) {
            return (string)$details['summary'];
        }

        $name  = self::fullName($details);
        $badge = (string)($details['badge_number'] ?? '');
        $who   = $name !== ''
            ? $name . ($badge !== '' ? " (Badge: {$badge})" : '')
            : ($badge !== '' ? "Badge {$badge}" : '');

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
                $reqId = $details['request_id'] ?? '?';
                $sys   = (string)($details['system_name'] ?? (
                    isset($details['system_id']) ? "System #{$details['system_id']}" : 'Unknown System'
                ));
                $act   = match ($details['action'] ?? '') {
                    'access_added'     => 'Access Added',
                    'access_removed'   => 'Access Removed',
                    'no_access_needed' => 'No Access Needed',
                    default            => 'Action Logged',
                };
                $tail = $who !== '' ? " for {$who}" : '';
                return "Request #{$reqId}: {$sys} — {$act}{$tail}";
            })(),

            // ── People management ────────────────────────────────
            'edit_person' => (function () use ($details, $who): string {
                return $who !== ''
                    ? "Person record updated: {$who}"
                    : "Person record updated";
            })(),

            'update_person_custom_fields' => (function () use ($details, $who): string {
                return $who !== ''
                    ? "Custom fields updated for {$who}"
                    : "Custom fields updated";
            })(),

            // ── Reconciliation ───────────────────────────────────
            'reconciliation_link_manual' => (function () use ($details): string {
                $extId  = (string)($details['external_id'] ?? $details['external_id'] ?? 'account');
                $src    = (string)($details['source'] ?? '');
                $person = (string)($details['person_name'] ?? '');
                $srcStr = $src !== '' ? " ({$src})" : '';
                $toStr  = $person !== '' ? " to {$person}" : '';
                return "{$extId}{$srcStr} manually linked{$toStr}";
            })(),

            'reconciliation_bulk_link_manual' => (function () use ($details): string {
                $person = (string)($details['person_name'] ?? '');
                $count  = $details['count'] ?? count((array)($details['result_ids'] ?? []));
                $toStr  = $person !== '' ? " to {$person}" : '';
                return "{$count} account(s) bulk-linked{$toStr}";
            })(),

            'reconciliation_unlink_manual' => (function () use ($details): string {
                $count = $details['unlinked'] ?? count((array)($details['result_ids'] ?? []));
                $from  = (string)($details['person_name'] ?? '');
                return "{$count} account(s) unlinked" . ($from !== '' ? " from {$from}" : '');
            })(),

            'reconciliation_mark_service_account' => (function () use ($details): string {
                $accts = (string)($details['accounts_label']
                    ?? $details['external_id']
                    ?? (count((array)($details['result_ids'] ?? [])) . ' account(s)'));
                return "Marked {$accts} as Service Account";
            })(),

            'reconciliation_unmark_service_account' => (function () use ($details): string {
                $accts = (string)($details['accounts_label']
                    ?? $details['external_id']
                    ?? (count((array)($details['result_ids'] ?? [])) . ' account(s)'));
                return "Unmarked {$accts} as Service Account";
            })(),

            'reconciliation_started' => (function () use ($details): string {
                $src = (string)($details['source_system'] ?? '');
                return $src !== '' && $src !== 'all'
                    ? "Reconciliation started: {$src}"
                    : 'Reconciliation started (all sources)';
            })(),

            'reconciliation_completed' => (function () use ($details): string {
                $stats  = is_array($details['stats'] ?? null) ? $details['stats'] : [];
                $total  = $stats['total_processed'] ?? ($details['total_processed'] ?? null);
                $src    = (string)($details['source_system'] ?? '');
                $srcStr = $src !== '' && $src !== 'all' ? " [{$src}]" : '';
                $matched = $stats['matched'] ?? null;
                $ghost   = $stats['ghost'] ?? null;
                $parts   = [];
                if ($total !== null) $parts[] = "{$total} processed";
                if ($matched !== null) $parts[] = "{$matched} matched";
                if ($ghost !== null) $parts[] = "{$ghost} ghost";
                $detail = !empty($parts) ? ': ' . implode(', ', $parts) : '';
                return "Reconciliation completed{$srcStr}{$detail}";
            })(),

            // ── Connector / connector mappings ───────────────────
            'run_connector' => (function () use ($details): string {
                $key     = (string)($details['connector_key'] ?? '');
                $status  = (string)($details['status'] ?? '');
                $imported = $details['imported'] ?? null;
                $nameStr = $key !== '' ? ": {$key}" : '';
                $stStr   = $status !== '' ? " ({$status})" : '';
                $impStr  = $imported !== null ? " — {$imported} records imported" : '';
                return "Connector run{$nameStr}{$stStr}{$impStr}";
            })(),

            'connector_mapping_added' => (function () use ($details): string {
                $key     = (string)($details['connector_key'] ?? '');
                $sysName = (string)($details['system_name'] ?? '');
                $sysId   = isset($details['system_id']) ? "#{$details['system_id']}" : '';
                $sys     = $sysName !== '' ? $sysName : ($sysId !== '' ? "System {$sysId}" : 'unknown system');
                return $key !== ''
                    ? "Connector '{$key}' mapped to {$sys}"
                    : "Connector mapped to {$sys}";
            })(),

            'connector_mapping_removed' => (function () use ($details): string {
                $key      = (string)($details['connector_key'] ?? '');
                $sysName  = (string)($details['system_name'] ?? '');
                $sysId    = isset($details['system_id']) ? "#{$details['system_id']}" : '';
                $sys      = $sysName !== '' ? $sysName : ($sysId !== '' ? "System {$sysId}" : 'unknown system');
                $group    = (string)($details['group_name'] ?? '');
                $grpStr   = $group !== '' ? " (group: {$group})" : '';
                return $key !== ''
                    ? "Connector '{$key}' mapping to {$sys}{$grpStr} removed"
                    : "Connector mapping to {$sys}{$grpStr} removed";
            })(),

            // ── Admin: Access Matrix ──────────────────────────────
            'update_access_matrix' => (function () use ($details): string {
                $updates = is_array($details['updates'] ?? null) ? $details['updates'] : [];
                $count   = count($updates);
                return $count > 0
                    ? "Access Matrix updated ({$count} job code" . ($count !== 1 ? 's' : '') . ')'
                    : 'Access Matrix updated';
            })(),

            // ── Admin: Systems ────────────────────────────────────
            'create_system' => 'System created: ' . self::d($details, 'system_name'),
            'update_system' => (function () use ($details): string {
                $name   = self::d($details, 'system_name');
                $active = isset($details['active']) ? ($details['active'] ? ', active' : ', inactive') : '';
                return "System updated: {$name}{$active}";
            })(),
            'delete_system' => 'System deleted: ' . self::d($details, 'system_name'),

            // ── Admin: Job Codes ──────────────────────────────────
            'create_job_code' => 'Job Code created: ' . self::d($details, 'job_code'),
            'update_job_code' => (function () use ($details): string {
                $code   = self::d($details, 'job_code');
                $active = isset($details['active']) ? ($details['active'] ? ', active' : ', inactive') : '';
                return "Job Code updated: {$code}{$active}";
            })(),
            'delete_job_code' => 'Job Code deleted: ' . self::d($details, 'job_code'),

            // ── Admin: Departments ────────────────────────────────
            'create_department' => 'Department created: ' . self::d($details, 'department_name'),
            'update_department' => (function () use ($details): string {
                $name   = self::d($details, 'department_name');
                $active = isset($details['active']) ? ($details['active'] ? ', active' : ', inactive') : '';
                return "Department updated: {$name}{$active}";
            })(),
            'delete_department' => 'Department deleted: ' . self::d($details, 'department_name'),

            // ── Admin: Custom Fields ──────────────────────────────
            'create_custom_field' => (function () use ($details): string {
                // callers use 'field_label' key; AuditSummary also checks 'label'
                $lbl  = (string)($details['field_label'] ?? $details['label'] ?? '?');
                $type = (string)($details['field_type'] ?? '');
                return "Custom Field created: {$lbl}" . ($type !== '' ? " ({$type})" : '');
            })(),
            'update_custom_field' => (function () use ($details): string {
                $lbl    = (string)($details['field_label'] ?? $details['label'] ?? '?');
                $active = isset($details['active']) ? ($details['active'] ? ', active' : ', inactive') : '';
                return "Custom Field updated: {$lbl}{$active}";
            })(),
            'delete_custom_field' => (function () use ($details): string {
                $lbl = (string)($details['field_label'] ?? $details['label'] ?? '?');
                return "Custom Field deleted: {$lbl}";
            })(),

            // ── Reports ───────────────────────────────────────────
            'report_export' => (function () use ($details): string {
                $rpt = (string)($details['report'] ?? $details['export_type'] ?? '');
                return 'Report exported' . ($rpt !== '' ? ": {$rpt}" : '');
            })(),

            // ── Portal user management ─────────────────────────────
            'create_portal_user' => (function () use ($details): string {
                $u     = (string)($details['username'] ?? '?');
                $roles = implode(', ', (array)($details['roles'] ?? []));
                return "Portal user created: {$u}" . ($roles !== '' ? " (roles: {$roles})" : '');
            })(),
            'update_portal_user' => (function () use ($details): string {
                $u      = (string)($details['username'] ?? '?');
                $status = (string)($details['status'] ?? '');
                $roles  = implode(', ', (array)($details['roles'] ?? []));
                $parts  = [];
                if ($status !== '') $parts[] = "status: {$status}";
                if ($roles !== '') $parts[] = "roles: {$roles}";
                return "Portal user updated: {$u}" . (!empty($parts) ? ' (' . implode(', ', $parts) . ')' : '');
            })(),
            'delete_portal_user' => (function () use ($details): string {
                $u = (string)($details['username'] ?? '?');
                return "Portal user record deleted: {$u}";
            })(),

            // ── AD group sync ──────────────────────────────────────
            'ad_mapping_created' => (function () use ($details): string {
                $name = (string)($details['ad_group_name'] ?? $details['ad_group_dn'] ?? '?');
                $role = (string)($details['portal_role'] ?? '');
                return "AD group mapping created: \"{$name}\" → {$role}";
            })(),
            'ad_mapping_toggled' => (function () use ($details): string {
                $dn      = (string)($details['ad_group_dn'] ?? '?');
                $role    = (string)($details['portal_role'] ?? '');
                $enabled = !empty($details['enabled']) ? 'enabled' : 'disabled';
                return "AD mapping [{$role}] {$enabled}: {$dn}";
            })(),
            'ad_mapping_deleted' => (function () use ($details): string {
                $dn   = (string)($details['ad_group_dn'] ?? '?');
                $role = (string)($details['portal_role'] ?? '');
                return "AD group mapping deleted: [{$role}] {$dn}";
            })(),
            'ad_sync_run' => (function () use ($details): string {
                $status  = (string)($details['status'] ?? '');
                $created = (int)($details['created'] ?? 0);
                $updated = (int)($details['updated'] ?? 0);
                return "AD sync run ({$status}): {$created} created, {$updated} updated";
            })(),
            'ad_sync_import_config' => (function () use ($details): string {
                $n = (int)($details['imported'] ?? 0);
                return "AD mappings imported from config: {$n} new mapping(s)";
            })(),

            // ── Leave Management (LOA module) ─────────────────────
            'loa_submitted' => (function () use ($details, $who): string {
                $type  = ucwords(str_replace('_', ' ', (string)($details['leave_type'] ?? '')));
                $start = self::d($details, 'leave_start');
                $typeStr = $type !== '' ? " ({$type})" : '';
                return "LOA submitted{$typeStr}: {$who}, starts {$start}";
            })(),

            'loa_started' => (function () use ($details, $who): string {
                $systems = (array)($details['systems'] ?? []);
                $n       = count($systems);
                $sysStr  = $n > 0 ? " — {$n} system" . ($n !== 1 ? 's' : '') . ' to suspend' : '';
                return "LOA leave started: {$who}{$sysStr}";
            })(),

            'loa_returned' => (function () use ($details, $who): string {
                $ret = self::d($details, 'actual_return');
                return "LOA return recorded: {$who} — returned {$ret}";
            })(),

            'loa_cancelled' => (function () use ($details, $who): string {
                return "LOA cancelled: {$who}";
            })(),

            'loa_system_action' => (function () use ($details, $who): string {
                $id    = $details['loa_event_id'] ?? '?';
                $sys   = (string)($details['system_name'] ?? 'Unknown System');
                $phase = (string)($details['phase'] ?? '');
                $act   = match ($details['action'] ?? '') {
                    'access_suspended' => 'Access Suspended',
                    'access_restored'  => 'Access Restored',
                    'no_access_needed' => 'No Access Needed',
                    default            => 'Action Logged',
                };
                $phaseStr = $phase !== '' ? " [{$phase}]" : '';
                $tail     = $who !== '' ? " for {$who}" : '';
                return "LOA #{$id}: {$sys}{$phaseStr} — {$act}{$tail}";
            })(),

            'loa_export' => (function () use ($details): string {
                $n = $details['exported_count'] ?? '?';
                return "LOA events exported: {$n} record(s)";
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

    /** Return a details field as string, or '?' if missing/empty. */
    private static function d(array $d, string $key): string
    {
        $v = $d[$key] ?? '';
        return (string)$v !== '' ? (string)$v : '?';
    }
}
