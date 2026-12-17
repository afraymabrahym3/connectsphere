<?php
/**
 * ConnectSphere — dynamic newsfeed.
 *
 * Visible posts: every Public non-group post, the viewer's own non-group posts,
 * and Friends Only non-group posts written by Accepted friends.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

$perPage = 8;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = ($page !== false && $page !== null && $page > 1) ? (int) $page : 1;

$totalPosts = count_feed_posts($pdo, $viewerId);
$totalPages = max(1, (int) ceil($totalPosts / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;
$posts = fetch_feed_posts($pdo, $viewerId, $perPage, $offset);

$suggestions = find_people($pdo, $viewerId, null, 4, true);
$sidebarGroups = array_slice(list_groups($pdo, $viewerId), 0, 4);
$pendingCount = pending_request_count($pdo, $viewerId);
$friendCount = count_accepted_friends($pdo, $viewerId);
$groupCount = count_user_groups($pdo, $viewerId);
$myPostCount = count_profile_posts($pdo, $viewerId, $viewerId, true);
$returnTo = 'index.php' . ($page > 1 ? '?page=' . $page : '');

$pageTitle = 'Newsfeed';
$activeNav = 'feed';
require __DIR__ . '/templates/header.php';
?>
<div class="feed-layout">
  <!-- Left sidebar -->
  <aside class="feed-left" aria-label="Profile and shortcuts">
    <section class="card mini-profile">
      <div class="mini-profile-top">
        <?= avatar_html($viewer, 'lg') ?>
        <div class="mini-profile-text">
          <a class="mini-name" href="profile.php">@<?= e($viewer['username']) ?></a>
          <p class="mini-bio"><?= e($viewer['bio'] ?: 'Add a short bio so friends know what you are into.') ?></p>
        </div>
      </div>
      <div class="mini-stats">
        <a href="profile.php"><strong><?= $myPostCount ?></strong><span>Posts</span></a>
        <a href="friends.php"><strong><?= $friendCount ?></strong><span>Friends</span></a>
        <a href="groups.php?tab=mine"><strong><?= $groupCount ?></strong><span>Groups</span></a>
      </div>
      <a class="btn btn-light btn-sm btn-block" href="edit_profile.php"><?= icon('edit', 15) ?> Edit profile</a>
    </section>

    <nav class="card side-nav" aria-label="Shortcuts">
      <a class="side-nav-link is-active" href="index.php" aria-current="page"><?= icon('home', 18) ?><span>Newsfeed</span></a>
      <a class="side-nav-link" href="friends.php"><?= icon('users', 18) ?><span>Friends</span><?php if ($pendingCount > 0): ?><span class="count-pill count-pill-accent"><?= $pendingCount ?></span><?php endif; ?></a>
      <a class="side-nav-link" href="groups.php"><?= icon('groups', 19) ?><span>Groups</span></a>
      <a class="side-nav-link" href="profile.php"><?= icon('user', 18) ?><span>My profile</span></a>
      <a class="side-nav-link" href="friends.php?tab=find"><?= icon('search', 18) ?><span>Find people</span></a>
    </nav>

    <div class="privacy-note">
      <?= icon('shield', 19) ?>
      <p><strong>How your feed works</strong>You see Public posts, your own posts, and Friends Only posts from accepted friends. Group posts stay inside their groups.</p>
    </div>
  </aside>

  <!-- Center feed -->
  <section class="feed-main" aria-label="Newsfeed">
    <div class="feed-heading">
      <div>
        <p class="eyebrow">Your community</p>
        <h1>Newsfeed</h1>
      </div>
      <p class="feed-count"><?= $totalPosts ?> <?= plural($totalPosts, 'post') ?> visible to you</p>
    </div>

    <section class="card composer" id="composer" aria-labelledby="composer-title">
      <h2 class="sr-only" id="composer-title">Create a post</h2>
      <form method="post" action="create_post.php" enctype="multipart/form-data" class="composer-form">
        <?= csrf_field() ?>
        <div class="composer-top">
          <?= avatar_html($viewer, 'md') ?>
          <label class="sr-only" for="post-content">What’s on your mind?</label>
          <textarea id="post-content" name="content" rows="3" maxlength="5000" required
                    placeholder="What’s on your mind, @<?= e($viewer['username']) ?>?"></textarea>
        </div>
        <div class="upload-preview" id="composer-preview" hidden></div>
        <div class="composer-toolbar">
          <div class="composer-tools">
            <label class="btn btn-soft btn-sm file-btn">
              <?= icon('image', 16) ?> Photo
              <input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp"
                     class="sr-only" data-file-label="composer-file-name" data-preview="composer-preview">
            </label>
            <span class="file-name" id="composer-file-name">Optional · up to 3 MB</span>
          </div>
          <div class="composer-submit">
            <label class="sr-only" for="visibility">Who can see this post?</label>
            <select id="visibility" name="visibility" class="select-compact">
              <option value="Public">Public — everyone</option>
              <option value="Friends Only">Friends Only — accepted friends</option>
            </select>
            <button type="submit" class="btn btn-primary"><?= icon('send', 16) ?> Post</button>
          </div>
        </div>
      </form>
    </section>

    <?php if (!$posts): ?>
      <section class="card empty-state">
        <span class="empty-icon"><?= icon('sparkles', 28) ?></span>
        <h2>Your feed is quiet right now</h2>
        <p>Write your first post above, or find a few people to add as friends. Public posts from the whole community appear here too.</p>
        <a class="btn btn-primary" href="friends.php?tab=find"><?= icon('user-plus', 17) ?> Find people</a>
      </section>
    <?php else: ?>
      <div class="post-list">
        <?php foreach ($posts as $post): ?>
          <?php render_post_card($post, $viewerId, $returnTo); ?>
        <?php endforeach; ?>
      </div>

      <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Newsfeed pages">
          <?php if ($page > 1): ?>
            <a class="btn btn-light btn-sm" href="index.php?page=<?= $page - 1 ?>"><?= icon('arrow-left', 15) ?> Newer</a>
          <?php else: ?>
            <span class="btn btn-light btn-sm is-disabled" aria-disabled="true"><?= icon('arrow-left', 15) ?> Newer</span>
          <?php endif; ?>

          <div class="pagination-pages">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
              <?php if ($i === $page): ?>
                <span class="page-dot is-current" aria-current="page"><?= $i ?></span>
              <?php else: ?>
                <a class="page-dot" href="index.php?page=<?= $i ?>"><?= $i ?></a>
              <?php endif; ?>
            <?php endfor; ?>
          </div>

          <?php if ($page < $totalPages): ?>
            <a class="btn btn-light btn-sm" href="index.php?page=<?= $page + 1 ?>">Older <?= icon('chevron-right', 15) ?></a>
          <?php else: ?>
            <span class="btn btn-light btn-sm is-disabled" aria-disabled="true">Older <?= icon('chevron-right', 15) ?></span>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <!-- Right sidebar -->
  <aside class="feed-right" aria-label="Suggestions and groups">
    <?php if ($pendingCount > 0): ?>
      <section class="card sidebar-card request-card">
        <div class="sidebar-card-head">
          <h2><?= icon('users', 18) ?> Friend requests</h2>
          <span class="count-pill count-pill-accent"><?= $pendingCount ?></span>
        </div>
        <p class="muted">You have <?= $pendingCount ?> pending <?= plural($pendingCount, 'request') ?> waiting for an answer.</p>
        <a class="btn btn-primary btn-sm btn-block" href="friends.php?tab=requests">Review requests</a>
      </section>
    <?php endif; ?>

    <section class="card sidebar-card">
      <div class="sidebar-card-head">
        <h2><?= icon('user-plus', 18) ?> People you may know</h2>
      </div>
      <?php if (!$suggestions): ?>
        <p class="muted">You have connected with everyone on ConnectSphere. Impressive!</p>
      <?php else: ?>
        <div class="suggestion-list">
          <?php foreach ($suggestions as $person): ?>
            <div class="suggestion-row">
              <a href="<?= e(profile_url((int) $person['user_id'])) ?>" class="avatar-link" aria-label="View @<?= e($person['username']) ?>’s profile">
                <?= avatar_html($person, 'sm') ?>
              </a>
              <div class="suggestion-info">
                <a class="person-name" href="<?= e(profile_url((int) $person['user_id'])) ?>">@<?= e($person['username']) ?></a>
                <span>Joined <?= e(month_year($person['join_date'])) ?></span>
              </div>
              <form method="post" action="friend_action.php" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="send">
                <input type="hidden" name="target_id" value="<?= (int) $person['user_id'] ?>">
                <input type="hidden" name="return_to" value="index.php">
                <button type="submit" class="btn btn-soft btn-xs" title="Send friend request to @<?= e($person['username']) ?>"><?= icon('plus', 13) ?> Add</button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <a class="sidebar-link" href="friends.php?tab=find">Find more people <?= icon('chevron-right', 14) ?></a>
    </section>

    <section class="card sidebar-card">
      <div class="sidebar-card-head">
        <h2><?= icon('groups', 19) ?> Groups for you</h2>
      </div>
      <?php if (!$sidebarGroups): ?>
        <p class="muted">No groups yet. Be the first to start one.</p>
      <?php else: ?>
        <div class="group-mini-list">
          <?php foreach ($sidebarGroups as $group): ?>
            <div class="group-mini">
              <a class="group-thumb <?= e(tone_class((int) $group['group_id'], 5)) ?>" href="<?= e(group_url((int) $group['group_id'])) ?>" aria-hidden="true" tabindex="-1"><?= icon('groups', 18) ?></a>
              <div class="group-mini-info">
                <a class="person-name" href="<?= e(group_url((int) $group['group_id'])) ?>"><?= e($group['name']) ?></a>
                <span><?= (int) $group['member_count'] ?> <?= plural((int) $group['member_count'], 'member') ?></span>
              </div>
              <?php if ((int) $group['viewer_is_member'] === 1): ?>
                <span class="badge badge-success">Joined</span>
              <?php else: ?>
                <form method="post" action="group_action.php" class="inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="join">
                  <input type="hidden" name="group_id" value="<?= (int) $group['group_id'] ?>">
                  <input type="hidden" name="return_to" value="index.php">
                  <button type="submit" class="btn btn-soft btn-xs">Join</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <a class="sidebar-link" href="groups.php">Browse all groups <?= icon('chevron-right', 14) ?></a>
    </section>
  </aside>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
