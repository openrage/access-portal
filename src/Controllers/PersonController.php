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

        $search = $this->getQuery('search');
        $page = max(1, (int)$this->getQuery('page'));
        $perPage = 25;
        $offset = ($page - 1) * $perPage;

        $rows = $repo->listActiveWithSearchAndPagination($search, $perPage, $offset);
        $total = $repo->countActiveWithSearch($search);
        $totalPages = (int)ceil($total / $perPage);

        return $this->render('people/index', [
            'rows' => $rows,
            'search' => $search,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
            'perPage' => $perPage,
            'offset' => $offset
        ]);
    }
}
