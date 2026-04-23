<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;
use App\Database\Connection;

class PersonController extends BaseController
{
    public function index(): Response
    {
        Session::requireRole("admin");

        $pdo = $this->getPdo();
        $repo = new \App\Repositories\PersonRepository($pdo);
        $rows = $repo->listActiveWithPositions(300);

        return $this->render('people/index', [
            'rows' => $rows
        ]);
    }
}
