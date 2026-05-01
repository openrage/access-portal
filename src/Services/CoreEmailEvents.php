<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Default definitions for core HR email events.
 *
 * These are bootstrapped into email_events on first use and after that the
 * admin can edit subject/body/recipients freely. New events here are picked
 * up automatically (insertIfMissing — never overwrites admin edits).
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

        return [
            [
                'key'              => 'new_hire',
                'label'            => 'New Hire',
                'description'      => 'Sent when HR submits a new hire request.',
                'source'           => 'core',
                'subject_template' => 'New Hire - {{first_name}} {{last_name}} - {{effective_date}}',
                'body_template'    => self::accessRequestedBody(),
                'available_placeholders' => array_merge($commonPlaceholders, ['access_requested']),
                'default_recipients' => $defaultRecipients,
            ],
            [
                'key'              => 'transfer',
                'label'            => 'Transfer',
                'description'      => 'Sent when HR submits an employee transfer.',
                'source'           => 'core',
                'subject_template' => 'Transfer - {{first_name}} {{last_name}} - {{effective_date}}',
                'body_template'    => self::transferBody(),
                'available_placeholders' => array_merge($commonPlaceholders, ['access_requested', 'access_removed']),
                'default_recipients' => $defaultRecipients,
            ],
            [
                'key'              => 'termination',
                'label'            => 'Termination',
                'description'      => 'Sent when HR submits a termination.',
                'source'           => 'core',
                'subject_template' => 'Termination - {{first_name}} {{last_name}} - {{effective_date}}',
                'body_template'    => self::terminationBody(),
                'available_placeholders' => array_merge($commonPlaceholders, ['access_removed']),
                'default_recipients' => $defaultRecipients,
            ],
            [
                'key'              => 'rehire',
                'label'            => 'Rehire',
                'description'      => 'Sent when HR submits a rehire.',
                'source'           => 'core',
                'subject_template' => 'Rehire - {{first_name}} {{last_name}} - {{effective_date}}',
                'body_template'    => self::accessRequestedBody(),
                'available_placeholders' => array_merge($commonPlaceholders, ['access_requested']),
                'default_recipients' => $defaultRecipients,
            ],
            [
                'key'              => 'never_started',
                'label'            => 'Never Started',
                'description'      => 'Sent when HR marks a request as never started — IT must revoke any provisioned access.',
                'source'           => 'core',
                'subject_template' => 'Never Started - {{first_name}} {{last_name}} - {{effective_date}}',
                'body_template'    => self::neverStartedBody(),
                'available_placeholders' => array_merge($commonPlaceholders, ['access_to_revoke']),
                'default_recipients' => $defaultRecipients,
            ],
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
