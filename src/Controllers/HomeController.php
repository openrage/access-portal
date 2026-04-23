<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;

class HomeController extends BaseController
{
    public function index(): Response
    {
        $u = $this->requireLogin();
        $roles = $u["roles"] ?? [];

        $pdo = $this->getPdo();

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

    public function me(): Response
    {
        $u = $this->requireLogin();
        return new Response(
            200,
            ["Content-Type" => "application/json; charset=utf-8"],
            json_encode($u, JSON_PRETTY_PRINT) . "\n"
        );
    }

    public function admin(): Response
    {
        Session::requireRole("admin");
        return new Response(200, ["Content-Type" => "text/plain; charset=utf-8"], "Admin OK\n");
    }
}
