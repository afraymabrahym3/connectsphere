<?php
/**
 * Friendly setup page shown when the database connection fails.
 * Expects: $dbErrorMessage (string).
 */
$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Database connection failed · ConnectSphere</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="error-layout">
  <main class="error-card">
    <a class="brand error-brand" href="login.php">
      <span class="brand-mark"><?= icon('globe', 22) ?></span>
      <span class="brand-name">ConnectSphere</span>
    </a>
    <p class="error-code">500</p>
    <h1>Database connection failed</h1>
    <p class="error-message">ConnectSphere could not reach the <code>connectsphere</code> database. Start MySQL in the XAMPP Control Panel and import <code>database/connectsphere.sql</code> with phpMyAdmin. If your MySQL credentials differ, update <code>config/db.php</code>.</p>
    <?php if ($isLocal && !empty($dbErrorMessage)): ?>
      <pre class="error-detail"><?= e($dbErrorMessage) ?></pre>
    <?php endif; ?>
    <div class="error-actions">
      <a class="btn btn-primary" href="login.php">Try again</a>
    </div>
  </main>
</body>
</html>
