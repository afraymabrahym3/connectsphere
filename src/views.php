<?php
/**
 * ConnectSphere — reusable HTML builders (icons, avatars, post cards, actions).
 */

declare(strict_types=1);

/** Inline stroke icons (no icon font, no external assets). */
function icon(string $name, int $size = 18): string
{
    static $icons = [
        'home'        => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9.5 21v-6h5v6"/>',
        'users'       => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'groups'      => '<circle cx="9" cy="7" r="3"/><path d="M3 21v-2a6 6 0 0 1 12 0v2"/><circle cx="17.5" cy="9" r="2.5"/><path d="M15.5 21v-1.5a4.5 4.5 0 0 1 5.5-4.3"/>',
        'search'      => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'logout'      => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'user'        => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'edit'        => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'image'       => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>',
        'globe'       => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 0 0 18a14 14 0 0 0 0-18Z"/>',
        'lock'        => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'heart'       => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21.2l7.8-7.7 1.1-1.1a5.5 5.5 0 0 0-.1-7.8Z"/>',
        'thumb'       => '<path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/>',
        'bulb'        => '<path d="M9 18h6"/><path d="M10 22h4"/><path d="M12 2a7 7 0 0 0-4 12.7c.6.5 1 1.3 1 2.3h6c0-1 .4-1.8 1-2.3A7 7 0 0 0 12 2Z"/>',
        'comment'     => '<path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z"/>',
        'trash'       => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="m19 6-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/>',
        'plus'        => '<path d="M12 5v14M5 12h14"/>',
        'calendar'    => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
        'shield'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'check'       => '<path d="m5 12 4 4L19 6"/>',
        'x'           => '<path d="M18 6 6 18M6 6l12 12"/>',
        'arrow-left'  => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'send'        => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'clock'       => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'info'        => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><circle cx="12" cy="8" r=".6" fill="currentColor"/>',
        'user-plus'   => '<path d="M15 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
        'user-check'  => '<path d="M15 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="m16 11 2 2 4-4"/>',
        'sparkles'    => '<path d="m12 3 1.8 4.9L19 9.7l-5.2 1.8L12 16.4l-1.8-4.9L5 9.7l5.2-1.8Z"/><path d="m19 15 .8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8Z"/>',
    ];

    if (!isset($icons[$name])) {
        $name = 'info';
    }
    $size = max(12, min(64, $size));

    return '<svg class="icon icon-' . e($name) . '" width="' . $size . '" height="' . $size
        . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . $icons[$name] . '</svg>';
}

/** Deterministic decorative tone class for covers and initial avatars. */
function tone_class(int $id, int $tones = 6): string
{
    return 'tone-' . ((($id - 1) % $tones + $tones) % $tones + 1);
}

/**
 * Avatar: profile photo when present and valid, otherwise a coloured initial.
 * $user needs at least user_id and username.
 */
function avatar_html(array $user, string $size = 'md'): string
{
    $username = (string) ($user['username'] ?? 'user');
    $photo = $user['profile_photo'] ?? null;
    $sizes = ['xs', 'sm', 'md', 'lg', 'xl'];
    $size = in_array($size, $sizes, true) ? $size : 'md';

    if (is_string($photo) && preg_match('~^uploads/profiles/[a-f0-9]{32}\.(?:jpg|png|gif|webp)$~', $photo)) {
        $fullPath = __DIR__ . '/../' . $photo;
        if (is_file($fullPath)) {
            return '<img class="avatar avatar-' . e($size) . '" src="' . e($photo)
                . '" alt="Profile photo of @' . e($username) . '" loading="lazy">';
        }
    }

    $initial = mb_strtoupper(mb_substr($username, 0, 1));
    if ($initial === '') {
        $initial = '?';
    }
    $userId = (int) ($user['user_id'] ?? 1);

    return '<span class="avatar avatar-' . e($size) . ' ' . e(tone_class($userId))
        . '" aria-hidden="true">' . e($initial) . '</span>';
}

/** Validation-error box for forms that re-render on error. */
function render_error_list(array $errors): void
{
    if (!$errors) {
        return;
    }
    echo '<div class="alert alert-error" role="alert"><ul class="error-list">';
    foreach ($errors as $error) {
        echo '<li>' . e((string) $error) . '</li>';
    }
    echo '</ul></div>';
}

