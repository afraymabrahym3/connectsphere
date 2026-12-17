<?php
/**
 * ConnectSphere — create a post (newsfeed or group feed).
 * POST only. Group posts always get visibility = NULL (audience = group members).
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort_page(405, 'Method not allowed', 'Posts are created from the composer form on the newsfeed or a group page.');
}
require_csrf();

$content = trim((string) ($_POST['content'] ?? ''));
$rawGroupId = $_POST['group_id'] ?? '';
$groupId = null;
$visibility = null;

if ($rawGroupId !== '' && $rawGroupId !== null) {
    if (!is_string($rawGroupId) && !is_int($rawGroupId)) {
        flash('error', 'Invalid group selection.');
        redirect('groups.php');
    }
    $parsedGroupId = filter_var($rawGroupId, FILTER_VALIDATE_INT);
    if ($parsedGroupId === false || $parsedGroupId <= 0) {
        flash('error', 'Invalid group selection.');
        redirect('groups.php');
    }
    $groupId = (int) $parsedGroupId;
}

if ($groupId !== null) {
    $group = get_group($pdo, $groupId);
    if (!$group) {
        flash('error', 'That group no longer exists.');
        redirect('groups.php');
    }
    $fallback = 'group.php?id=' . $groupId . '#group-composer';
    if (!is_group_member($pdo, $groupId, $viewerId)) {
        flash('error', 'Join this group before posting in it.');
        redirect(group_url($groupId));
    }
    $visibility = null; // group-scoped post: audience is defined by membership, enforced by CHECK
} else {
    $fallback = 'index.php#composer';
    $requestedVisibility = $_POST['visibility'] ?? 'Public';
    if (!is_string($requestedVisibility) || !in_array($requestedVisibility, ['Public', 'Friends Only'], true)) {
        flash('error', 'Choose a valid post visibility (Public or Friends Only).');
        redirect($fallback);
    }
    $visibility = $requestedVisibility;
}

if ($content === '') {
    flash('error', 'Write something before posting.');
    redirect($fallback);
}
if (mb_strlen($content) > 5000) {
    flash('error', 'Posts can be at most 5,000 characters long.');
    redirect($fallback);
}

$imagePath = null;
if (is_upload_present('image')) {
    try {
        $imagePath = save_uploaded_image($_FILES['image'], 'posts', MAX_POST_IMAGE_BYTES);
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
        redirect($fallback);
    }
}

try {
    $stmt = $pdo->prepare(
        'INSERT INTO posts (user_id, group_id, content, image_path, visibility) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$viewerId, $groupId, $content, $imagePath, $visibility]);
} catch (Throwable $e) {
    if ($imagePath !== null) {
        delete_post_image_file($imagePath);
    }
    throw $e;
}

flash('success', $groupId !== null ? 'Your post is now live in the group.' : 'Post published to your newsfeed.');
redirect($groupId !== null ? group_url($groupId) : 'index.php');
