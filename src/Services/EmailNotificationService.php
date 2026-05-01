<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Connection;
use App\Repositories\EmailEventRepository;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Configurable email notification dispatcher.
 *
 * An event can have multiple template groups; each group owns its own
 * subject, body, and recipient list. So one event (e.g. new_hire) can fire
 * a detailed mail to Helpdesk and a one-line summary to Management at the
 * same time, all admin-editable at /admin/email-notifications.
 *
 * To register a new event from a module:
 *
 *     $registry->addEmailEvent('my_event_key', [
 *         'label'                  => 'My Event',
 *         'description'            => 'Fired when …',
 *         'available_placeholders' => ['first_name', 'last_name'],
 *         'default_groups' => [
 *             [
 *                 'name'             => 'Helpdesk',
 *                 'subject_template' => 'My Event - {{first_name}}',
 *                 'body_template'    => "Hi,\n…",
 *                 'recipients'       => [
 *                     ['email' => 'helpdesk@example.com', 'type' => 'to'],
 *                 ],
 *             ],
 *         ],
 *     ]);
 *
 * (The legacy single-template shape — subject_template + body_template +
 * default_recipients at the top level — is still accepted and synthesized
 * into one "Default" group.)
 */
final class EmailNotificationService
{
    private static ?self $instance = null;
    private bool $registrySynced = false;

