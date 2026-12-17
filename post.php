<?php
/**
 * ConnectSphere — post detail with live reactions and comments.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

$postId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($postId === false || $postId === null || $postId <= 0) {
    abort_page(404, 'Post not found', 'That post does not exist or may have been deleted.');
}

$rawPost = get_post_raw($pdo, (int) $postId);
if (!$rawPost) {
    abort_page(404, 'Post not found', 'That post does not exist or may have been deleted.');
}
if (!can_view_post($pdo, $rawPost, $viewerId)) {
    abort_page(403, 'This post is private', 'Only the author and their accepted friends can see this post, or you are not a member of its group.');
}

$post = fetch_post_with_metrics($pdo, (int) $postId, $viewerId);
if (!$post) {
    abort_page(404, 'Post not found', 'That post does not exist or may have been deleted.');
}
$comments = fetch_comments($pdo, (int) $postId);
$isGroupPost = $post['group_id'] !== null;
$returnTo = post_url((int) $postId);

$pageTitle = 'Post by @' . $post['username'];
$activeNav = $isGroupPost ? 'groups' : 'feed';
$pageClass = 'page-narrow';
require __DIR__ . '/templates/header.php';
?>
<?php if ($isGroupPost): ?>
  <a class="back-link" href="<?= e(group_url((int) $post['group_id'])) ?>"><?= icon('arrow-left', 16) ?> Back to <?= e((string) $post['group_name']) ?></a>
<?php else: ?>
  <a class="back-link" href="index.php"><?= icon('arrow-left', 16) ?> Back to newsfeed</a>
<?php endif; ?>

<?php render_post_card($post, $viewerId, $returnTo); ?>

<section class="card comments-card" id="comments">
  <div class="comments-head">
    <h2><?= icon('comment', 19) ?> Comments <span class="count-pill"><?= count($comments) ?></span></h2>
  </div>

  <?php if (!$comments): ?>
    <p class="empty-inline">No comments yet. Be the first to start the conversation.</p>
  <?php else: ?>
    <div class="comment-list">
      <?php foreach ($comments as $comment):
          $commentId = (int) $comment['comment_id'];
          $commentAuthorId = (int) $comment['user_id'];
          ?>
        <article class="comment" id="comment-<?= $commentId ?>">
          <a class="avatar-link" href="<?= e(profile_url($commentAuthorId)) ?>" aria-label="View @<?= e($comment['username']) ?>’s profile">
            <?= avatar_html($comment, 'sm') ?>
          </a>
          <div class="comment-main">
            <div class="comment-bubble">
              <a class="comment-author" href="<?= e(profile_url($commentAuthorId)) ?>">@<?= e($comment['username']) ?></a>
              <p class="comment-text"><?= e($comment['content']) ?></p>
            </div>
            <div class="comment-meta">
              <time datetime="<?= e(iso_datetime($comment['created_at'])) ?>" title="<?= e(format_datetime($comment['created_at'])) ?>"><?= e(time_ago($comment['created_at'])) ?></time>
              <?php if ($commentAuthorId === $viewerId): ?>
                <form method="post" action="delete_comment.php" class="inline-form" data-confirm="Delete this comment?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="comment_id" value="<?= $commentId ?>">
                  <input type="hidden" name="return_to" value="<?= e($returnTo) ?>#comments">
                  <button type="submit" class="link-btn link-btn-danger">Delete</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="add_comment.php" class="comment-form">
    <?= csrf_field() ?>
    <input type="hidden" name="post_id" value="<?= (int) $postId ?>">
    <input type="hidden" name="return_to" value="<?= e($returnTo) ?>#comments">
    <span class="comment-form-avatar"><?= avatar_html($viewer, 'sm') ?></span>
    <div class="comment-form-field">
      <label class="sr-only" for="comment-content">Write a comment</label>
      <textarea id="comment-content" name="content" rows="2" maxlength="1000" required placeholder="Write a thoughtful comment…"></textarea>
      <div class="comment-form-foot">
        <span class="field-hint">Up to 1,000 characters.</span>
        <button type="submit" class="btn btn-primary btn-sm"><?= icon('send', 15) ?> Post comment</button>
      </div>
    </div>
  </form>
</section>
<?php require __DIR__ . '/templates/footer.php'; ?>
