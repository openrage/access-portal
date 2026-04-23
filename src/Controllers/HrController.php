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

    private static function validateCsrfToken(string $redirectUrl): void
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
            'jobCodes' => $jobCodes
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

        try {
            $jobCodeIds = self::jobCodesFromPost();

            $data = [
                "request_type" => "new_hire",
                "first_name" => self::reqStr("first_name", "First Name"),
                "last_name" => self::reqStr("last_name", "Last Name"),
                "badge_number" => self::reqDigits("badge_number", "Badge Number", 7),
                "prox_card_number" => self::reqDigits("prox_card_number", "Prox Card Number", 8),
                "effective_date" => self::reqDate("effective_date", "Start Date"),
                "notes" => trim($_POST["notes"] ?? ""),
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
        } catch (\RuntimeException $e) {
            \App\Http\Flash::set('error', $e->getMessage());
            header("Location: /hr/new-hire");
            exit;
        }
    }

    // ========================
    // Transfer
    // ========================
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
        $options = "";
        $descMap = [];
        foreach ($jobCodes as $jc) {
            $descMap[(int)$jc["job_code_id"]] = $jc["description"] ?: "(No description)";
            $label = htmlspecialchars($jc["job_code"] . " " . $jc["description"]);
            $options .= '<option value="' . (int)$jc["job_code_id"] . '">' . $label . '</option>';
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
            'options' => $options,
            'proxPrefill' => $proxPrefill,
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

        try {
            $badge = self::reqDigits("badge_number", "Badge Number", 7);
            $effective = self::reqDate("effective_date", "Effective Date");
            $prox = self::reqDigits("prox_card_number", "Prox Card Number", 8);
            $newIds = self::jobCodesFromPost();

            $pdo = self::getPdo();

            $personRepo = new PersonRepository($pdo);
            $pjRepo = new PersonJobCodeRepository($pdo);
            $reqRepo = new HrRequestRepository($pdo);
            $posRepo = new HrRequestPositionRepository($pdo);

            $person = $personRepo->findByBadge($badge);
            if (!$person) {
                return new Response(404, ["Content-Type" => "text/plain; charset=utf-8"], "Person not found\n");
            }

            $personId = (int)$person["person_id"];
            $currentIds = $pjRepo->listActiveJobCodeIds($personId);

            $add = array_values(array_diff($newIds, $currentIds));
            $remove = array_values(array_diff($currentIds, $newIds));

            $pdo->beginTransaction();
            try {
                $reqId = $reqRepo->create([
                    "request_type" => "transfer",
                    "first_name" => $person["first_name"],
                    "last_name" => $person["last_name"],
                    "badge_number" => $badge,
                    "prox_card_number" => $prox,
                    "effective_date" => $effective,
                    "notes" => trim($_POST["notes"] ?? ""),
                    "submitted_by" => ($u["username"] ?? "unknown"),
                ], []);

                $posRepo->insertPositions($reqId, $currentIds, "current");
                $posRepo->insertPositions($reqId, $newIds, "requested");
                $posRepo->insertPositions($reqId, $add, "add");
                $posRepo->insertPositions($reqId, $remove, "remove");

                // Update person current state
                $personRepo->upsertActive($badge, $person["first_name"], $person["last_name"], $prox);
                $pjRepo->setActiveJobCodes($personId, $newIds, $effective);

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
        } catch (\RuntimeException $e) {
            \App\Http\Flash::set('error', $e->getMessage());
            header("Location: /hr/transfer?badge=" . urlencode($badge));
            exit;
        }
    }

    // ========================
    // Termination
    // ========================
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
            'badgeEsc' => $badgeEsc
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
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $u = $requireHrOrAdmin();

        $badge = trim($_POST["badge_number"] ?? "");
        self::validateCsrfToken("/hr/termination?badge=" . urlencode($badge));

        try {
            $badge = self::reqDigits("badge_number", "Badge Number", 7);
            $effective = self::reqDate("effective_date", "Termination Date");
            $prox = self::optDigits("prox_card_number", "Prox Card Number", 8);

            $pdo = self::getPdo();

            $personRepo = new PersonRepository($pdo);
            $pjRepo = new PersonJobCodeRepository($pdo);
            $reqRepo = new HrRequestRepository($pdo);
            $posRepo = new HrRequestPositionRepository($pdo);

            $person = $personRepo->findByBadge($badge);
            if (!$person) {
                return new Response(404, ["Content-Type" => "text/plain; charset=utf-8"], "Person not found\n");
            }

            $personId = (int)$person["person_id"];
            $currentIds = $pjRepo->listActiveJobCodeIds($personId);

            $pdo->beginTransaction();
            try {
                $reqId = $reqRepo->create([
                    "request_type" => "termination",
                    "first_name" => $person["first_name"],
                    "last_name" => $person["last_name"],
                    "badge_number" => $badge,
                    "prox_card_number" => $prox,
                    "effective_date" => $effective,
                    "notes" => trim($_POST["notes"] ?? ""),
                    "submitted_by" => ($u["username"] ?? "unknown"),
                ], []);

                $posRepo->insertPositions($reqId, $currentIds, "current");
                $posRepo->insertPositions($reqId, $currentIds, "remove");

                $personRepo->setTerminated($personId);
                $pjRepo->endAll($personId, $effective);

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
        } catch (\RuntimeException $e) {
            \App\Http\Flash::set('error', $e->getMessage());
            header("Location: /hr/termination?badge=" . urlencode($badge));
            exit;
        }
    }

    // ========================
    // Validation Helpers (copied from old code)
    // ========================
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
