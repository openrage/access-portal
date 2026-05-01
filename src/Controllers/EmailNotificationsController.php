<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Repositories\EmailEventRepository;
use App\Services\EmailNotificationService;

class EmailNotificationsController extends BaseController
{
    private function service(): EmailNotificationService
    {
        return EmailNotificationService::instance();
    }

    private function repo(): EmailEventRepository
    {
        return $this->service()->repo();
    }

    private function backToEdit(string $key): void
    {
        header('Location: /admin/email-notifications/edit?key=' . urlencode($key));
        exit;
    }

    // =========================================================
    // Event index + edit
    // =========================================================

    public function index(): Response
    {
        $this->requireAdmin();

        $this->service()->syncFromRegistry();

        $events  = $this->repo()->listAll();
        $summary = [];
        foreach ($events as $e) {
            $groups = $this->repo()->listGroups($e['event_key']);
            $rcps   = 0;
            foreach ($groups as $g) {
                $rcps += $this->repo()->countRecipients((int) $g['group_id']);
            }
            $summary[$e['event_key']] = [
                'group_count'     => count($groups),
                'enabled_groups'  => count(array_filter($groups, fn($g) => $g['enabled'])),
                'recipient_count' => $rcps,
            ];
        }

        return $this->render('admin/email-notifications', [
            'events'  => $events,
            'summary' => $summary,
        ]);
    }

    public function editForm(): Response
    {
        $this->requireAdmin();

        $key   = trim($_GET['key'] ?? '');
        $event = $this->repo()->find($key);
        if (!$event) {
            \App\Http\Flash::set('error', 'Email event not found.');
            header('Location: /admin/email-notifications');
            exit;
        }

        $groups = $this->repo()->listGroups($key);
        $groupRecipients = [];
        foreach ($groups as $g) {
            $groupRecipients[(int) $g['group_id']] = $this->repo()->listRecipients((int) $g['group_id']);
        }

        return $this->render('admin/edit-email-event', [
            'event'           => $event,
            'groups'          => $groups,
            'groupRecipients' => $groupRecipients,
            'placeholders'    => json_decode($event['available_placeholders'] ?? '[]', true) ?: [],
        ]);
    }

    public function toggleEvent(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $key     = trim($_POST['event_key'] ?? '');
        $enabled = !empty($_POST['enabled']);

        if ($key !== '' && $this->repo()->find($key)) {
            $this->repo()->setEventEnabled($key, $enabled);
            $this->logAction('email_event_toggled', ['event_key' => $key, 'enabled' => $enabled]);
        }

        header('Location: /admin/email-notifications');
        exit;
    }

    // =========================================================
    // Template groups
    // =========================================================

    public function addGroup(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $key  = trim($_POST['event_key'] ?? '');
        $name = trim($_POST['name'] ?? '');

        if ($key === '' || !$this->repo()->find($key)) {
            \App\Http\Flash::set('error', 'Email event not found.');
            header('Location: /admin/email-notifications');
            exit;
        }
        if ($name === '') {
            \App\Http\Flash::set('error', 'Group name is required.');
            $this->backToEdit($key);
        }

        $subject = (string) ($_POST['subject_template'] ?? ($key . ' - {{first_name}} {{last_name}}'));
        $body    = (string) ($_POST['body_template']    ?? "New {$key} event\n\nDetails:\n{{first_name}} {{last_name}}");

        $id = $this->repo()->addGroup($key, $name, $subject, $body, true);
        $this->logAction('email_group_added', ['event_key' => $key, 'group_id' => $id, 'name' => $name]);

        \App\Http\Flash::set('success', "Template group '{$name}' added.");
        $this->backToEdit($key);
    }

