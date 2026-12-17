<?php
/**
 * Standalone error page used by abort_page() (403, 404, 405, 422, 500).
 * Expects: $errorCode (int), $errorTitle (string), $errorMessage (string).
 */
$loggedIn = current_user() !== null;
$homeLink = $loggedIn ? 'index.php' : 'login.php';
$homeLabel = $loggedIn ? 'Back to newsfeed' : 'Go to login';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($errorTitle) ?> · ConnectSphere</title>
  <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="error-layout">
  <main class="error-card">
    <a class="brand error-brand" href="<?= e($homeLink) ?>">
      <span class="brand-mark"><?= icon('globe', 22) ?></span>
      <span class="brand-name">ConnectSphere</span>
    </a>
    <p class="error-code"><?= (int) $errorCode ?></p>
    <h1><?= e($errorTitle) ?></h1>
    <p class="error-message"><?= e($errorMessage) ?></p>
    <div class="error-actions">
      <a class="btn btn-primary" href="<?= e($homeLink) ?>"><?= icon('home', 17) ?> <?= e($homeLabel) ?></a>
      <button type="button" class="btn btn-light" onclick="history.back()"><?= icon('arrow-left', 17) ?> Go back</button>
    </div>
  </main>
</body>
</html>