    public function __construct(
        private PDO $pdo,
        private EmailEventRepository $repo,
        private array $emailConfig
    ) {
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            $dbCfg    = require __DIR__ . '/../../config/database.php';
            $emailCfg = require __DIR__ . '/../../config/email.php';
            $pdo      = Connection::pdo($dbCfg);
            self::$instance = new self($pdo, new EmailEventRepository($pdo), $emailCfg);
        }
        return self::$instance;
    }

    /**
     * Dispatch an event. Iterates each enabled template group and sends a
     * separate email to that group's recipients using its own template.
     */
    public function dispatch(string $eventKey, array $data, ?string $subjectOverride = null): void
    {
        try {
            $this->ensureSynced();

            $event = $this->repo->find($eventKey);
            if (!$event) {
                error_log("=== EMAIL: unknown event '{$eventKey}' — not registered");
                return;
            }
            if (!$event['enabled']) {
                return;
            }

            $groups = $this->repo->listEnabledGroups($eventKey);
            if (empty($groups)) {
                error_log("=== EMAIL: event '{$eventKey}' has no enabled template groups");
                return;
            }

            foreach ($groups as $group) {
                $recipients = $this->repo->listEnabledRecipients((int) $group['group_id']);
                if (empty($recipients)) {
                    continue;
                }

                $subject = $subjectOverride !== null && $subjectOverride !== ''
                    ? self::renderTemplate($subjectOverride, $data)
                    : self::renderTemplate($group['subject_template'], $data);
                $body    = self::renderTemplate($group['body_template'], $data);

                $to = $cc = $bcc = [];
                foreach ($recipients as $r) {
                    switch ($r['recipient_type']) {
                        case 'cc':  $cc[]  = $r['email']; break;
                        case 'bcc': $bcc[] = $r['email']; break;
                        default:    $to[]  = $r['email']; break;
                    }
                }
                if (empty($to) && !empty($cc)) {
                    $to = $cc; $cc = [];
                }

                try {
                    $this->send($subject, $body, $to, $cc, $bcc);
                } catch (\Throwable $e) {
                    error_log("=== EMAIL ERROR: dispatch('{$eventKey}', group '{$group['name']}') failed: " . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            error_log("=== EMAIL ERROR: dispatch('{$eventKey}') failed: " . $e->getMessage());
        }
    }

    /**
     * Lazily sync registered (core + module) event defaults into the DB.
     * Defaults are only inserted when an event is brand new — admin edits
     * are never overwritten on subsequent boots.
     */
    public function ensureSynced(): void
    {
        if ($this->registrySynced) {
            return;
        }
        $this->registrySynced = true;
        foreach (self::collectRegisteredEvents() as $def) {
            $this->syncEvent($def);
        }
    }

    public function syncFromRegistry(): void
    {
        $this->registrySynced = false;
        $this->ensureSynced();
    }

    public function syncEvent(array $def): void
    {
        if (empty($def['key']) || empty($def['label'])) {
            return;
        }

        $groups = self::normalizeDefaultGroups($def);
        if (empty($groups)) {
            error_log("=== EMAIL: event '{$def['key']}' registered without any default templates — skipping");
            return;
        }

        $inserted = $this->repo->insertEventIfMissing($def);
        if (!$inserted) {
            return;
        }

        foreach ($groups as $g) {
            $groupId = $this->repo->addGroup(
                $def['key'],
                (string) ($g['name'] ?? 'Default'),
                (string) $g['subject_template'],
                (string) $g['body_template'],
                (bool) ($g['enabled'] ?? true)
            );

            foreach (($g['recipients'] ?? []) as $r) {
                $email = trim((string) ($r['email'] ?? ''));
                if ($email === '') {
                    continue;
                }
                $this->repo->addRecipient(
                    $groupId,
                    $email,
                    (string) ($r['label'] ?? ''),
                    (string) ($r['type']  ?? 'to')
                );
            }
        }
    }

    /**
     * Accept either {default_groups: […]} (preferred) or the legacy
     * {subject_template, body_template, default_recipients} shape, returning
     * a normalized list of groups.
     */
    private static function normalizeDefaultGroups(array $def): array
    {
        if (!empty($def['default_groups']) && is_array($def['default_groups'])) {
            return array_values(array_filter($def['default_groups'], function ($g) {
                return !empty($g['subject_template']) && !empty($g['body_template']);
            }));
        }
        if (!empty($def['subject_template']) && !empty($def['body_template'])) {
            return [[
                'name'             => 'Default',
                'subject_template' => $def['subject_template'],
                'body_template'    => $def['body_template'],
                'enabled'          => true,
                'recipients'       => $def['default_recipients'] ?? [],
            ]];
        }
        return [];
    }

    public function repo(): EmailEventRepository
    {
        return $this->repo;
    }

    public static function collectRegisteredEvents(): array
    {
        $events = \App\Services\CoreEmailEvents::definitions();

        if (class_exists('\\App\\Core\\ModuleEngine')) {
            $reg = \App\Core\ModuleEngine::registry();
            if (method_exists($reg, 'getEmailEvents')) {
                foreach ($reg->getEmailEvents() as $e) {
                    $events[] = $e;
                }
            }
        }
        return $events;
    }

    /**
     * Lightweight template engine.
     *  {{ key }}                — substitute scalar value (arrays joined by ", ").
     *  {{#if key}}…{{/if}}       — block rendered when the value is non-empty.
     */
    public static function renderTemplate(string $template, array $data): string
    {
        $rendered = preg_replace_callback(
            '/\{\{#if\s+([a-zA-Z0-9_\.]+)\s*\}\}(.*?)\{\{\/if\}\}/s',
            function ($m) use ($data) {
                $val = self::lookup($data, $m[1]);
                return self::isTruthy($val) ? self::renderTemplate($m[2], $data) : '';
            },
            $template
        );

        return preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_\.]+)\s*\}\}/',
            function ($m) use ($data) {
                $val = self::lookup($data, $m[1]);
                if (is_array($val)) {
                    return implode(', ', array_map('strval', $val));
                }
                if ($val === null || $val === false) {
                    return '';
                }
                return (string) $val;
            },
            $rendered
        );
    }

    private static function lookup(array $data, string $path)
    {
        if (array_key_exists($path, $data)) {
            return $data[$path];
        }
        $cursor = $data;
        foreach (explode('.', $path) as $seg) {
            if (is_array($cursor) && array_key_exists($seg, $cursor)) {
                $cursor = $cursor[$seg];
            } else {
                return null;
            }
        }
        return $cursor;
    }

    private static function isTruthy($val): bool
    {
        if ($val === null || $val === false || $val === '' || $val === '0' || $val === 0) {
            return false;
        }
        if (is_array($val)) {
            return !empty($val);
        }
        return true;
    }

    private function send(string $subject, string $body, array $to, array $cc, array $bcc): void
    {
        $cfg      = $this->emailConfig;
        $from     = $cfg['from_email'];
        $fromName = $cfg['from_name'];
        $domain   = $cfg['message_id_domain'] ?? 'localhost';

        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            try {
                $this->sendViaPhpMailer($subject, $body, $to, $cc, $bcc, $from, $fromName, $cfg);
                return;
            } catch (\Throwable $e) {
                error_log('=== EMAIL ERROR: PHPMailer failed, falling back to native mail(): ' . $e->getMessage());
            }
        }

        if (function_exists('mail')) {
            $this->sendViaNativeMail($subject, $body, $to, $cc, $bcc, $from, $domain);
            return;
        }

        throw new \RuntimeException('No email transport available');
    }

    private function sendViaPhpMailer(
        string $subject, string $body,
        array $to, array $cc, array $bcc,
        string $from, string $fromName, array $cfg
    ): void {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host     = $cfg['smtp_host'];
        $mail->Port     = (int) $cfg['smtp_port'];
        $mail->SMTPAuth = (bool) ($cfg['smtp_auth'] ?? false);

        if (!empty($cfg['smtp_secure'])) {
            $mail->SMTPSecure = $cfg['smtp_secure'];
        } else {
            $mail->SMTPAutoTLS = false;
        }

        $mail->setFrom($from, $fromName);
        foreach ($to  as $a) { $mail->addAddress($a); }
        foreach ($cc  as $a) { $mail->addCC($a); }
        foreach ($bcc as $a) { $mail->addBCC($a); }

        $mail->isHTML(false);
        $mail->Subject   = $subject;
        $mail->Body      = $body;
        $mail->MessageID = $this->generateMessageId($cfg['message_id_domain'] ?? 'localhost');
        $mail->send();
    }

    private function sendViaNativeMail(
        string $subject, string $body,
        array $to, array $cc, array $bcc,
        string $from, string $domain
    ): void {
        $headers  = "From: " . $from . "\r\n";
        if (!empty($cc))  { $headers .= "Cc: "  . implode(', ', $cc)  . "\r\n"; }
        if (!empty($bcc)) { $headers .= "Bcc: " . implode(', ', $bcc) . "\r\n"; }
        $headers .= "Message-ID: " . $this->generateMessageId($domain) . "\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

        $toLine = implode(', ', $to);
        $ok = mail($toLine, $subject, $body, $headers, '-f ' . escapeshellarg($from));
        if (!$ok) {
            throw new \RuntimeException('Native mail() returned false');
        }
    }

    private function generateMessageId(string $domain): string
    {
        return '<KCC-WEB-' . time() . '-' . bin2hex(random_bytes(8)) . '@' . $domain . '>';
    }
}
