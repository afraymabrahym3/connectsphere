<?php
/**
 * ConnectSphere — toggle a reaction on a visible post.
 *
 * Clicking your active reaction removes it; clicking another type switches it.
 * PRIMARY KEY (user_id, post_id) guarantees at most one active reaction.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort_page(405, 'Method not allowed', 'Reactions are sent from the buttons on a post.');
}
require_csrf();

$postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
$type = $_POST['reaction_type'] ?? null;
$post = ($postId !== false && $postId > 0) ? get_post_raw($pdo, (int) $postId) : null;

$fallback = 'index.php';
if ($post) {
    $fallback = $post['group_id'] !== null ? group_url((int) $post['group_id']) : post_url((int) $postId);
}
$returnTo = safe_return_to($_POST['return_to'] ?? null, $fallback);

if (!$post) {
    flash('error', 'That post no longer exists.');
    redirect('index.php');
}
if (!is_string($type) || !in_array($type, REACTION_TYPES, true)) {
    flash('error', 'That reaction type is not supported.');
    redirect($returnTo);
}
if (!can_view_post($pdo, $post, $viewerId)) {
    abort_page(403, 'Not allowed', 'You cannot react to a post you are not allowed to see.');
}

toggle_reaction($pdo, $viewerId, (int) $postId, $type);

redirect($returnTo);
