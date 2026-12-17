<?php
/**
 * ConnectSphere — logout.
 * POST (with CSRF token) destroys the session; GET shows a small confirmation.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?: '/',
            'domain'   => $params['domain'] ?? '',
            'secure'   => (bool) ($params['secure'] ?? false),
            'httponly' => (bool) ($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();

    redirect('login.php?logged_out=1');
}

$user = current_user();
if (!$user) {
    redirect('login.php');
}

$pageTitle = 'Log out';
$authLayout = true;
require __DIR__ . '/templates/header.php';
?>
<div class="auth-card auth-card-narrow">
  <div class="auth-card-head">
    <p class="eyebrow">See you soon</p>
    <h2>Log out of ConnectSphere?</h2>
    <p class="muted">You are signed in as <strong>@<?= e($user['username']) ?></strong>. You can log back in at any time.</p>
  </div>
  <div class="confirm-actions">
    <form method="post" action="logout.php" class="inline-form">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-primary btn-lg"><?= icon('logout', 18) ?> Log out</button>
    </form>
    <a class="btn btn-light btn-lg" href="index.php"><?= icon('arrow-left', 18) ?> Stay signed in</a>
  </div>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
