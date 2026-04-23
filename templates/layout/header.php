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
            <a href="/">Home</a>
            <a href="/hr/requests">HR Requests</a>
            <a href="/hr/new-hire">New Hire</a>
            <a href="/people">People</a>
            <?php if (isset($user) && in_array('admin', $user['roles'] ?? [], true)): ?>
                <a href="/admin">Admin</a>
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