    public function updateGroup(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $groupId = (int) ($_POST['group_id'] ?? 0);
        $group   = $groupId > 0 ? $this->repo()->findGroup($groupId) : null;
        if (!$group) {
            \App\Http\Flash::set('error', 'Template group not found.');
            header('Location: /admin/email-notifications');
            exit;
        }

        $name    = trim($_POST['name'] ?? '');
        $subject = (string) ($_POST['subject_template'] ?? '');
        $body    = (string) ($_POST['body_template']    ?? '');
        $enabled = !empty($_POST['enabled']);

        if ($name === '' || $subject === '' || $body === '') {
            \App\Http\Flash::set('error', 'Name, subject, and body are required.');
            $this->backToEdit($group['event_key']);
        }

        $this->repo()->updateGroup($groupId, $name, $subject, $body, $enabled);
        $this->logAction('email_group_updated', [
            'event_key' => $group['event_key'], 'group_id' => $groupId, 'enabled' => $enabled,
        ]);

        \App\Http\Flash::set('success', "Template group '{$name}' saved.");
        $this->backToEdit($group['event_key']);
    }

    public function toggleGroup(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $groupId = (int) ($_POST['group_id'] ?? 0);
        $enabled = !empty($_POST['enabled']);
        $group   = $groupId > 0 ? $this->repo()->findGroup($groupId) : null;
        if (!$group) {
            header('Location: /admin/email-notifications');
            exit;
        }

        $this->repo()->setGroupEnabled($groupId, $enabled);
        $this->backToEdit($group['event_key']);
    }

    public function deleteGroup(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $groupId = (int) ($_POST['group_id'] ?? 0);
        $group   = $groupId > 0 ? $this->repo()->findGroup($groupId) : null;
        if (!$group) {
            header('Location: /admin/email-notifications');
            exit;
        }

        $this->repo()->deleteGroup($groupId);
        $this->logAction('email_group_deleted', [
            'event_key' => $group['event_key'], 'group_id' => $groupId, 'name' => $group['name'],
        ]);

        \App\Http\Flash::set('success', "Template group '{$group['name']}' removed.");
        $this->backToEdit($group['event_key']);
    }

    // =========================================================
    // Recipients (per group)
    // =========================================================

    public function addRecipient(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $groupId = (int) ($_POST['group_id'] ?? 0);
        $group   = $groupId > 0 ? $this->repo()->findGroup($groupId) : null;
        if (!$group) {
            header('Location: /admin/email-notifications');
            exit;
        }

        $email = trim($_POST['email'] ?? '');
        $label = trim($_POST['label'] ?? '');
        $type  = trim($_POST['recipient_type'] ?? 'to');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            \App\Http\Flash::set('error', 'Invalid email address.');
            $this->backToEdit($group['event_key']);
        }

        $this->repo()->addRecipient($groupId, $email, $label, $type);
        $this->logAction('email_recipient_added', [
            'event_key' => $group['event_key'], 'group_id' => $groupId,
            'email' => $email, 'recipient_type' => $type,
        ]);

        \App\Http\Flash::set('success', 'Recipient added.');
        $this->backToEdit($group['event_key']);
    }

    public function deleteRecipient(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $id        = (int) ($_POST['recipient_id'] ?? 0);
        $recipient = $id > 0 ? $this->repo()->findRecipient($id) : null;
        if (!$recipient) {
            header('Location: /admin/email-notifications');
            exit;
        }

        $group = $this->repo()->findGroup((int) $recipient['group_id']);
        $this->repo()->deleteRecipient($id);
        $this->logAction('email_recipient_deleted', [
            'event_key' => $group['event_key'] ?? '',
            'group_id'  => (int) $recipient['group_id'],
            'recipient_id' => $id,
        ]);

        $this->backToEdit($group['event_key'] ?? '');
    }

    public function toggleRecipient(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $id        = (int) ($_POST['recipient_id'] ?? 0);
        $enabled   = !empty($_POST['enabled']);
        $recipient = $id > 0 ? $this->repo()->findRecipient($id) : null;
        if (!$recipient) {
            header('Location: /admin/email-notifications');
            exit;
        }

        $this->repo()->setRecipientEnabled($id, $enabled);
        $group = $this->repo()->findGroup((int) $recipient['group_id']);
        $this->backToEdit($group['event_key'] ?? '');
    }
}
