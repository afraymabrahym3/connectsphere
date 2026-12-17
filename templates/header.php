<?php
/**
 * Shared page header.
 *
 * Expected variables (set before include):
 *   $pageTitle    string
 *   $authLayout   bool    (optional, default false)
 *   For app pages: $viewer or $user (the logged-in user array), $activeNav string,
 *   $pageClass string optional. Optional: $searchQuery, $pendingNavCount
 */

// Pages name the logged-in user either $viewer (most pages) or $user
// (edit_profile.php, logout.php); accept either one here.
$user = $user ?? $viewer ?? null;
$pageTitle = $pageTitle ?? 'ConnectSphere';
$authLayout = $authLayout ?? false;
$activeNav = $activeNav ?? '';
$pageClass = $pageClass ?? '';
$searchQuery = $searchQuery ?? '';
$flashes = take_flashes();

if (!$authLayout) {
    $pendingNavCount = $pendingNavCount ?? pending_request_count($pdo, (int) $user['user_id']);
}
$flashIcons = ['success' => 'check', 'error' => 'x', 'info' => 'info'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#1877f2">
  <meta name="description" content="ConnectSphere — a lightweight, database-backed campus social network.">
  <title><?= e($pageTitle) ?> · ConnectSphere</title>
  <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="<?= $authLayout ? 'auth-layout' : 'app-layout' ?>">

<?php if ($authLayout): ?>
  <div class="auth-shell">
    <aside class="auth-brand">
      <div class="auth-brand-inner">
        <a class="auth-logo" href="login.php">
          <span class="brand-mark brand-mark-lg"><?= icon('globe', 28) ?></span>
          <span>ConnectSphere</span>
        </a>
        <p class="auth-kicker">Campus social, cleanly connected</p>
        <h1>Your people.<br>Your groups.<br>Your corner of campus.</h1>
        <p class="auth-tagline">Share updates, keep friendships mutual, and give every interest group its own members-only space.</p>
        <ul class="auth-points">
          <li>
            <span class="auth-point-icon"><?= icon('users', 20) ?></span>
            <span><strong>Friendships are mutual by design.</strong> A request stays pending until the other person accepts.</span>
          </li>
          <li>
            <span class="auth-point-icon"><?= icon('shield', 20) ?></span>
            <span><strong>Privacy lives in the query.</strong> Friends Only posts never reach the wrong feed.</span>
          </li>
          <li>
            <span class="auth-point-icon"><?= icon('groups', 20) ?></span>
            <span><strong>Groups have their own front door.</strong> Join a topic, then post and react inside it.</span>
          </li>
        </ul>
        <p class="auth-footnote">Built on a normalized MySQL schema · PHP 8 + PDO prepared statements</p>
      </div>
    </aside>

    <main class="auth-content">
      <div class="auth-content-inner">
        <?php if ($flashes): ?>
          <div class="flash-stack">
            <?php foreach ($flashes as $flash):
                $flashType = in_array($flash['type'], ['success', 'error', 'info'], true) ? $flash['type'] : 'info';
                ?>
              <div class="flash flash-<?= e($flashType) ?>" role="<?= $flashType === 'error' ? 'alert' : 'status' ?>">
                <span class="flash-icon"><?= icon($flashIcons[$flashType], 18) ?></span>
                <span class="flash-text"><?= e($flash['message']) ?></span>
                <button type="button" class="flash-close" aria-label="Dismiss message" data-dismiss-flash><?= icon('x', 16) ?></button>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
<?php else: ?>
  <a class="skip-link" href="#main-content">Skip to content</a>
  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="index.php" aria-label="ConnectSphere home">
        <span class="brand-mark"><?= icon('globe', 22) ?></span>
        <span class="brand-name">ConnectSphere</span>
      </a>

      <form class="topbar-search" action="friends.php" method="get" role="search">
        <input type="hidden" name="tab" value="find">
        <label class="sr-only" for="nav-search">Search people by username</label>
        <span class="search-icon"><?= icon('search', 16) ?></span>
        <input id="nav-search" type="search" name="q" placeholder="Search people…" value="<?= e($searchQuery) ?>" maxlength="30" autocomplete="off">
      </form>

      <nav class="topnav" aria-label="Primary navigation">
        <a class="topnav-link<?= $activeNav === 'feed' ? ' is-active' : '' ?>" href="index.php"<?= $activeNav === 'feed' ? ' aria-current="page"' : '' ?>>
          <?= icon('home', 19) ?><span>Feed</span>
        </a>
        <a class="topnav-link<?= $activeNav === 'friends' ? ' is-active' : '' ?>" href="friends.php"<?= $activeNav === 'friends' ? ' aria-current="page"' : '' ?>>
          <?= icon('users', 19) ?><span>Friends</span>
          <?php if ($pendingNavCount > 0): ?><span class="nav-badge" aria-label="<?= $pendingNavCount ?> pending friend requests"><?= $pendingNavCount ?></span><?php endif; ?>
        </a>
        <a class="topnav-link<?= $activeNav === 'groups' ? ' is-active' : '' ?>" href="groups.php"<?= $activeNav === 'groups' ? ' aria-current="page"' : '' ?>>
          <?= icon('groups', 20) ?><span>Groups</span>
        </a>
      </nav>

      <div class="topbar-user">
        <a class="topbar-profile" href="profile.php" title="My profile">
          <?= avatar_html($user, 'sm') ?>
          <span class="topbar-username">@<?= e($user['username']) ?></span>
        </a>
        <a class="icon-btn" href="edit_profile.php" title="Edit profile" aria-label="Edit profile"><?= icon('edit', 18) ?></a>
        <form method="post" action="logout.php" class="inline-form">
          <?= csrf_field() ?>
          <button type="submit" class="icon-btn" title="Log out" aria-label="Log out"><?= icon('logout', 18) ?></button>
        </form>
      </div>
    </div>
  </header>

  <main class="page <?= e($pageClass) ?>" id="main-content">
    <?php if ($flashes): ?>
      <div class="flash-stack page-flashes">
        <?php foreach ($flashes as $flash):
            $flashType = in_array($flash['type'], ['success', 'error', 'info'], true) ? $flash['type'] : 'info';
            ?>
          <div class="flash flash-<?= e($flashType) ?>" role="<?= $flashType === 'error' ? 'alert' : 'status' ?>">
            <span class="flash-icon"><?= icon($flashIcons[$flashType], 18) ?></span>
            <span class="flash-text"><?= e($flash['message']) ?></span>
            <button type="button" class="flash-close" aria-label="Dismiss message" data-dismiss-flash><?= icon('x', 16) ?></button>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
<?php endif; ?>
