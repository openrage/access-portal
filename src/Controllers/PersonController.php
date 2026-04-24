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

    public function export(): void
    {
        Session::requireRole("admin");

        $pdo = $this->getPdo();
        $repo = new \App\Repositories\PersonRepository($pdo);

        $search = $this->getQuery('search');

        // Get all matching rows (no pagination for export)
        $rows = $repo->listActiveWithSearch($search);

        $headers = ['Badge Number', 'First Name', 'Last Name', 'Prox Card', 'Hire Date', 'Positions'];
        $csvRows = [];

        foreach ($rows as $row) {
            $hireDate = '';
            if (!empty($row['hire_date'])) {
                $hireDate = date('Y-m-d', strtotime((string)$row['hire_date']));
            }

            $csvRows[] = [
                (string)$row['badge_number'],
                (string)$row['first_name'],
                (string)$row['last_name'],
                (string)($row['prox_card_number'] ?? ''),
                $hireDate,
                (string)($row['positions_display'] ?? '')
            ];
        }

        $date = date('Y-m-d');
        $filename = "active-people-{$date}.csv";
        $this->exportCsv($filename, $headers, $csvRows);
    }
}
