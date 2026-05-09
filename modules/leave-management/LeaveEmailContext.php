<?php

declare(strict_types=1);

namespace Modules\LeaveManagement;

/**
 * Pre-renders LOA-specific values into placeholder strings for the
 * configurable email notification system. Keeps all LOA labels and
 * formatting inside the module — no special-cases live in core.
 */
final class LeaveEmailContext
{
    public const LEAVE_TYPE_LABELS = [
        'medical'  => 'Medical Leave',
        'fmla'     => 'FMLA',
        'parental' => 'Parental Leave',
        'military' => 'Military Leave',
        'personal' => 'Personal Leave',
        'other'    => 'Other',
    ];

    public const ACCESS_ACTION_LABELS = [
        'suspend' => 'Suspend Access',
        'revoke'  => 'Revoke Access',
        'none'    => 'No Access Change',
    ];

    public const ACCESS_RESTORE_LABELS = [
        'suspend' => 'Unsuspend Access',
        'revoke'  => 'Re-provision Access',
        'none'    => 'No Access Change',
    ];

    public static function buildSubmittedContext(array $data): array
    {
        $data['leave_type_label']    = self::LEAVE_TYPE_LABELS[$data['leave_type'] ?? ''] ?? ($data['leave_type'] ?? '');
        $data['access_action_label'] = self::ACCESS_ACTION_LABELS[$data['access_action'] ?? ''] ?? '';
        $data['access_verb']         = match ($data['access_action'] ?? '') {
            'suspend' => 'Suspend',
            'revoke'  => 'Revoke',
            default   => 'Note',
        };
        $data['expected_return']     = !empty($data['expected_return']) ? $data['expected_return'] : 'Not specified';
        $data['systems_list']        = self::formatSystems($data['affected_systems'] ?? []);
        return $data;
    }

    public static function buildReturnedContext(array $data): array
    {
        $data['leave_type_label']    = self::LEAVE_TYPE_LABELS[$data['leave_type'] ?? ''] ?? ($data['leave_type'] ?? '');
        $data['access_restore_label'] = self::ACCESS_RESTORE_LABELS[$data['access_action'] ?? ''] ?? '';
        $data['systems_list']        = self::formatSystems($data['affected_systems'] ?? []);
        return $data;
    }

    private static function formatSystems(array $systems): string
    {
        if (empty($systems)) {
            return '';
        }
        $eol = "\r\n";
        return rtrim(implode($eol, array_map(fn($s) => '  - ' . $s, $systems)), $eol);
    }

    public static function submittedBodyTemplate(): string
    {
        return <<<TXT
HR Action: LOA Submitted
First Name: {{first_name}}
Last Name: {{last_name}}
Badge Number: {{badge_number}}
Effective Date: {{effective_date}}
Submitted By: {{submitted_by}}
Leave Type: {{leave_type_label}}
Leave Start: {{leave_start}}
Expected Return: {{expected_return}}
Access Action: {{access_action_label}}
{{#if systems_list}}
Systems to {{access_verb}}:
{{systems_list}}
{{/if}}{{#if notes}}
Notes: {{notes}}
{{/if}}
TXT;
    }

    public static function returnedBodyTemplate(): string
    {
        return <<<TXT
HR Action: LOA Returned
First Name: {{first_name}}
Last Name: {{last_name}}
Badge Number: {{badge_number}}
Effective Date: {{effective_date}}
Submitted By: {{submitted_by}}
Leave Type: {{leave_type_label}}
Return Date: {{actual_return}}
Action Required: {{access_restore_label}}
{{#if systems_list}}
Systems to Restore:
{{systems_list}}
{{/if}}
TXT;
    }
}