/**
 * Render one post card. Used by the feed, profile, group feed, and post detail.
 * Requires metric fields from fetch_*_posts()/fetch_post_with_metrics().
 */
function render_post_card(array $post, int $viewerId, string $returnTo): void
{
    $postId     = (int) $post['post_id'];
    $authorId   = (int) $post['user_id'];
    $isOwner    = $authorId === $viewerId;
    $isGroup    = $post['group_id'] !== null;
    $username   = (string) $post['username'];
    $visibility = $post['visibility'];

    $reactionCount = (int) ($post['reaction_count'] ?? 0);
    $likeCount     = (int) ($post['like_count'] ?? 0);
    $loveCount     = (int) ($post['love_count'] ?? 0);
    $insightCount  = (int) ($post['insightful_count'] ?? 0);
    $commentCount  = (int) ($post['comment_count'] ?? 0);
    $viewerReaction = $post['viewer_reaction'] ?? null;
    $edited = ($post['updated_at'] ?? '') !== ($post['created_at'] ?? '');
    $profileLink = profile_url($authorId);

    $reactionTypes = [
        'Like'       => ['icon' => 'thumb', 'count' => $likeCount],
        'Love'       => ['icon' => 'heart', 'count' => $loveCount],
        'Insightful' => ['icon' => 'bulb',  'count' => $insightCount],
    ];
    ?>
    <article class="card post-card" id="post-<?= $postId ?>">
      <header class="post-head">
        <a class="avatar-link" href="<?= e($profileLink) ?>" aria-label="View @<?= e($username) ?>’s profile">
          <?= avatar_html($post, 'md') ?>
        </a>
        <div class="post-head-main">
          <div class="post-author-line">
            <a class="post-author" href="<?= e($profileLink) ?>">@<?= e($username) ?></a>
            <?php if ($isGroup): ?>
              <span class="badge badge-neutral" title="Visible to members of this group only"><?= icon('lock', 12) ?> Group only</span>
              <?php if (!empty($post['group_name'])): ?>
                <a class="post-group-chip" href="<?= e(group_url((int) $post['group_id'])) ?>"><?= icon('groups', 13) ?><?= e($post['group_name']) ?></a>
              <?php endif; ?>
            <?php elseif ($visibility === 'Friends Only'): ?>
              <span class="badge badge-neutral" title="Visible to the author and their accepted friends"><?= icon('lock', 12) ?> Friends only</span>
            <?php else: ?>
              <span class="badge badge-neutral" title="Visible to everyone signed in"><?= icon('globe', 13) ?> Public</span>
            <?php endif; ?>
          </div>
          <div class="post-meta">
            <a class="post-time-link" href="<?= e(post_url($postId)) ?>">
              <time datetime="<?= e(iso_datetime($post['created_at'])) ?>" title="<?= e(format_datetime($post['created_at'])) ?>"><?= e(time_ago($post['created_at'])) ?></time>
            </a>
            <?php if ($edited): ?>
              <span class="post-edited" title="Last edited <?= e(format_datetime($post['updated_at'])) ?>">· Edited</span>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($isOwner): ?>
          <div class="post-owner-actions">
            <a class="icon-btn icon-btn-sm" href="edit_post.php?id=<?= $postId ?>" title="Edit post" aria-label="Edit post"><?= icon('edit', 16) ?></a>
            <form method="post" action="delete_post.php" class="inline-form" data-confirm="Delete this post? Its comments and reactions will also be removed.">
              <?= csrf_field() ?>
              <input type="hidden" name="post_id" value="<?= $postId ?>">
              <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
              <button type="submit" class="icon-btn icon-btn-sm icon-btn-danger" title="Delete post" aria-label="Delete post"><?= icon('trash', 16) ?></button>
            </form>
          </div>
        <?php endif; ?>
      </header>

      <div class="post-body">
        <p class="post-text"><?= e($post['content']) ?></p>
        <?php if (!empty($post['image_path'])): ?>
          <div class="post-image-wrap">
            <a href="<?= e(post_url($postId)) ?>" class="post-image-link" aria-label="Open post by @<?= e($username) ?>">
              <img src="<?= e(post_image_url($post)) ?>" alt="Image attached to post by @<?= e($username) ?>" loading="lazy">
            </a>
          </div>
        <?php endif; ?>
      </div>

      <div class="post-metrics">
        <div class="reaction-summary" aria-label="Reaction breakdown">
          <?php if ($reactionCount === 0): ?>
            <span class="muted">No reactions yet</span>
          <?php else: ?>
            <?php if ($likeCount > 0): ?>
              <span class="reaction-chip chip-like" title="<?= $likeCount ?> Like<?= $likeCount === 1 ? '' : 's' ?>"><?= icon('thumb', 14) ?><span><?= $likeCount ?></span></span>
            <?php endif; ?>
            <?php if ($loveCount > 0): ?>
              <span class="reaction-chip chip-love" title="<?= $loveCount ?> Love<?= $loveCount === 1 ? '' : 's' ?>"><?= icon('heart', 14) ?><span><?= $loveCount ?></span></span>
            <?php endif; ?>
            <?php if ($insightCount > 0): ?>
              <span class="reaction-chip chip-insightful" title="<?= $insightCount ?> Insightful"><?= icon('bulb', 14) ?><span><?= $insightCount ?></span></span>
            <?php endif; ?>
            <span class="reaction-total"><?= $reactionCount ?> <?= plural($reactionCount, 'reaction') ?></span>
          <?php endif; ?>
        </div>
        <a class="metric-link" href="<?= e(post_url($postId)) ?>#comments">
          <?= icon('comment', 15) ?><span><?= $commentCount ?> <?= plural($commentCount, 'comment') ?></span>
        </a>
      </div>

      <div class="post-actions">
        <?php foreach ($reactionTypes as $type => $meta):
            $active = ($viewerReaction === $type);
            $count = $meta['count'];
            ?>
          <form method="post" action="react.php" class="reaction-form">
            <?= csrf_field() ?>
            <input type="hidden" name="post_id" value="<?= $postId ?>">
            <input type="hidden" name="reaction_type" value="<?= e($type) ?>">
            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
            <button type="submit"
                    class="reaction-btn reaction-<?= e(strtolower($type)) ?><?= $active ? ' is-active' : '' ?>"
                    aria-pressed="<?= $active ? 'true' : 'false' ?>"
                    title="<?= $active ? 'Remove your ' . e(strtolower($type)) . ' reaction' : 'React with ' . e($type) ?>">
              <?= icon($meta['icon'], 17) ?>
              <span><?= e($type) ?></span>
              <?php if ($count > 0): ?><span class="reaction-btn-count"><?= $count ?></span><?php endif; ?>
            </button>
          </form>
        <?php endforeach; ?>
        <a class="reaction-btn reaction-comment-link" href="<?= e(post_url($postId)) ?>#comments" title="Comment on this post">
          <?= icon('comment', 17) ?><span>Comment</span>
        </a>
      </div>
    </article>
    <?php
}

