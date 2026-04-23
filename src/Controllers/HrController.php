<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;
use App\Database\Connection;
use App\Repositories\JobCodeRepository;
use App\Repositories\HrRequestRepository;
use App\Repositories\HrRequestPositionRepository;
use App\Repositories\PersonRepository;
use App\Repositories\PersonJobCodeRepository;

class HrController
{
    private static function getPdo()
    {
        $db = require __DIR__ . '/../../config/database.php';
        return Connection::pdo($db);
    }

    protected static function checkCsrfToken(string $redirectUrl): void
    {
        try {
            Session::requireCsrfToken($_POST["csrf_token"] ?? null);
        } catch (\RuntimeException $e) {
            \App\Http\Flash::set('error', 'Invalid session token. Please try again.');
            header("Location: $redirectUrl");
            exit;
        }
    }

    private static function optDigits(string $key, string $label, int $len): ?string
    {
        $v = trim($_POST[$key] ?? "");
        if ($v === "") {
            return null;
        }
        if (!preg_match('/^\d{' . $len . '}$/', $v)) {
            throw new \RuntimeException($label . " must be exactly {$len} digits if provided");
        }
        return $v;
    }

    // ========================
    // HR Requests List
    // ========================
    public static function requests(): Response
    {
        Session::requireRole("hr");

        $pdo = self::getPdo();
        $repo = new HrRequestRepository($pdo);
        $rows = $repo->listRecent(50);

        $html = View::render('hr/requests', [
            'rows' => $rows
        ]);

        return new Response(200, ["Content-Type" => "text/html; charset=utf-8"], $html);
    }

    // ========================
    // New Hire
    // ========================
    public static function newHireForm(): Response
    {
        Session::requireRole("hr");

        $pdo = self::getPdo();
        $jcRepo = new JobCodeRepository($pdo);
        $jobCodes = $jcRepo->listActive();

        $html = View::render('hr/new-hire', [
            'jobCodes' => $jobCodes,
            'old' => [],
            'errors' => []
        ]);

        return new Response(200, ["Content-Type" => "text/html; charset=utf-8"], $html);
    }

    public static function newHireSubmit(): Response
    {
        Session::requireRole("hr");

        try {
            Session::requireCsrfToken($_POST["csrf_token"] ?? null);
        } catch (\RuntimeException $e) {
            \App\Http\Flash::set('error', 'Invalid session token. Please try again.');
            header("Location: /hr/new-hire");
            exit;
        }

        $errors = [];
        $old = [
            'first_name' => self::getPost('first_name'),
            'last_name' => self::getPost('last_name'),
            'badge_number' => self::getPost('badge_number'),
            'prox_card_number' => self::getPost('prox_card_number'),
            'effective_date' => self::getPost('effective_date'),
            'notes' => trim($_POST['notes'] ?? ''),
            'job_codes' => self::getPostArray('job_codes'),
        ];

        $jobCodeIds = self::validateJobCodes($errors);
        $firstName = self::validateRequiredString($errors, 'first_name', 'First Name');
        $lastName = self::validateRequiredString($errors, 'last_name', 'Last Name');
        $badgeNumber = self::validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $proxCardNumber = self::validateRequiredDigits($errors, 'prox_card_number', 'Prox Card Number', 8);
        $effectiveDate = self::validateRequiredDate($errors, 'effective_date', 'Start Date');

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');

            $pdo = self::getPdo();
            $jcRepo = new JobCodeRepository($pdo);
            $jobCodes = $jcRepo->listActive();

            $html = View::render('hr/new-hire', [
                'jobCodes' => $jobCodes,
                'old' => $old,
                'errors' => $errors
            ]);

            return new Response(422, ["Content-Type" => "text/html; charset=utf-8"], $html);
        }

        $data = [
            "request_type" => "new_hire",
            "first_name" => $firstName,
            "last_name" => $lastName,
            "badge_number" => $badgeNumber,
            "prox_card_number" => $proxCardNumber,
            "effective_date" => $effectiveDate,
            "notes" => $old['notes'],
            "submitted_by" => (Session::user()["username"] ?? "unknown"),
        ];

        $pdo = self::getPdo();

        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $reqRepo = new HrRequestRepository($pdo);
        $posRepo = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $personId = $personRepo->upsertActive(
                $data["badge_number"],
                $data["first_name"],
                $data["last_name"],
                $data["prox_card_number"]
            );

