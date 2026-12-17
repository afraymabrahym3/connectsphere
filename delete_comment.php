<?php
/**
 * ConnectSphere — delete your own comment.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort_page(405, 'Method not allowed', 'Comments are deleted from the comment list on a post.');
}
require_csrf();

$commentId = filter_var($_POST['comment_id'] ?? null, FILTER_VALIDATE_INT);
$returnTo = safe_return_to($_POST['return_to'] ?? null, 'index.php');

if ($commentId === false || $commentId <= 0) {
    flash('error', 'Invalid comment.');
    redirect($returnTo);
}

$stmt = $pdo->prepare('SELECT comment_id, post_id, user_id FROM comments WHERE comment_id = ? LIMIT 1');
$stmt->execute([(int) $commentId]);
$comment = $stmt->fetch();

if (!$comment) {
    flash('info', 'That comment was already removed.');
    redirect($returnTo);
}
if ((int) $comment['user_id'] !== $viewerId) {
    abort_page(403, 'Not allowed', 'You can only delete comments that you wrote.');
}

$returnTo = safe_return_to($_POST['return_to'] ?? null, post_url((int) $comment['post_id']) . '#comments');

try {
    $stmt = $pdo->prepare('DELETE FROM comments WHERE comment_id = ? AND user_id = ?');
    $stmt->execute([(int) $commentId, $viewerId]);
} catch (Throwable $e) {
    throw $e;
}

flash('success', 'Comment deleted.');
redirect($returnTo);
