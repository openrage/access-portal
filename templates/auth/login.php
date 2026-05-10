<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="max-width:420px;margin:48px auto 0">
    <div class="form-container">
        <h2 style="margin:0 0 4px;font-size:1.4rem;font-weight:600;color:#1a1a2e">Sign In</h2>
        <p style="margin:0 0 24px;color:#6b7280;font-size:0.9rem">KCC Access Portal</p>

        <?php if (!empty($error)): ?>
            <div style="background:#fde8ea;border:1px solid #f5c6cb;border-left:4px solid #dc3545;
                        border-radius:6px;padding:10px 14px;margin-bottom:20px;
                        font-size:0.9rem;color:#721c24;font-weight:500">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="/login">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

            <div class="form-group">
                <label>Username</label>
                <input type="text" name="username" autofocus required autocomplete="username"
                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" required autocomplete="current-password">
            </div>

            <div class="form-actions" style="margin-top:8px">
                <button type="submit" class="btn btn-transfer" style="width:100%;justify-content:center">Sign In</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>