            $pjRepo->setActiveJobCodes($personId, $jobCodeIds, $data["effective_date"]);

            $reqId = $reqRepo->create($data, []);
            $posRepo->insertPositions($reqId, $jobCodeIds, "requested");

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        \App\Http\Flash::set('success', 'New Hire request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    public static function transferForm(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $requireHrOrAdmin();

        $badge = trim($_GET["badge"] ?? "");
        if ($badge === "") {
            return new Response(400, ["Content-Type" => "text/plain; charset=utf-8"], "Badge is required\n");
        }

        $pdo = self::getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            return new Response(404, ["Content-Type" => "text/plain; charset=utf-8"], "Person not found\n");
        }

        $personId = (int)$person["person_id"];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);

        $jobCodes = $jcRepo->listActive();
        $descMap = [];
        foreach ($jobCodes as $jc) {
            $descMap[(int)$jc["job_code_id"]] = $jc["description"] ?: "(No description)";
        }

        $curDesc = [];
        foreach ($currentIds as $jid) {
            if (isset($descMap[$jid])) {
                $curDesc[] = $descMap[$jid];
            }
        }

        $proxPrefill = htmlspecialchars((string)($person["prox_card_number"] ?? ""));
        $badgeEsc = htmlspecialchars((string)$person["badge_number"]);

        $html = View::render('hr/transfer', [
            'person' => $person,
            'curDesc' => $curDesc,
            'jobCodes' => $jobCodes,
            'old' => [
                'prox_card_number' => $proxPrefill,
                'badge_number' => $badgeEsc,
                'effective_date' => '',
                'notes' => '',
                'job_codes' => []
            ],
            'errors' => [],
            'badgeEsc' => $badgeEsc
        ]);

        return new Response(200, ["Content-Type" => "text/html; charset=utf-8"], $html);
    }

    public static function transferSubmit(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $u = $requireHrOrAdmin();

        $badge = trim($_POST["badge_number"] ?? "");
        try {
            Session::requireCsrfToken($_POST["csrf_token"] ?? null);
        } catch (\RuntimeException $e) {
            \App\Http\Flash::set('error', 'Invalid session token. Please try again.');
            header("Location: /hr/transfer?badge=" . urlencode($badge));
            exit;
        }

        $errors = [];
        $old = [
            'badge_number' => $badge,
            'effective_date' => self::getPost('effective_date'),
            'prox_card_number' => self::getPost('prox_card_number'),
            'notes' => trim($_POST['notes'] ?? ''),
            'job_codes' => self::getPostArray('job_codes'),
        ];

        $badgeNumber = self::validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $effectiveDate = self::validateRequiredDate($errors, 'effective_date', 'Effective Date');
        $proxCardNumber = self::validateRequiredDigits($errors, 'prox_card_number', 'Prox Card Number', 8);
        $newIds = self::validateJobCodes($errors);

        $pdo = self::getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            \App\Http\Flash::set('error', 'Person not found. Please start again.');
            header("Location: /people");
            exit;
        }

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');

            $jobCodes = $jcRepo->listActive();
            $currentIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
            $descMap = [];
            foreach ($jobCodes as $jc) {
                $descMap[(int)$jc['job_code_id']] = $jc['description'] ?: '(No description)';
            }
            $curDesc = [];
            foreach ($currentIds as $jid) {
                if (isset($descMap[$jid])) {
                    $curDesc[] = $descMap[$jid];
                }
            }

            $badgeEsc = htmlspecialchars((string)$person['badge_number']);

            $html = View::render('hr/transfer', [
                'person' => $person,
                'curDesc' => $curDesc,
                'jobCodes' => $jobCodes,
                'old' => $old,
                'errors' => $errors,
                'badgeEsc' => $badgeEsc
            ]);

            return new Response(422, ["Content-Type" => "text/html; charset=utf-8"], $html);
        }

        $personId = (int)$person['person_id'];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);
        $add = array_values(array_diff($newIds, $currentIds));
        $remove = array_values(array_diff($currentIds, $newIds));

        $reqRepo = new HrRequestRepository($pdo);
        $posRepo = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $reqId = $reqRepo->create([
                "request_type" => "transfer",
                "first_name" => $person["first_name"],
                "last_name" => $person["last_name"],
                "badge_number" => $badgeNumber,
                "prox_card_number" => $proxCardNumber,
                "effective_date" => $effectiveDate,
                "notes" => $old['notes'],
                "submitted_by" => ($u["username"] ?? "unknown"),
            ], []);

            $posRepo->insertPositions($reqId, $currentIds, "current");
            $posRepo->insertPositions($reqId, $newIds, "requested");
            $posRepo->insertPositions($reqId, $add, "add");
            $posRepo->insertPositions($reqId, $remove, "remove");

            $personRepo->upsertActive($badgeNumber, $person["first_name"], $person["last_name"], $proxCardNumber);
            $pjRepo->setActiveJobCodes($personId, $newIds, $effectiveDate);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        \App\Http\Flash::set('success', 'Transfer request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    public static function terminationForm(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $requireHrOrAdmin();

        $badge = trim($_GET["badge"] ?? "");
        if ($badge === "") {
            return new Response(400, ["Content-Type" => "text/plain; charset=utf-8"], "Badge is required\n");
        }

        $pdo = self::getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            return new Response(404, ["Content-Type" => "text/plain; charset=utf-8"], "Person not found\n");
        }

        $personId = (int)$person["person_id"];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);

        $jobCodes = $jcRepo->listActive();
        $descMap = [];
        foreach ($jobCodes as $jc) {
            $descMap[(int)$jc["job_code_id"]] = $jc["description"] ?: "(No description)";
        }

        $curDesc = [];
        foreach ($currentIds as $jid) {
            if (isset($descMap[$jid])) {
                $curDesc[] = $descMap[$jid];
            }
        }

        $proxPrefill = htmlspecialchars((string)($person["prox_card_number"] ?? ""));
        $badgeEsc = htmlspecialchars((string)$person["badge_number"]);

        $html = View::render('hr/termination', [
            'person' => $person,
            'curDesc' => $curDesc,
            'proxPrefill' => $proxPrefill,
            'badgeEsc' => $badgeEsc,
            'old' => [
                'effective_date' => '',
                'prox_card_number' => $proxPrefill,
                'notes' => ''
            ],
            'errors' => []
        ]);

        return new Response(200, ["Content-Type" => "text/html; charset=utf-8"], $html);
    }

    public static function terminationSubmit(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden
";
                exit;
            }
            return $u;
        };
        $u = $requireHrOrAdmin();

        $badge = trim($_POST["badge_number"] ?? "");
        self::checkCsrfToken("/hr/termination?badge=" . urlencode($badge));

        $errors = [];
        $old = [
            'badge_number' => $badge,
            'effective_date' => self::getPost('effective_date'),
            'prox_card_number' => self::getPost('prox_card_number'),
            'notes' => trim($_POST['notes'] ?? ''),
        ];

        $badgeNumber = self::validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $effectiveDate = self::validateRequiredDate($errors, 'effective_date', 'Termination Date');
        $proxCardNumber = self::validateOptionalDigits($errors, 'prox_card_number', 'Prox Card Number', 8);

        $pdo = self::getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            \App\Http\Flash::set('error', 'Person not found. Please start again.');
            header("Location: /people");
            exit;
        }

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');

            $jobCodes = $jcRepo->listActive();
            $currentIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
            $descMap = [];
            foreach ($jobCodes as $jc) {
                $descMap[(int)$jc['job_code_id']] = $jc['description'] ?: '(No description)';
            }

            $curDesc = [];
            foreach ($currentIds as $jid) {
                if (isset($descMap[$jid])) {
                    $curDesc[] = $descMap[$jid];
                }
            }

            $proxPrefill = htmlspecialchars((string)($person['prox_card_number'] ?? ''));
            $badgeEsc = htmlspecialchars((string)$person['badge_number']);

            $html = View::render('hr/termination', [
                'person' => $person,
                'curDesc' => $curDesc,
                'proxPrefill' => $proxPrefill,
                'badgeEsc' => $badgeEsc,
                'old' => $old,
                'errors' => $errors
            ]);

            return new Response(422, ["Content-Type" => "text/html; charset=utf-8"], $html);
        }

        $personId = (int)$person['person_id'];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);

        $reqRepo = new HrRequestRepository($pdo);
        $posRepo = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $reqId = $reqRepo->create([
                "request_type" => "termination",
                "first_name" => $person["first_name"],
                "last_name" => $person["last_name"],
                "badge_number" => $badgeNumber,
                "prox_card_number" => $proxCardNumber,
                "effective_date" => $effectiveDate,
                "notes" => $old['notes'],
                "submitted_by" => ($u["username"] ?? "unknown"),
            ], []);

            $posRepo->insertPositions($reqId, $currentIds, "current");
            $posRepo->insertPositions($reqId, $currentIds, "remove");

            $personRepo->setTerminated($personId);
            $pjRepo->endAll($personId, $effectiveDate);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        \App\Http\Flash::set('success', 'Termination request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    // ========================
    // Validation Helpers
    // ========================
    // Validation Helpers
    // ========================
    private static function getPost(string $key): string
    {
        return trim($_POST[$key] ?? "");
    }

    private static function getPostArray(string $key): array
    {
        $value = $_POST[$key] ?? [];
        if (!is_array($value)) {
            $value = [$value];
        }
        return array_values(array_map('trim', $value));
    }

    private static function addValidationError(array &$errors, string $field, string $message): void
    {
        $errors[$field][] = $message;
    }

    private static function validateRequiredString(array &$errors, string $key, string $label): string
    {
        $v = self::getPost($key);
        if ($v === "") {
            self::addValidationError($errors, $key, $label . ' is required.');
        }
        return $v;
    }

    private static function validateRequiredDate(array &$errors, string $key, string $label): string
    {
        $v = self::validateRequiredString($errors, $key, $label);
        if ($v !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            self::addValidationError($errors, $key, $label . ' must be a valid date.');
        }
        return $v;
    }

    private static function validateRequiredDigits(array &$errors, string $key, string $label, int $len): string
    {
        $v = self::validateRequiredString($errors, $key, $label);
        if ($v !== "" && !preg_match('/^\d{' . $len . '}$/', $v)) {
            self::addValidationError($errors, $key, $label . ' must be exactly ' . $len . ' digits.');
        }
        return $v;
    }

    private static function validateOptionalDigits(array &$errors, string $key, string $label, int $len): ?string
    {
        $v = self::getPost($key);
        if ($v === "") {
            return null;
        }
        if (!preg_match('/^\d{' . $len . '}$/', $v)) {
            self::addValidationError($errors, $key, $label . ' must be exactly ' . $len . ' digits if provided.');
            return null;
        }
        return $v;
    }

    private static function validateJobCodes(array &$errors): array
    {
        $jobCodes = self::getPostArray('job_codes');
        $ids = array_values(array_filter(array_unique(array_map('intval', $jobCodes))));
        if (count($ids) < 1) {
            self::addValidationError($errors, 'job_codes', 'Select at least one job code.');
        }
        if (count($ids) > 3) {
            self::addValidationError($errors, 'job_codes', 'Select no more than 3 job codes.');
        }
        return $ids;
    }

    private static function reqStr(string $key, string $label): string
    {
        $v = trim($_POST[$key] ?? "");
        if ($v === "") {
            throw new \RuntimeException($label . " is required");
        }
        return $v;
    }

    private static function reqDate(string $key, string $label): string
    {
        $v = self::reqStr($key, $label);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            throw new \RuntimeException($label . " must be a valid date (YYYY-MM-DD)");
        }
        return $v;
    }

    private static function reqDigits(string $key, string $label, int $len): string
    {
        $v = self::reqStr($key, $label);
        if (!preg_match('/^\d{' . $len . '}$/', $v)) {
            throw new \RuntimeException($label . " must be exactly {$len} digits");
        }
        return $v;
    }

    private static function jobCodesFromPost(): array
    {
        $jobCodes = $_POST["job_codes"] ?? [];
        $ids = array_values(array_filter(array_map("intval", is_array($jobCodes) ? $jobCodes : [])));
        $ids = array_values(array_unique($ids));
        if (count($ids) < 1) {
            throw new \RuntimeException("Select at least 1 job code");
        }
        if (count($ids) > 3) {
            throw new \RuntimeException("Select no more than 3 job codes");
        }
        return $ids;
    }
}
