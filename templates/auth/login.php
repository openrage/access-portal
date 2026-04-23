<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Login</h2>

<?php if (!empty($error)): ?>
    <p style="color: red; font-weight: bold;"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>

<form method="POST" action="/login">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <label>Username: <input name="username" autofocus required></label><br /><br />
    <label>Password: <input name="password" type="password" required></label><br /><br />
    <button type="submit">Login</button>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>