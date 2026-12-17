<?php
/**
 * ConnectSphere — group detail and members-only group feed.
 * Non-members see the group profile and member list, plus a Join prompt.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

$groupId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($groupId === false || $groupId === null || $groupId <= 0) {
    abort_page(404, 'Group not found', 'That group does not exist or may have been removed.');
}
$groupId = (int) $groupId;

$group = get_group($pdo, $groupId);
if (!$group) {
    abort_page(404, 'Group not found', 'That group does not exist or may have been removed.');
}

$membership = get_membership($pdo, $groupId, $viewerId);
$isMember = $membership !== null;
$isAdmin = $isMember && $membership['member_role'] === 'Admin';
$members = fetch_group_members($pdo, $groupId);
$adminCount = count(array_filter($members, static fn(array $m): bool => $m['member_role'] === 'Admin'));
$posts = $isMember ? fetch_group_posts($pdo, $viewerId, $groupId) : [];
$returnTo = group_url($groupId);
$membersReturnTo = $returnTo . '#members';

$pageTitle = $group['name'];
$activeNav = 'groups';
require __DIR__ . '/templates/header.php';
?>
<a class="back-link" href="groups.php"><?= icon('arrow-left', 16) ?> All groups</a>

<section class="card group-hero">
  <div class="group-hero-cover <?= e(tone_class($groupId, 5)) ?>" aria-hidden="true">
    <span class="group-hero-mark"><?= icon('groups', 44) ?></span>
    <span class="group-hero-initial"><?= e(mb_strtoupper(mb_substr((string) $group['name'], 0, 1))) ?></span>
  </div>
  <div class="group-hero-body">
    <div class="group-hero-top">
      <div class="group-hero-title">
        <p class="eyebrow">Interest group</p>
        <h1><?= e($group['name']) ?></h1>
        <p class="group-hero-meta">
          <span><?= icon('users', 15) ?> <?= (int) $group['member_count'] ?> <?= plural((int) $group['member_count'], 'member') ?></span>
          <span><?= icon('calendar', 15) ?> Created <?= e(format_date($group['created_at'])) ?></span>
          <span><?= icon('user', 15) ?> Created by <a class="link" href="<?= e(profile_url((int) $group['created_by'])) ?>">@<?= e($group['creator_username']) ?></a></span>
        </p>
      </div>
      <div class="group-hero-actions">
        <?php if ($isMember): ?>
          <?php if ($isAdmin): ?>
            <span class="badge badge-admin"><?= icon('shield', 13) ?> Admin</span>
          <?php else: ?>
            <span class="badge badge-neutral"><?= icon('check', 13) ?> Member</span>
          <?php endif; ?>

          <?php if ($isAdmin && $adminCount === 1): ?>
            <button type="button" class="btn btn-light" disabled title="Promote another member to admin before leaving">
              <?= icon('logout', 16) ?> Leave group
            </button>
          <?php else: ?>
            <form method="post" action="group_action.php" class="inline-form" data-confirm="Leave this group? Your posts stay in the group.">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="leave">
              <input type="hidden" name="group_id" value="<?= $groupId ?>">
              <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
              <button type="submit" class="btn btn-light"><?= icon('logout', 16) ?> Leave group</button>
            </form>
          <?php endif; ?>
        <?php else: ?>
          <form method="post" action="group_action.php" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="join">
            <input type="hidden" name="group_id" value="<?= $groupId ?>">
            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
            <button type="submit" class="btn btn-primary"><?= icon('user-plus', 17) ?> Join group</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
    <p class="group-hero-desc"><?= e($group['description'] ?: 'No description yet.') ?></p>
    <?php if ($isAdmin && $adminCount === 1): ?>
      <p class="field-hint group-admin-hint"><?= icon('info', 14) ?> You are the only admin. Promote another member below before you can leave.</p>
    <?php endif; ?>
  </div>
</section>

<div class="group-layout">
  <section class="group-main" aria-label="Group feed">
    <?php if ($isMember): ?>
      <section class="card composer" id="group-composer" aria-labelledby="group-composer-title">
        <h2 class="sr-only" id="group-composer-title">Post in <?= e($group['name']) ?></h2>
        <p class="composer-context"><?= icon('lock', 14) ?> Posting to <strong><?= e($group['name']) ?></strong> · members only</p>
        <form method="post" action="create_post.php" enctype="multipart/form-data" class="composer-form">
          <?= csrf_field() ?>
          <input type="hidden" name="group_id" value="<?= $groupId ?>">
          <div class="composer-top">
            <?= avatar_html($viewer, 'md') ?>
            <label class="sr-only" for="group-post-content">Write a post for this group</label>
            <textarea id="group-post-content" name="content" rows="3" maxlength="5000" required
                      placeholder="Share something with <?= e($group['name']) ?>…"></textarea>
          </div>
          <div class="upload-preview" id="group-composer-preview" hidden></div>
          <div class="composer-toolbar">
            <div class="composer-tools">
              <label class="btn btn-soft btn-sm file-btn">
                <?= icon('image', 16) ?> Photo
                <input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp"
                       class="sr-only" data-file-label="group-file-name" data-preview="group-composer-preview">
              </label>
              <span class="file-name" id="group-file-name">Optional · up to 3 MB</span>
            </div>
            <div class="composer-submit">
              <button type="submit" class="btn btn-primary"><?= icon('send', 16) ?> Post to group</button>
            </div>
          </div>
        </form>
      </section>

      <div class="feed-heading">
        <div>
          <h2 class="group-feed-title">Group feed</h2>
        </div>
        <p class="feed-count"><?= count($posts) ?> <?= plural(count($posts), 'post') ?> · members only</p>
      </div>

      <?php if (!$posts): ?>
        <section class="card empty-state">
          <span class="empty-icon"><?= icon('edit', 26) ?></span>
          <h2>Start the conversation</h2>
          <p>No one has posted in this group yet. Share a question, an update, or a photo with the members.</p>
        </section>
      <?php else: ?>
        <div class="post-list">
          <?php foreach ($posts as $post): ?>
            <?php render_post_card($post, $viewerId, $returnTo); ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <section class="card locked-panel">
        <span class="locked-icon"><?= icon('lock', 30) ?></span>
        <p class="eyebrow">Members only</p>
        <h2>Join to see the conversation</h2>
        <p>Posts, comments, and reactions in <strong><?= e($group['name']) ?></strong> are visible to group members only. Join to read the feed and take part.</p>
        <form method="post" action="group_action.php" class="inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="join">
          <input type="hidden" name="group_id" value="<?= $groupId ?>">
          <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
          <button type="submit" class="btn btn-primary btn-lg"><?= icon('user-plus', 18) ?> Join <?= e($group['name']) ?></button>
        </form>
        <p class="field-hint">Joining is instant. You will be added as a Member and can leave at any time.</p>
      </section>
    <?php endif; ?>
  </section>

  <aside class="group-side" aria-label="Group information and members">
    <section class="card sidebar-card">
      <div class="sidebar-card-head">
        <h2><?= icon('info', 18) ?> About this group</h2>
      </div>
      <p class="group-about-text"><?= e($group['description'] ?: 'This group has not added a description yet.') ?></p>
      <dl class="meta-list">
        <div><dt>Created</dt><dd><?= e(format_date($group['created_at'])) ?></dd></div>
        <div><dt>Creator</dt><dd><a class="link" href="<?= e(profile_url((int) $group['created_by'])) ?>">@<?= e($group['creator_username']) ?></a></dd></div>
        <div><dt>Members</dt><dd><?= (int) $group['member_count'] ?></dd></div>
        <div><dt>Feed</dt><dd>Members only</dd></div>
      </dl>
      <div class="privacy-note">
        <?= icon('shield', 18) ?>
        <p><strong>Private by scope</strong>Group posts are stored with <code>group_id</code> set and no Public / Friends Only visibility. Only current members can open them.</p>
      </div>
    </section>

    <section class="card sidebar-card" id="members">
      <div class="sidebar-card-head">
        <h2><?= icon('users', 18) ?> Members</h2>
        <span class="count-pill"><?= count($members) ?></span>
      </div>
      <div class="member-list">
        <?php foreach ($members as $member):
            $memberId = (int) $member['user_id'];
            $isTargetAdmin = $member['member_role'] === 'Admin';
            ?>
          <div class="member-row">
            <a class="avatar-link" href="<?= e(profile_url($memberId)) ?>" aria-label="View @<?= e($member['username']) ?>’s profile">
              <?= avatar_html($member, 'sm') ?>
            </a>
            <div class="member-info">
              <a class="person-name" href="<?= e(profile_url($memberId)) ?>">@<?= e($member['username']) ?></a>
              <span>Joined <?= e(month_year($member['joined_at'])) ?></span>
            </div>
            <?php if ($isTargetAdmin): ?>
              <span class="badge badge-admin"><?= icon('shield', 12) ?> Admin</span>
            <?php elseif ($isAdmin): ?>
              <form method="post" action="group_action.php" class="inline-form" data-confirm="Make @<?= e($member['username']) ?> an admin of this group?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="promote">
                <input type="hidden" name="group_id" value="<?= $groupId ?>">
                <input type="hidden" name="target_id" value="<?= $memberId ?>">
                <input type="hidden" name="return_to" value="<?= e($membersReturnTo) ?>">
                <button type="submit" class="btn btn-soft btn-xs" title="Grant admin role to @<?= e($member['username']) ?>">Make admin</button>
              </form>
            <?php else: ?>
              <span class="badge badge-neutral">Member</span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </aside>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
