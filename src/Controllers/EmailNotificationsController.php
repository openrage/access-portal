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

    public function index(): Response
    {
        $this->requireAdmin();

        $service = $this->service();
        $service->syncFromRegistry();

        $events     = $this->repo()->listAll();
        $recipients = [];
        foreach ($events as $e) {
            $recipients[$e['event_key']] = $this->repo()->listRecipients($e['event_key']);
        }

        return $this->render('admin/email-notifications', [
            'events'     => $events,
            'recipients' => $recipients,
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

        return $this->render('admin/edit-email-event', [
            'event'      => $event,
            'recipients' => $this->repo()->listRecipients($key),
            'placeholders' => json_decode($event['available_placeholders'] ?? '[]', true) ?: [],
        ]);
    }

    public function update(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $key     = trim($_POST['event_key'] ?? '');
        $subject = (string) ($_POST['subject_template'] ?? '');
        $body    = (string) ($_POST['body_template']    ?? '');
        $enabled = !empty($_POST['enabled']);

        if ($key === '' || $subject === '' || $body === '') {
            \App\Http\Flash::set('error', 'Subject and body are required.');
            header('Location: /admin/email-notifications/edit?key=' . urlencode($key));
            exit;
        }

        if (!$this->repo()->find($key)) {
            \App\Http\Flash::set('error', 'Email event not found.');
            header('Location: /admin/email-notifications');
            exit;
        }

        $this->repo()->update($key, $subject, $body, $enabled);
        $this->logAction('email_event_updated', ['event_key' => $key, 'enabled' => $enabled]);

        \App\Http\Flash::set('success', 'Email event updated.');
        header('Location: /admin/email-notifications/edit?key=' . urlencode($key));
        exit;
    }

    public function toggleEnabled(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $key     = trim($_POST['event_key'] ?? '');
        $enabled = !empty($_POST['enabled']);

        if ($key !== '' && $this->repo()->find($key)) {
            $this->repo()->setEnabled($key, $enabled);
            $this->logAction('email_event_toggled', ['event_key' => $key, 'enabled' => $enabled]);
        }

        header('Location: /admin/email-notifications');
        exit;
    }

    public function addRecipient(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $key   = trim($_POST['event_key'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $label = trim($_POST['label'] ?? '');
        $type  = trim($_POST['recipient_type'] ?? 'to');

        if ($key === '' || !$this->repo()->find($key)) {
            \App\Http\Flash::set('error', 'Email event not found.');
            header('Location: /admin/email-notifications');
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            \App\Http\Flash::set('error', 'Invalid email address.');
            header('Location: /admin/email-notifications/edit?key=' . urlencode($key));
            exit;
        }

        $this->repo()->addRecipient($key, $email, $label, $type);
        $this->logAction('email_recipient_added', [
            'event_key' => $key, 'email' => $email, 'recipient_type' => $type,
        ]);

        \App\Http\Flash::set('success', 'Recipient added.');
        header('Location: /admin/email-notifications/edit?key=' . urlencode($key));
        exit;
    }

    public function deleteRecipient(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $id  = (int) ($_POST['recipient_id'] ?? 0);
        $key = trim($_POST['event_key'] ?? '');

        if ($id > 0) {
            $this->repo()->deleteRecipient($id);
            $this->logAction('email_recipient_deleted', ['event_key' => $key, 'recipient_id' => $id]);
        }

        header('Location: /admin/email-notifications/edit?key=' . urlencode($key));
        exit;
    }

    public function toggleRecipient(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/email-notifications');

        $id      = (int) ($_POST['recipient_id'] ?? 0);
        $enabled = !empty($_POST['enabled']);
        $key     = trim($_POST['event_key'] ?? '');

        if ($id > 0) {
            $this->repo()->setRecipientEnabled($id, $enabled);
        }

        header('Location: /admin/email-notifications/edit?key=' . urlencode($key));
        exit;
    }
}
