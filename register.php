<?php
/**
 * ConnectSphere — create an account.
 * Validates on the server, hashes the password, then logs the new user in.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require_guest();

$errors = [];
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $username = trim((string) ($_POST['username'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username)) {
        $errors[] = 'Username must be 3–30 characters using letters, numbers, underscores, or periods.';
    }
    if ($email === '' || mb_strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if (mb_strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Password must include at least one letter and one number.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'The two passwords do not match.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare('SELECT 1 FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        if ($stmt->fetchColumn()) {
            $errors[] = 'That username is already taken. Try another one.';
        }

        $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetchColumn()) {
            $errors[] = 'An account with that email already exists. Try logging in instead.';
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)'
            );
            $stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $newUserId = (int) $pdo->lastInsertId();

            login_user($newUserId);
            flash('success', 'Welcome to ConnectSphere, @' . $username . '! Your account is ready.');
            redirect('index.php');
        } catch (PDOException $e) {
            if (is_duplicate_key($e)) {
                $errors[] = 'That username or email was just registered. Please choose another.';
            } else {
                throw $e;
            }
        }
    }
}

if ($errors) {
    http_response_code(422);
}

$pageTitle = 'Create your account';
$authLayout = true;
require __DIR__ . '/templates/header.php';
?>
<div class="auth-card">
  <div class="auth-card-head">
    <p class="eyebrow">Join ConnectSphere</p>
    <h2>Create your account</h2>
    <p class="muted">It takes less than a minute. Your email is never shown on your profile.</p>
  </div>

  <?php render_error_list($errors); ?>

  <form method="post" action="register.php" class="form-stack" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="username">Username</label>
      <input id="username" name="username" type="text" value="<?= e($username) ?>" required minlength="3" maxlength="30"
             pattern="[A-Za-z0-9_.]{3,30}" autocomplete="username" placeholder="e.g. jordan_lee" aria-describedby="username-hint">
      <p class="field-hint" id="username-hint">3–30 characters: letters, numbers, underscores, or periods.</p>
    </div>
    <div class="field">
      <label for="email">Email address</label>
      <input id="email" name="email" type="email" value="<?= e($email) ?>" required maxlength="255"
             autocomplete="email" placeholder="you@campus.edu">
    </div>
    <div class="field-row">
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password"
               placeholder="At least 8 characters" aria-describedby="password-hint">
        <p class="field-hint" id="password-hint">Use at least 8 characters with a letter and a number.</p>
      </div>
      <div class="field">
        <label for="confirm_password">Confirm password</label>
        <input id="confirm_password" name="confirm_password" type="password" required minlength="8" autocomplete="new-password"
               placeholder="Repeat your password">
      </div>
    </div>
    <button type="submit" class="btn btn-primary btn-block btn-lg">Create account</button>
  </form>

  <p class="auth-switch">Already have an account? <a class="link" href="login.php">Log in</a></p>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
