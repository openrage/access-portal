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
 * Events (core or module-registered) carry their own subject/body templates
 * and recipient lists. Admins manage everything from /admin/email-notifications.
 *
 * To register a new event from a module:
 *
 *     $registry->addEmailEvent('my_event_key', [
 *         'label'                  => 'My Event',
 *         'description'            => 'Fired when …',
 *         'subject_template'       => 'My Event - {{first_name}}',
 *         'body_template'          => "Hello {{first_name}}\n…",
 *         'available_placeholders' => ['first_name', 'last_name'],
 *         'default_recipients'     => [
 *             ['email' => 'helpdesk@example.com', 'label' => 'Helpdesk', 'type' => 'to'],
 *         ],
 *     ]);
 *
 * Then dispatch from anywhere:
 *
 *     $service->dispatch('my_event_key', ['first_name' => 'Jane']);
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
     * Dispatch an event. Loads template + recipients, renders, and sends.
     * Silently no-ops if the event is disabled or has no enabled recipients.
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

            $recipients = $this->repo->listEnabledRecipients($eventKey);
            if (empty($recipients)) {
                error_log("=== EMAIL: event '{$eventKey}' has no enabled recipients — skipping send");
                return;
            }

            $subject = $subjectOverride !== null && $subjectOverride !== ''
                ? self::renderTemplate($subjectOverride, $data)
                : self::renderTemplate($event['subject_template'], $data);
            $body    = self::renderTemplate($event['body_template'], $data);

            $to  = [];
            $cc  = [];
            $bcc = [];
            foreach ($recipients as $r) {
                switch ($r['recipient_type']) {
                    case 'cc':  $cc[]  = $r['email']; break;
                    case 'bcc': $bcc[] = $r['email']; break;
                    default:    $to[]  = $r['email']; break;
                }
            }

            if (empty($to) && !empty($cc)) {
                $to = $cc;
                $cc = [];
            }

            $this->send($subject, $body, $to, $cc, $bcc);
        } catch (\Throwable $e) {
            error_log("=== EMAIL ERROR: dispatch('{$eventKey}') failed: " . $e->getMessage());
        }
    }

    /**
     * Lazily sync registered (core + module) events into the DB.
     * Defaults are inserted only when missing — admin edits are preserved.
     */
    public function ensureSynced(): void
    {
        if ($this->registrySynced) {
            return;
        }
        $this->registrySynced = true;
        $defs = self::collectRegisteredEvents();
        foreach ($defs as $def) {
            $this->syncEvent($def);
        }
    }

    /** Force a re-sync (e.g. when the admin page lists events). */
    public function syncFromRegistry(): void
    {
        $this->registrySynced = false;
        $this->ensureSynced();
    }

    public function syncEvent(array $def): void
    {
        if (empty($def['key']) || empty($def['subject_template']) || empty($def['body_template'])) {
            return;
        }
        $inserted = $this->repo->insertIfMissing($def);
        if ($inserted && !empty($def['default_recipients']) && $this->repo->countRecipients($def['key']) === 0) {
            foreach ($def['default_recipients'] as $r) {
                $email = trim((string)($r['email'] ?? ''));
                if ($email === '') {
                    continue;
                }
                $this->repo->addRecipient(
                    $def['key'],
                    $email,
                    (string)($r['label'] ?? ''),
                    (string)($r['type']  ?? 'to')
                );
            }
        }
    }

    public function repo(): EmailEventRepository
    {
        return $this->repo;
    }

    /**
     * Aggregate registered event definitions from the core registry and the
     * module engine's registry. Core events are bootstrapped via
     * CoreEmailEvents::definitions().
     */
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
