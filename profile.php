<?php
/**
 * ConnectSphere — profile page for yourself or another member.
 *
 * Non-group posts are shown on a profile with the same privacy rules as the
 * feed: self sees all, an Accepted friend sees Public + Friends Only, and
 * everyone else sees Public posts only. Group posts stay in their group feed.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

$rawProfileId = $_GET['user_id'] ?? null;
if ($rawProfileId === null || $rawProfileId === '') {
    // profile.php with no user_id always shows the logged-in user's own profile.
    $profileId = $viewerId;
} else {
    $parsedProfileId = (is_string($rawProfileId) || is_int($rawProfileId))
        ? filter_var($rawProfileId, FILTER_VALIDATE_INT)
        : false;
    if ($parsedProfileId === false || $parsedProfileId <= 0) {
        abort_page(404, 'Profile not found', 'That member does not exist or may have deleted their account.');
    }
    $profileId = (int) $parsedProfileId;
}

$profile = find_user_by_id($pdo, $profileId);
if (!$profile) {
    abort_page(404, 'Profile not found', 'That member does not exist or may have deleted their account.');
}

$isSelf = $profileId === $viewerId;
$friendship = $isSelf ? null : friendship_between($pdo, $viewerId, $profileId);
$friendStatus = $friendship['status'] ?? null;
$requesterId = $friendship !== null ? (int) $friendship['requester_id'] : null;
$isFriend = $friendStatus === 'Accepted';

$posts = fetch_profile_posts($pdo, $viewerId, $profileId, $isFriend);
$postCount = count_profile_posts($pdo, $viewerId, $profileId, $isFriend);
$friendCount = count_accepted_friends($pdo, $profileId);
$groups = list_user_groups($pdo, $profileId);
$returnTo = 'profile.php?user_id=' . $profileId;

$pageTitle = '@' . $profile['username'];
$activeNav = $isSelf ? '' : 'friends';
require __DIR__ . '/templates/header.php';
?>
<div class="profile-grid">
  <aside class="profile-side">
    <section class="card profile-card">
      <div class="profile-cover <?= e(tone_class($profileId, 5)) ?>" aria-hidden="true"></div>
      <div class="profile-card-body">
        <div class="profile-avatar-wrap"><?= avatar_html($profile, 'xl') ?></div>
        <h1 class="profile-name">@<?= e($profile['username']) ?></h1>
        <?php if ($isSelf): ?>
          <span class="badge badge-neutral"><?= icon('user', 13) ?> This is you</span>
        <?php elseif ($isFriend): ?>
          <span class="badge badge-success"><?= icon('check', 13) ?> Friends</span>
        <?php endif; ?>
        <p class="profile-bio"><?= e($profile['bio'] ?: 'No bio yet.') ?></p>
        <p class="profile-joined"><?= icon('calendar', 15) ?> Joined <?= e(format_date($profile['join_date'])) ?></p>

        <div class="mini-stats profile-stats">
          <div><strong><?= $postCount ?></strong><span><?= plural($postCount, 'Post') ?></span></div>
          <div><strong><?= $friendCount ?></strong><span><?= plural($friendCount, 'Friend') ?></span></div>
          <div><strong><?= count($groups) ?></strong><span><?= plural(count($groups), 'Group') ?></span></div>
        </div>

        <div class="profile-actions">
          <?php if ($isSelf): ?>
            <a class="btn btn-light btn-block" href="edit_profile.php"><?= icon('edit', 16) ?> Edit profile</a>
            <a class="btn btn-primary btn-block" href="index.php#composer"><?= icon('plus', 16) ?> Create a post</a>
          <?php else: ?>
            <?php person_action_buttons($friendStatus, $requesterId, $viewerId, $profileId, $returnTo); ?>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="card profile-side-card">
      <div class="sidebar-card-head">
        <h2><?= icon('groups', 19) ?> Groups</h2>
        <span class="count-pill"><?= count($groups) ?></span>
      </div>
      <?php if (!$groups): ?>
        <p class="muted"><?= $isSelf ? 'You have not joined any groups yet.' : '@' . e($profile['username']) . ' has not joined any groups yet.' ?></p>
        <?php if ($isSelf): ?>
          <a class="btn btn-light btn-sm btn-block" href="groups.php"><?= icon('search', 15) ?> Browse groups</a>
        <?php endif; ?>
      <?php else: ?>
        <div class="group-mini-list">
          <?php foreach ($groups as $group): ?>
            <div class="group-mini">
              <a class="group-thumb <?= e(tone_class((int) $group['group_id'], 5)) ?>" href="<?= e(group_url((int) $group['group_id'])) ?>" aria-hidden="true" tabindex="-1"><?= icon('groups', 18) ?></a>
              <div class="group-mini-info">
                <a class="person-name" href="<?= e(group_url((int) $group['group_id'])) ?>"><?= e($group['name']) ?></a>
                <span>Joined <?= e(month_year($group['joined_at'])) ?></span>
              </div>
              <?php if ($group['member_role'] === 'Admin'): ?>
                <span class="badge badge-admin"><?= icon('shield', 12) ?> Admin</span>
              <?php else: ?>
                <span class="badge badge-neutral">Member</span>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </aside>

  <section class="profile-main" aria-label="Profile posts">
    <div class="section-head">
      <div>
        <h2><?= $isSelf ? 'Your posts' : 'Posts' ?></h2>
        <p class="muted">
          <?php if ($isSelf): ?>
            You can see all of your own posts here. Group posts appear inside their group feeds.
          <?php elseif ($isFriend): ?>
            You and @<?= e($profile['username']) ?> are friends, so Public and Friends Only posts are shown.
          <?php else: ?>
            Only Public posts are shown. Friends Only posts appear once you are accepted friends.
          <?php endif; ?>
        </p>
      </div>
    </div>

    <?php if (!$posts): ?>
      <section class="card empty-state">
        <span class="empty-icon"><?= icon('edit', 26) ?></span>
        <h2><?= $isSelf ? 'You have not posted yet' : 'No visible posts yet' ?></h2>
        <p>
          <?php if ($isSelf): ?>
            Share a quick update from the newsfeed — a photo, a question, or something you are working on.
          <?php else: ?>
            @<?= e($profile['username']) ?> has not shared any posts you can see right now.
          <?php endif; ?>
        </p>
        <?php if ($isSelf): ?>
          <a class="btn btn-primary" href="index.php#composer"><?= icon('plus', 17) ?> Create a post</a>
        <?php endif; ?>
      </section>
    <?php else: ?>
      <div class="post-list">
        <?php foreach ($posts as $post): ?>
          <?php render_post_card($post, $viewerId, $returnTo); ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
