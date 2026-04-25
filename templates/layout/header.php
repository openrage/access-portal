<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>KCC Access Portal</title>
    <link rel="stylesheet" href="/assets/app.css">
</head>

<body>
    <div class="header">
        <h1>KCC Access Portal</h1>
        <div class="nav">
            <button class="btn btn-transfer" type="button">
                <a href="/">Home</a>
            </button>
            <?php $user = \App\Security\Session::user(); ?>
            <?php if ($user && (in_array('hr', $user['roles'] ?? [], true) || in_array('admin', $user['roles'] ?? [], true))): ?>
                <div class="dropdown">
                    <button class="btn btn-transfer" type="button">
                        HR
                    </button>
                    <div class="dropdown-menu">
                        <a href="/hr/requests">HR Requests</a>
                        <a href="/hr/new-hire">New Hire</a>
                        <a href="/people">People</a>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($user && in_array('admin', $user['roles'] ?? [], true)): ?>
                <div class="dropdown">
                    <button class="btn btn-transfer" type="button">
                        Admin
                    </button>
                    <div class="dropdown-menu">
                        <a href="/admin/access-matrix">Access Matrix</a>
                        <a href="/admin/reconciliation">Reconciliation</a>
                        <a href="/admin/connector-mappings">Connector Mappings</a>
                        <a href="/admin/systems">Manage Systems</a>
                        <a href="/admin/job-codes">Manage Job Codes</a>
                        <a href="/admin/connectors">Connectors</a>
                    </div>
                </div>
        </div>
    <?php endif; ?>
    <button class="btn btn-transfer" type="button">
        <a href="/logout" class="logout">Logout</a>
    </button>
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