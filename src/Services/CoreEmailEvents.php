<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Default definitions for core HR email events.
 *
 * Each event ships with one "Helpdesk" template group as its default.
 * Admins can add additional groups (e.g. "Management") with their own
 * subject/body and recipient list at /admin/email-notifications. Defaults
 * are inserted only on first use — admin edits are never overwritten.
 */
final class CoreEmailEvents
{
    public static function definitions(): array
    {
        $cfg      = require __DIR__ . '/../../config/email.php';
        $helpdesk = $cfg['helpdesk_email'] ?? null;
        $cc       = $cfg['cc_email'] ?? null;

        $defaultRecipients = [];
        if ($helpdesk) {
            $defaultRecipients[] = ['email' => $helpdesk, 'label' => 'Helpdesk', 'type' => 'to'];
        }
        if ($cc) {
            $defaultRecipients[] = ['email' => $cc, 'label' => 'CC', 'type' => 'cc'];
        }

        $commonPlaceholders = [
            'first_name', 'last_name', 'badge_number', 'prox_card_number',
            'effective_date', 'submitted_by', 'notes', 'action_label',
        ];

        $event = function (string $key, string $label, string $description,
                           string $subject, string $body, array $extraPh) use ($defaultRecipients, $commonPlaceholders) {
            return [
                'key'         => $key,
                'label'       => $label,
                'description' => $description,
                'source'      => 'core',
                'available_placeholders' => array_merge($commonPlaceholders, $extraPh),
                'default_groups' => [
                    [
                        'name'             => 'Helpdesk',
                        'subject_template' => $subject,
                        'body_template'    => $body,
                        'recipients'       => $defaultRecipients,
                    ],
                ],
            ];
        };

        return [
            $event(
                'new_hire', 'New Hire',
                'Sent when HR submits a new hire request.',
                'New Hire - {{first_name}} {{last_name}} - {{effective_date}}',
                self::accessRequestedBody(),
                ['access_requested']
            ),
            $event(
                'transfer', 'Transfer',
                'Sent when HR submits an employee transfer.',
                'Transfer - {{first_name}} {{last_name}} - {{effective_date}}',
                self::transferBody(),
                ['access_requested', 'access_removed']
            ),
            $event(
                'termination', 'Termination',
                'Sent when HR submits a termination.',
                'Termination - {{first_name}} {{last_name}} - {{effective_date}}',
                self::terminationBody(),
                ['access_removed']
            ),
            $event(
                'rehire', 'Rehire',
                'Sent when HR submits a rehire.',
                'Rehire - {{first_name}} {{last_name}} - {{effective_date}}',
                self::accessRequestedBody(),
                ['access_requested']
            ),
            $event(
                'never_started', 'Never Started',
                'Sent when HR marks a request as never started — IT must revoke any provisioned access.',
                'Never Started - {{first_name}} {{last_name}} - {{effective_date}}',
                self::neverStartedBody(),
                ['access_to_revoke']
            ),
        ];
    }

    private static function accessRequestedBody(): string
    {
        return <<<TXT
HR Action: {{action_label}}
First Name: {{first_name}}
Last Name: {{last_name}}
Badge Number: {{badge_number}}
{{#if prox_card_number}}Prox Card Number: {{prox_card_number}}
{{/if}}Effective Date: {{effective_date}}
Submitted By: {{submitted_by}}

Access Requested:
{{access_requested}}
{{#if notes}}
Notes: {{notes}}
{{/if}}
TXT;
    }

    private static function transferBody(): string
    {
        return <<<TXT
HR Action: Transfer
First Name: {{first_name}}
Last Name: {{last_name}}
Badge Number: {{badge_number}}
{{#if prox_card_number}}Prox Card Number: {{prox_card_number}}
{{/if}}Effective Date: {{effective_date}}
Submitted By: {{submitted_by}}

Access Removed:
{{access_removed}}
Access Requested:
{{access_requested}}
{{#if notes}}
Notes: {{notes}}
{{/if}}
TXT;
    }

    private static function terminationBody(): string
    {
        return <<<TXT
HR Action: Termination
First Name: {{first_name}}
Last Name: {{last_name}}
Badge Number: {{badge_number}}
{{#if prox_card_number}}Prox Card Number: {{prox_card_number}}
{{/if}}Effective Date: {{effective_date}}
Submitted By: {{submitted_by}}

Access Removed:
{{access_removed}}
{{#if notes}}
Notes: {{notes}}
{{/if}}
TXT;
    }

    private static function neverStartedBody(): string
    {
        return <<<TXT
HR Action: Never Started
First Name: {{first_name}}
Last Name: {{last_name}}
Badge Number: {{badge_number}}
{{#if prox_card_number}}Prox Card Number: {{prox_card_number}}
{{/if}}Effective Date: {{effective_date}}
Submitted By: {{submitted_by}}
{{#if access_to_revoke}}
Access to Revoke:
{{access_to_revoke}}
{{/if}}{{#if notes}}
Notes: {{notes}}
{{/if}}
TXT;
    }
}
