<?php
/**
 * ConnectSphere — friends hub: accepted friends, incoming requests,
 * outgoing pending requests, and people search.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

$rawQ = $_GET['q'] ?? '';
$q = is_string($rawQ) ? mb_substr(trim($rawQ), 0, 30) : '';

$rawTab = $_GET['tab'] ?? 'friends';
$tab = is_string($rawTab) && in_array($rawTab, ['friends', 'requests', 'sent', 'find'], true) ? $rawTab : 'friends';
if ($q !== '') {
    $tab = 'find';
}

$friends = list_friends($pdo, $viewerId);
$incoming = list_incoming_requests($pdo, $viewerId);
$outgoing = list_outgoing_requests($pdo, $viewerId);
$friendCount = count($friends);
$incomingCount = count($incoming);
$outgoingCount = count($outgoing);

$people = [];
if ($tab === 'find') {
    // Empty search box: suggest people with no Accepted/Pending connection yet.
    // With a query: search all usernames (accepted friends are listed last).
    $people = $q === ''
        ? find_people($pdo, $viewerId, null, 12, true)
        : find_people($pdo, $viewerId, $q, 24, false);
}

$returnTo = 'friends.php?tab=' . $tab;
if ($tab === 'find' && $q !== '') {
    $returnTo .= '&q=' . rawurlencode($q);
}
$searchQuery = $q;

$pageTitle = 'Friends';
$activeNav = 'friends';
$pageClass = 'page-medium';
require __DIR__ . '/templates/header.php';
?>
<div class="page-heading">
  <div>
    <p class="eyebrow">Connections</p>
    <h1>Friends</h1>
    <p class="lead">Send a request, accept the ones waiting for you, or find someone new by username.</p>
  </div>
  <a class="btn btn-primary" href="friends.php?tab=find"><?= icon('search', 17) ?> Find people</a>
</div>

<section class="card friends-toolbar">
  <nav class="tabs" aria-label="Friends sections">
    <a class="tab<?= $tab === 'friends' ? ' is-active' : '' ?>" href="friends.php?tab=friends"<?= $tab === 'friends' ? ' aria-current="page"' : '' ?>>
      My friends <span class="tab-count"><?= $friendCount ?></span>
    </a>
    <a class="tab<?= $tab === 'requests' ? ' is-active' : '' ?>" href="friends.php?tab=requests"<?= $tab === 'requests' ? ' aria-current="page"' : '' ?>>
      Requests <?php if ($incomingCount > 0): ?><span class="tab-count tab-count-accent"><?= $incomingCount ?></span><?php endif; ?>
    </a>
    <a class="tab<?= $tab === 'sent' ? ' is-active' : '' ?>" href="friends.php?tab=sent"<?= $tab === 'sent' ? ' aria-current="page"' : '' ?>>
      Sent <span class="tab-count"><?= $outgoingCount ?></span>
    </a>
    <a class="tab<?= $tab === 'find' ? ' is-active' : '' ?>" href="friends.php?tab=find"<?= $tab === 'find' ? ' aria-current="page"' : '' ?>>
      Find people
    </a>
  </nav>

  <form class="people-search-form" method="get" action="friends.php" role="search">
    <input type="hidden" name="tab" value="find">
    <label class="sr-only" for="people-q">Search users by username</label>
    <div class="search-control">
      <span class="search-icon"><?= icon('search', 16) ?></span>
      <input id="people-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Search by username…" maxlength="30" autocomplete="off">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
    </div>
  </form>
</section>

<?php if ($tab === 'friends'): ?>
  <?php if (!$friends): ?>
    <section class="card empty-state">
      <span class="empty-icon"><?= icon('users', 28) ?></span>
      <h2>No friends yet</h2>
      <p>Find classmates by username and send your first friend request. Once they accept, your Friends Only posts become visible to each other.</p>
      <a class="btn btn-primary" href="friends.php?tab=find"><?= icon('user-plus', 17) ?> Find people</a>
    </section>
  <?php else: ?>
    <section class="card people-card" aria-label="My friends">
      <?php foreach ($friends as $person): ?>
        <div class="person-row">
          <a class="avatar-link" href="<?= e(profile_url((int) $person['user_id'])) ?>" aria-label="View @<?= e($person['username']) ?>’s profile">
            <?= avatar_html($person, 'md') ?>
          </a>
          <div class="person-info">
            <a class="person-name" href="<?= e(profile_url((int) $person['user_id'])) ?>">@<?= e($person['username']) ?></a>
            <p class="person-bio"><?= e($person['bio'] ?: 'No bio yet.') ?></p>
            <p class="person-meta"><?= icon('check', 13) ?> Friends since <?= e(format_date($person['friends_since'])) ?></p>
          </div>
          <div class="person-actions">
            <a class="btn btn-light btn-sm" href="<?= e(profile_url((int) $person['user_id'])) ?>">View profile</a>
            <?php person_action_buttons('Accepted', null, $viewerId, (int) $person['user_id'], $returnTo); ?>
          </div>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>

<?php elseif ($tab === 'requests'): ?>
  <?php if (!$incoming): ?>
    <section class="card empty-state">
      <span class="empty-icon"><?= icon('user-check', 28) ?></span>
      <h2>No requests waiting</h2>
      <p>You are all caught up. New incoming friend requests will appear here until you accept or decline them.</p>
      <a class="btn btn-light" href="friends.php?tab=find"><?= icon('search', 16) ?> Find people</a>
    </section>
  <?php else: ?>
    <section class="card people-card" aria-label="Incoming friend requests">
      <?php foreach ($incoming as $person): ?>
        <div class="person-row">
          <a class="avatar-link" href="<?= e(profile_url((int) $person['user_id'])) ?>" aria-label="View @<?= e($person['username']) ?>’s profile">
            <?= avatar_html($person, 'md') ?>
          </a>
          <div class="person-info">
            <a class="person-name" href="<?= e(profile_url((int) $person['user_id'])) ?>">@<?= e($person['username']) ?></a>
            <p class="person-bio"><?= e($person['bio'] ?: 'No bio yet.') ?></p>
            <p class="person-meta"><?= icon('clock', 13) ?> Sent you a request <?= e(time_ago($person['requested_at'])) ?> · <?= e(format_date($person['requested_at'])) ?></p>
          </div>
          <div class="person-actions">
            <a class="btn btn-light btn-sm" href="<?= e(profile_url((int) $person['user_id'])) ?>">View profile</a>
            <?php person_action_buttons('Pending', (int) $person['user_id'], $viewerId, (int) $person['user_id'], $returnTo); ?>
          </div>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>

<?php elseif ($tab === 'sent'): ?>
  <?php if (!$outgoing): ?>
    <section class="card empty-state">
      <span class="empty-icon"><?= icon('send', 28) ?></span>
      <h2>No pending sent requests</h2>
      <p>Requests you send appear here while they are pending. Once someone accepts, they move to My friends.</p>
      <a class="btn btn-primary" href="friends.php?tab=find"><?= icon('user-plus', 17) ?> Find people</a>
    </section>
  <?php else: ?>
    <section class="card people-card" aria-label="Sent friend requests">
      <?php foreach ($outgoing as $person): ?>
        <div class="person-row">
          <a class="avatar-link" href="<?= e(profile_url((int) $person['user_id'])) ?>" aria-label="View @<?= e($person['username']) ?>’s profile">
            <?= avatar_html($person, 'md') ?>
          </a>
          <div class="person-info">
            <a class="person-name" href="<?= e(profile_url((int) $person['user_id'])) ?>">@<?= e($person['username']) ?></a>
            <p class="person-bio"><?= e($person['bio'] ?: 'No bio yet.') ?></p>
            <p class="person-meta"><?= icon('clock', 13) ?> Request sent <?= e(time_ago($person['requested_at'])) ?> · waiting for a reply</p>
          </div>
          <div class="person-actions">
            <a class="btn btn-light btn-sm" href="<?= e(profile_url((int) $person['user_id'])) ?>">View profile</a>
            <?php person_action_buttons('Pending', $viewerId, $viewerId, (int) $person['user_id'], $returnTo); ?>
          </div>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>

<?php else: ?>
  <div class="results-heading">
    <?php if ($q !== ''): ?>
      <h2>Search results for “<?= e($q) ?>”</h2>
      <p class="muted"><?= count($people) ?> <?= plural(count($people), 'person', 'people') ?> found. <a class="link" href="friends.php?tab=find">Clear search</a></p>
    <?php else: ?>
      <h2>People you may know</h2>
      <p class="muted">These people have no pending or accepted friendship with you yet.</p>
    <?php endif; ?>
  </div>

  <?php if (!$people): ?>
    <section class="card empty-state">
      <span class="empty-icon"><?= icon('search', 28) ?></span>
      <h2>No people found</h2>
      <?php if ($q !== ''): ?>
        <p>No username contains “<?= e($q) ?>”. Check the spelling, or try a shorter search.</p>
        <a class="btn btn-primary" href="friends.php?tab=find"><?= icon('users', 17) ?> Show suggestions</a>
      <?php else: ?>
        <p>You already have a pending or accepted connection with everyone here. Search by username to find someone specific.</p>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <section class="card people-card" aria-label="People">
      <?php foreach ($people as $person):
          $status = $person['friendship_status'] ?? null;
          $requesterId = isset($person['friendship_requester']) && $person['friendship_requester'] !== null
              ? (int) $person['friendship_requester']
              : null;
          ?>
        <div class="person-row">
          <a class="avatar-link" href="<?= e(profile_url((int) $person['user_id'])) ?>" aria-label="View @<?= e($person['username']) ?>’s profile">
            <?= avatar_html($person, 'md') ?>
          </a>
          <div class="person-info">
            <a class="person-name" href="<?= e(profile_url((int) $person['user_id'])) ?>">@<?= e($person['username']) ?></a>
            <p class="person-bio"><?= e($person['bio'] ?: 'No bio yet.') ?></p>
            <p class="person-meta"><?= icon('calendar', 13) ?> Joined <?= e(month_year($person['join_date'])) ?></p>
          </div>
          <div class="person-actions">
            <a class="btn btn-light btn-sm" href="<?= e(profile_url((int) $person['user_id'])) ?>">View profile</a>
            <?php person_action_buttons($status, $requesterId, $viewerId, (int) $person['user_id'], $returnTo); ?>
          </div>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/templates/footer.php'; ?>
