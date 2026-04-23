<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;
use App\Database\Connection;

class PersonController
{
    public static function index(): Response
    {
        Session::requireRole("admin");

        $pdo = Connection::pdo(require __DIR__ . '/../../config/database.php');
        $repo = new \App\Repositories\PersonRepository($pdo);
        $rows = $repo->listActiveWithPositions(300);

        $html = View::render('people/index', [
            'rows' => $rows
        ]);

        return new Response(200, ["Content-Type" => "text/html; charset=utf-8"], $html);
    }
}
