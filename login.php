<?php
/**
 * ConnectSphere — login with email or username + password_verify().
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require_guest();

$errors = [];
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $errors[] = 'Enter your email or username and your password.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT user_id, username, email, password_hash FROM users WHERE email = ? OR username = ? LIMIT 1'
        );
        $stmt->execute([$identifier, $identifier]);
        $account = $stmt->fetch();

        if ($account && password_verify($password, $account['password_hash'])) {
            // Upgrade the stored hash automatically if PHP's default algorithm changes.
            if (password_needs_rehash($account['password_hash'], PASSWORD_DEFAULT)) {
                $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
                $update->execute([password_hash($password, PASSWORD_DEFAULT), (int) $account['user_id']]);
            }

            login_user((int) $account['user_id']);
            flash('success', 'Welcome back, @' . $account['username'] . '!');
            redirect('index.php');
        }

        // Generic message: do not reveal whether the account exists.
        $errors[] = 'Incorrect email/username or password. Please try again.';
    }
}

if ($errors) {
    http_response_code(422);
}

$pageTitle = 'Log in';
$authLayout = true;
require __DIR__ . '/templates/header.php';

if (isset($_GET['logged_out'])) {
    echo '<div class="alert alert-info" role="status">' . icon('info', 17) . '<span>You have been logged out. See you soon!</span></div>';
}
?>
<div class="auth-card">
  <div class="auth-card-head">
    <p class="eyebrow">Welcome back</p>
    <h2>Log in to ConnectSphere</h2>
    <p class="muted">Pick up where your friends and groups left off.</p>
  </div>

  <?php render_error_list($errors); ?>

  <form method="post" action="login.php" class="form-stack" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="identifier">Email or username</label>
      <input id="identifier" name="identifier" type="text" value="<?= e($identifier) ?>" required maxlength="255"
             autocomplete="username" placeholder="alex@connectsphere.test or alex_morgan" autofocus>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" required autocomplete="current-password" placeholder="Your password">
    </div>
    <button type="submit" class="btn btn-primary btn-block btn-lg">Log in</button>
  </form>

  <div class="demo-box">
    <div class="demo-box-title"><?= icon('sparkles', 16) ?> Demo accounts</div>
    <p>Try <button type="button" class="demo-fill" data-demo-user="alex_morgan">alex_morgan</button>,
       <button type="button" class="demo-fill" data-demo-user="priya_sharma">priya_sharma</button>, or
       <button type="button" class="demo-fill" data-demo-user="hana_sato">hana_sato</button>.
       Password for all demo users: <code>Password123!</code></p>
    <p class="demo-note">Alex has pending friend requests and friends-only posts waiting in the feed.</p>
  </div>

  <p class="auth-switch">New to ConnectSphere? <a class="link" href="register.php">Create an account</a></p>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