/**
 * Relationship buttons/forms for a person row or profile header.
 * $status is the viewer's friendship status with that person (or null).
 */
function person_action_buttons(?string $status, ?int $requesterId, int $viewerId, int $targetUserId, string $returnTo): void
{
    if ($status === 'Accepted') {
        echo '<span class="badge badge-success">' . icon('check', 14) . ' Friends</span>';
        return;
    }
    if ($status === 'Pending' && $requesterId === $viewerId) {
        echo '<span class="badge badge-warn">' . icon('clock', 14) . ' Request sent</span>';
        return;
    }
    if ($status === 'Pending') {
        ?>
        <form method="post" action="friend_action.php" class="inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="accept">
          <input type="hidden" name="target_id" value="<?= $targetUserId ?>">
          <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
          <button type="submit" class="btn btn-primary btn-sm"><?= icon('check', 15) ?> Accept</button>
        </form>
        <form method="post" action="friend_action.php" class="inline-form" data-confirm="Decline this friend request?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="decline">
          <input type="hidden" name="target_id" value="<?= $targetUserId ?>">
          <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
          <button type="submit" class="btn btn-light btn-sm"><?= icon('x', 15) ?> Decline</button>
        </form>
        <?php
        return;
    }
    ?>
    <form method="post" action="friend_action.php" class="inline-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="send">
      <input type="hidden" name="target_id" value="<?= $targetUserId ?>">
      <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
      <button type="submit" class="btn btn-primary btn-sm"><?= icon('user-plus', 15) ?> Add friend</button>
    </form>
    <?php
}
