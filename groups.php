<?php
/**
 * ConnectSphere — browse all interest groups or the groups you belong to.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

$allGroups = list_groups($pdo, $viewerId);
$myGroups = array_values(array_filter($allGroups, static fn(array $g): bool => (int) $g['viewer_is_member'] === 1));
$rawTab = $_GET['tab'] ?? 'all';
$tab = $rawTab === 'mine' ? 'mine' : 'all';
$groups = $tab === 'mine' ? $myGroups : $allGroups;
$returnTo = 'groups.php' . ($tab === 'mine' ? '?tab=mine' : '');

$pageTitle = 'Groups';
$activeNav = 'groups';
require __DIR__ . '/templates/header.php';
?>
<div class="page-heading">
  <div>
    <p class="eyebrow">Interest groups</p>
    <h1>Groups</h1>
    <p class="lead">Find your people by topic. Members can read and post in a group’s private feed; everyone can preview the group and its members.</p>
  </div>
  <a class="btn btn-primary" href="create_group.php"><?= icon('plus', 17) ?> Create a group</a>
</div>

<section class="card friends-toolbar groups-toolbar">
  <nav class="tabs" aria-label="Group lists">
    <a class="tab<?= $tab === 'all' ? ' is-active' : '' ?>" href="groups.php"<?= $tab === 'all' ? ' aria-current="page"' : '' ?>>
      All groups <span class="tab-count"><?= count($allGroups) ?></span>
    </a>
    <a class="tab<?= $tab === 'mine' ? ' is-active' : '' ?>" href="groups.php?tab=mine"<?= $tab === 'mine' ? ' aria-current="page"' : '' ?>>
      My groups <span class="tab-count"><?= count($myGroups) ?></span>
    </a>
  </nav>
  <p class="toolbar-note"><?= icon('shield', 15) ?> Group feeds are visible to members only.</p>
</section>

<?php if (!$groups): ?>
  <section class="card empty-state">
    <span class="empty-icon"><?= icon('groups', 28) ?></span>
    <?php if ($tab === 'mine'): ?>
      <h2>You have not joined any groups yet</h2>
      <p>Browse the groups on ConnectSphere and join a topic that interests you — or start your own.</p>
      <div class="empty-actions">
        <a class="btn btn-primary" href="groups.php"><?= icon('search', 16) ?> Browse all groups</a>
        <a class="btn btn-light" href="create_group.php"><?= icon('plus', 16) ?> Create a group</a>
      </div>
    <?php else: ?>
      <h2>No groups yet</h2>
      <p>Be the first to start a topic-based group for your campus community.</p>
      <a class="btn btn-primary" href="create_group.php"><?= icon('plus', 17) ?> Create a group</a>
    <?php endif; ?>
  </section>
<?php else: ?>
  <div class="group-grid">
    <?php foreach ($groups as $group):
        $gid = (int) $group['group_id'];
        $isMember = (int) $group['viewer_is_member'] === 1;
        $initial = mb_strtoupper(mb_substr((string) $group['name'], 0, 1));
        ?>
      <article class="card group-card">
        <a class="group-banner <?= e(tone_class($gid, 5)) ?>" href="<?= e(group_url($gid)) ?>" aria-label="Open <?= e($group['name']) ?>">
          <span class="group-banner-mark"><?= icon('groups', 30) ?></span>
          <span class="group-banner-initial" aria-hidden="true"><?= e($initial) ?></span>
        </a>
        <div class="group-card-body">
          <div class="group-card-title-row">
            <h2><a href="<?= e(group_url($gid)) ?>"><?= e($group['name']) ?></a></h2>
            <?php if ($isMember): ?>
              <span class="badge badge-success"><?= icon('check', 12) ?> Joined</span>
            <?php endif; ?>
          </div>
          <p class="group-desc"><?= e($group['description'] ?: 'No description yet.') ?></p>
          <div class="group-meta-row">
            <span><?= icon('users', 14) ?> <?= (int) $group['member_count'] ?> <?= plural((int) $group['member_count'], 'member') ?></span>
            <span><?= icon('user', 14) ?> Created by <a class="link" href="<?= e(profile_url((int) $group['created_by'])) ?>">@<?= e($group['creator_username']) ?></a></span>
          </div>
          <div class="group-card-actions">
            <a class="btn btn-light btn-sm" href="<?= e(group_url($gid)) ?>"><?= $isMember ? 'Open group' : 'Preview' ?></a>
            <?php if (!$isMember): ?>
              <form method="post" action="group_action.php" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="join">
                <input type="hidden" name="group_id" value="<?= $gid ?>">
                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                <button type="submit" class="btn btn-primary btn-sm"><?= icon('plus', 15) ?> Join group</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/templates/footer.php'; ?>
