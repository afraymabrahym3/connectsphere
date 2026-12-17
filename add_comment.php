<?php
/**
 * ConnectSphere — add a comment to a post the viewer is allowed to see.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort_page(405, 'Method not allowed', 'Comments are posted from the comment form on a post.');
}
require_csrf();

$postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
$post = ($postId !== false && $postId > 0) ? get_post_raw($pdo, (int) $postId) : null;
if (!$post) {
    flash('error', 'That post no longer exists.');
    redirect('index.php');
}

$returnTo = safe_return_to($_POST['return_to'] ?? null, post_url((int) $postId) . '#comments');
if (!can_view_post($pdo, $post, $viewerId)) {
    abort_page(403, 'Not allowed', 'You cannot comment on a post you are not allowed to see.');
}

$content = trim((string) ($_POST['content'] ?? ''));
if ($content === '') {
    flash('error', 'Write a comment before posting it.');
    redirect($returnTo);
}
if (mb_strlen($content) > 1000) {
    flash('error', 'Comments can be at most 1,000 characters long.');
    redirect($returnTo);
}

$stmt = $pdo->prepare('INSERT INTO comments (post_id, user_id, content) VALUES (?, ?, ?)');
$stmt->execute([(int) $postId, $viewerId, $content]);

redirect($returnTo);
