<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;

class HomeController
{
    private static function getPdo()
    {
        $db = require __DIR__ . '/../../config/database.php';
        return \App\Database\Connection::pdo($db);
    }

    public static function index(): Response
    {
        $u = self::requireLogin();
        $roles = $u["roles"] ?? [];

        $pdo = self::getPdo();

        $personRepo = new \App\Repositories\PersonRepository($pdo);
        $requestRepo = new \App\Repositories\HrRequestRepository($pdo);

        $activePeopleCount = $personRepo->countActive();
        $recentRequests    = $requestRepo->listRecent(5);
        $totalRequests     = $requestRepo->countRecent(30);

        $html = View::render('home/index', [
            'user'              => $u,
            'roles'             => $roles,
            'activePeopleCount' => $activePeopleCount,
            'recentRequests'    => $recentRequests,
            'totalRequests'     => $totalRequests
        ]);

        return new Response(200, ["Content-Type" => "text/html; charset=utf-8"], $html);
    }

    public static function me(): Response
    {
        $u = self::requireLogin();
        return new Response(200, ["Content-Type" => "application/json; charset=utf-8"], 
            json_encode($u, JSON_PRETTY_PRINT) . "\n"
        );
    }

    public static function admin(): Response
    {
        Session::requireRole("admin");
        return new Response(200, ["Content-Type" => "text/plain; charset=utf-8"], "Admin OK\n");
    }

    private static function requireLogin(): array
    {
        $u = Session::user();
        if (!$u) {
            header("Location: /login");
            exit;
        }
        return $u;
    }
}
