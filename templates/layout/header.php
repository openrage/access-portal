<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KCC Access Portal</title>
    <link rel="stylesheet" href="/assets/app.css">
</head>

<body>
    <div class="header">
        <h1>KCC Access Portal</h1>
        <nav class="nav">
            <a href="/">Home</a>
            <?php $user = \App\Security\Session::user(); ?>
            <?php if ($user && (in_array('hr', $user['roles'] ?? [], true) || in_array('admin', $user['roles'] ?? [], true))): ?>
                <div class="dropdown">
                    <button class="btn btn-nav" type="button">HR &#9662;</button>
                    <div class="dropdown-menu">
                        <a href="/hr/requests">HR Requests</a>
                        <a href="/hr/new-hire">New Hire</a>
                        <a href="/people">People</a>
                        <a href="/hr/terminated-people">Terminated</a>
                    </div>
                </div>
            <?php endif; ?>
            <?php
            $roles = $user['roles'] ?? [];
            $canReports = in_array('hr', $roles, true) || in_array('admin', $roles, true)
                       || in_array('reports', $roles, true) || in_array('auditor', $roles, true);
            ?>
            <?php if ($user && $canReports): ?>
                <div class="dropdown">
                    <button class="btn btn-nav" type="button">Reports &#9662;</button>
                    <div class="dropdown-menu">
                        <a href="/reports">All Reports</a>
                        <div class="dropdown-divider"></div>
                        <a href="/reports/hr-activity">HR Activity</a>
                        <a href="/reports/employee-movement">Employee Movement</a>
                        <a href="/reports/turnover">Turnover</a>
                        <a href="/reports/anniversaries">Service Anniversaries</a>
                        <a href="/reports/hr-compliance">HR Compliance</a>
                        <div class="dropdown-divider"></div>
                        <a href="/reports/compliance" style="font-weight:600;color:#c53030">&#9888; Ghost Compliance</a>
                        <a href="/reports/ghost-access">Ghost Access</a>
                        <a href="/reports/reconciliation">Reconciliation</a>
                        <a href="/reports/access-matrix">Access Matrix</a>
                        <a href="/reports/audit-trail">Audit Trail</a>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($user && in_array('admin', $roles, true)): ?>
                <div class="dropdown">
                    <button class="btn btn-nav" type="button">Admin &#9662;</button>
                    <div class="dropdown-menu">
                        <a href="/admin/access-matrix">Access Matrix</a>
                        <a href="/admin/reconciliation">Reconciliation</a>
                        <div class="dropdown-divider"></div>
                        <a href="/admin/systems">Manage Systems</a>
                        <a href="/admin/job-codes">Manage Job Codes</a>
                        <a href="/admin/departments">Manage Departments</a>
                        <a href="/admin/connectors">Connectors</a>
                        <a href="/admin/custom-fields">Custom Fields</a>
                        <div class="dropdown-divider"></div>
                        <a href="/admin/users">Users &amp; Roles</a>
                        <a href="/admin/ad-sync">AD Group Sync</a>
                        <div class="dropdown-divider"></div>
                        <a href="/hr/audit-log">Audit Log</a>
                    </div>
                </div>
            <?php endif; ?>
            <a href="/logout" class="nav-logout">Logout</a>
        </nav>
    </div>

    <div class="container">
        <?php
        $flash = \App\Http\Flash::get();
        if ($flash):
        ?>
            <?php
                $flashClass = match($flash['type']) {
                    'success' => 'flash-success',
                    'info'    => 'flash-info',
                    default   => 'flash-error',
                };
            ?>
            <div class="flash <?= $flashClass ?>">
                <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>
