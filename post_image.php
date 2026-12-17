<?php
/**
 * ConnectSphere — privacy-aware post image endpoint.
 *
 * Uploaded and seed post images live under uploads/posts/ and uploads/seed/,
 * both blocked from direct web access by .htaccess. This script checks the
 * same can_view_post() rule used by the feed before streaming the file, so a
 * Friends Only or group-scoped photo cannot be fetched by URL alone. (Profile
 * photos are public profile content and are served directly from uploads/profiles/.)
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

$viewer = current_user();
if (!$viewer) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Authentication required.');
}

$postId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($postId === false || $postId === null || $postId <= 0) {
    abort_page(404, 'Image not found', 'That image does not exist.');
}

$post = get_post_raw($pdo, (int) $postId);
if (!$post) {
    abort_page(404, 'Image not found', 'That image does not exist.');
}
// Authorize before revealing whether a private post has an image attached.
if (!can_view_post($pdo, $post, (int) $viewer['user_id'])) {
    abort_page(403, 'Not allowed', 'This image belongs to a post you are not allowed to see.');
}
if (empty($post['image_path'])) {
    abort_page(404, 'Image not found', 'That image does not exist.');
}

$relativePath = (string) $post['image_path'];
if (!preg_match('~^uploads/(posts|seed)/[A-Za-z0-9][A-Za-z0-9._\-]*$~', $relativePath, $matches)) {
    abort_page(404, 'Image not found', 'That image does not exist.');
}

$baseDirectory = realpath(__DIR__ . '/uploads/' . $matches[1]);
$fullPath = realpath(__DIR__ . '/' . $relativePath);

if (
    $baseDirectory === false
    || $fullPath === false
    || !str_starts_with($fullPath, $baseDirectory . DIRECTORY_SEPARATOR)
    || !is_file($fullPath)
) {
    abort_page(404, 'Image not found', 'That image file is missing.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($fullPath);
$allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
if (!is_string($mime) || !in_array($mime, $allowedMimes, true)) {
    abort_page(404, 'Image not found', 'That image file is not a supported format.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($fullPath));
header('Cache-Control: private, max-age=3600');
header('Content-Disposition: inline; filename="' . basename($fullPath) . '"');
readfile($fullPath);
exit;
