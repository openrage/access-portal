<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>KCC Access Portal</title>
    <link rel="stylesheet" href="/assets/app.css">
    <style>
        .header .nav {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
        }

        .header .nav .dropdown {
            position: relative;
            display: inline-block;
            margin: 0 15px;
        }

        .header .nav .dropdown-menu {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            background: white;
            border: 1px solid #ccc;
            border-radius: 4px;
            min-width: 180px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.12);
            z-index: 1000;
            padding: 0;
        }

        .header .nav .dropdown:hover .dropdown-menu {
            display: block;
        }

        .header .nav .dropdown-menu a {
            display: block;
            padding: 10px 14px;
            color: #333;
            text-decoration: none;
            background: white;
        }

        .header .nav .dropdown-menu a:hover {
            background: #f4f6f9;
            color: #1a3c6e;
        }

        .header .nav .dropdown button {
            margin: 0;
        }
    </style>
</head>

<body>
    <div class="header">
        <h1>KCC Access Portal</h1>
        <div class="nav">
            <a href="/">Home</a>
            <a href="/hr/requests">HR Requests</a>
            <a href="/hr/new-hire">New Hire</a>
            <a href="/people">People</a>
            <?php if (isset($user) && in_array('admin', $user['roles'] ?? [], true)): ?>
                <div class="dropdown">
                    <button class="btn btn-transfer" type="button">
                        Admin
                    </button>
                    <div class="dropdown-menu">
                        <a href="/admin/access-matrix">Access Matrix</a>
                        <a href="/admin/systems">Manage Systems</a>
                        <a href="/admin/job-codes">Manage Job Codes</a>
                    </div>
                </div>
            <?php endif; ?>
            <a href="/logout" class="logout">Logout</a>
        </div>
    </div>

    <div class="container">
        <?php
        $flash = \App\Http\Flash::get();
        if ($flash):
        ?>
            <div class="<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
                <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>