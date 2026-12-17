<?php
/**
 * ConnectSphere — delete your own post.
 * Comments and reactions are removed by ON DELETE CASCADE; the uploaded image
 * file is removed from disk by the application.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort_page(405, 'Method not allowed', 'Posts can only be deleted from the delete button on the post.');
}
require_csrf();

$returnTo = safe_return_to($_POST['return_to'] ?? null, 'index.php');
$postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
if ($postId === false || $postId <= 0) {
    flash('error', 'Invalid post.');
    redirect($returnTo);
}

$post = get_post_raw($pdo, (int) $postId);
if (!$post) {
    flash('info', 'That post was already removed.');
    redirect($returnTo);
}
if ((int) $post['user_id'] !== $viewerId) {
    abort_page(403, 'Not allowed', 'You can only delete posts that you wrote.');
}

try {
    $stmt = $pdo->prepare('DELETE FROM posts WHERE post_id = ? AND user_id = ?');
    $stmt->execute([(int) $postId, $viewerId]);
} catch (Throwable $e) {
    throw $e;
}

if (!empty($post['image_path'])) {
    delete_post_image_file($post['image_path']);
}

// If the user deleted the post while on its detail page, that page no longer exists.
if (preg_match('/^post\.php\?/', $returnTo)) {
    $returnTo = $post['group_id'] !== null ? group_url((int) $post['group_id']) : 'index.php';
}

flash('success', 'Post deleted.');
redirect($returnTo);
