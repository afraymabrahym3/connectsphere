<?php
/**
 * ConnectSphere — edit your own post (text, optional image, visibility).
 * Group-scoped posts keep visibility = NULL; their audience cannot be changed.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$rawId = $isPost ? ($_POST['post_id'] ?? null) : ($_GET['id'] ?? null);
$postId = filter_var($rawId, FILTER_VALIDATE_INT);
if ($postId === false || $postId <= 0) {
    abort_page(404, 'Post not found', 'That post does not exist or may have been deleted.');
}

$post = get_post_raw($pdo, (int) $postId);
if (!$post) {
    abort_page(404, 'Post not found', 'That post does not exist or may have been deleted.');
}
if ((int) $post['user_id'] !== $viewerId) {
    abort_page(403, 'Not allowed', 'You can only edit posts that you wrote.');
}
if (!can_view_post($pdo, $post, $viewerId)) {
    abort_page(403, 'Not allowed', 'You can no longer access this group-scoped post.');
}

$isGroupPost = $post['group_id'] !== null;
$errors = [];
$content = (string) $post['content'];
$visibility = $post['visibility'];

if ($isPost) {
    require_csrf();

    $content = trim((string) ($_POST['content'] ?? ''));
    $removeImage = isset($_POST['remove_image']);

    if ($isGroupPost) {
        $visibility = null;
    } else {
        $visibility = (string) ($_POST['visibility'] ?? '');
        if (!in_array($visibility, ['Public', 'Friends Only'], true)) {
            $errors[] = 'Choose a valid post visibility (Public or Friends Only).';
        }
    }

    if ($content === '') {
        $errors[] = 'A post needs some text.';
    } elseif (mb_strlen($content) > 5000) {
        $errors[] = 'Posts can be at most 5,000 characters long.';
    }

    $newImagePath = $post['image_path'];
    $savedNewImage = null;

    if (!$errors) {
        if (is_upload_present('image')) {
            try {
                $savedNewImage = save_uploaded_image($_FILES['image'], 'posts', MAX_POST_IMAGE_BYTES);
                $newImagePath = $savedNewImage;
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        } elseif ($removeImage) {
            $newImagePath = null;
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'UPDATE posts SET content = ?, image_path = ?, visibility = ? WHERE post_id = ? AND user_id = ?'
            );
            $stmt->execute([$content, $newImagePath, $visibility, (int) $postId, $viewerId]);
        } catch (Throwable $e) {
            if ($savedNewImage !== null) {
                delete_post_image_file($savedNewImage);
            }
            throw $e;
        }

        if ($post['image_path'] !== null && $post['image_path'] !== $newImagePath) {
            delete_post_image_file($post['image_path']);
        }

        flash('success', 'Your post has been updated.');
        redirect(post_url((int) $postId));
    }

    http_response_code(422);
}

$pageTitle = 'Edit post';
$activeNav = $isGroupPost ? 'groups' : 'feed';
$pageClass = 'page-narrow';
require __DIR__ . '/templates/header.php';
?>
<a class="back-link" href="<?= e(post_url((int) $postId)) ?>"><?= icon('arrow-left', 16) ?> Back to post</a>

<section class="card form-card">
  <div class="form-card-head">
    <p class="eyebrow">Edit post</p>
    <h1>Make a change</h1>
    <p class="muted">
      <?php if ($isGroupPost): ?>
        This post belongs to <strong><?= e((string) $post['group_name']) ?></strong>. It stays visible to group members only.
      <?php else: ?>
        Choose who can see this post, or swap out its photo.
      <?php endif; ?>
    </p>
  </div>

  <?php render_error_list($errors); ?>

  <form method="post" action="edit_post.php?id=<?= (int) $postId ?>" enctype="multipart/form-data" class="form-stack">
    <?= csrf_field() ?>
    <input type="hidden" name="post_id" value="<?= (int) $postId ?>">

    <div class="field">
      <label for="content">Post text</label>
      <textarea id="content" name="content" rows="7" maxlength="5000" required><?= e($content) ?></textarea>
      <p class="field-hint">Up to 5,000 characters.</p>
    </div>

    <?php if ($isGroupPost): ?>
      <div class="scope-note"><?= icon('lock', 16) ?><span>Group post · visible to members of <?= e((string) $post['group_name']) ?> only</span></div>
    <?php else: ?>
      <div class="field">
        <label for="visibility">Who can see this?</label>
        <select id="visibility" name="visibility" required>
          <option value="Public"<?= $visibility === 'Public' ? ' selected' : '' ?>>Public — everyone signed in</option>
          <option value="Friends Only"<?= $visibility === 'Friends Only' ? ' selected' : '' ?>>Friends Only — accepted friends</option>
        </select>
      </div>
    <?php endif; ?>

    <?php if (!empty($post['image_path'])): ?>
      <div class="field">
        <span class="label-text">Current photo</span>
        <div class="edit-image-preview">
          <img src="<?= e(post_image_url($post)) ?>" alt="Current image attached to this post">
        </div>
        <label class="checkbox-row">
          <input type="checkbox" name="remove_image" value="1">
          <span>Remove the current photo</span>
        </label>
      </div>
    <?php endif; ?>

    <div class="field">
      <label for="image"><?= !empty($post['image_path']) ? 'Replace photo (optional)' : 'Add a photo (optional)' ?></label>
      <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/gif,image/webp"
             data-file-label="edit-post-file-name">
      <p class="field-hint" id="edit-post-file-name">JPG, PNG, GIF, or WebP · up to 3 MB.</p>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= icon('check', 17) ?> Save changes</button>
      <a class="btn btn-light" href="<?= e(post_url((int) $postId)) ?>">Cancel</a>
    </div>
  </form>
</section>
<?php require __DIR__ . '/templates/footer.php'; ?>
