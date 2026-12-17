<?php
/**
 * ConnectSphere — safe image uploads.
 *
 * Validation layers:
 *   1. PHP upload status and size limit
 *   2. Real MIME type via finfo (never trust the filename or browser MIME)
 *   3. Raster-only allow list: JPEG, PNG, GIF, WebP (SVG is rejected)
 *   4. getimagesize() confirms the bytes decode as an image with sane dimensions
 *   5. Random 128-bit filename + fixed directory (no user-controlled path)
 */

declare(strict_types=1);

const UPLOAD_IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
];

const MAX_PROFILE_IMAGE_BYTES = 2 * 1024 * 1024; // 2 MB
const MAX_POST_IMAGE_BYTES    = 3 * 1024 * 1024; // 3 MB

/** True when the browser sent a file for this field (even if it later fails validation). */
function is_upload_present(string $field): bool
{
    return isset($_FILES[$field]['error']) && $_FILES[$field]['error'] !== UPLOAD_ERR_NO_FILE;
}

/**
 * Validate and move an uploaded image into uploads/posts or uploads/profiles.
 * Returns the path stored in the database, e.g. "uploads/posts/<32 hex>.jpg".
 *
 * @param array<string, mixed> $file one entry from $_FILES
 * @throws RuntimeException with a message safe to show to the user
 */
function save_uploaded_image(array $file, string $kind, int $maxBytes, int $maxDimension = 8000): string
{
    $targets = [
        'posts'    => 'uploads/posts',
        'profiles' => 'uploads/profiles',
    ];
    if (!isset($targets[$kind])) {
        throw new RuntimeException('Unknown upload destination.');
    }

    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($error) || !isset($file['tmp_name'], $file['size']) || !is_string($file['tmp_name']) || !is_int($file['size'])) {
        throw new RuntimeException('The image upload was malformed. Please choose the file again.');
    }

    $limitLabel = rtrim(rtrim(number_format($maxBytes / 1048576, 1), '0'), '.') . ' MB';

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('The image is too large. The maximum size is ' . $limitLabel . '.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The upload did not complete. Please try again.');
    }
    if ($file['size'] <= 0 || $file['size'] > $maxBytes) {
        throw new RuntimeException('The image is too large. The maximum size is ' . $limitLabel . '.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('The uploaded file could not be verified.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!is_string($mime) || !isset(UPLOAD_IMAGE_TYPES[$mime])) {
        throw new RuntimeException('Only JPG, PNG, GIF, or WebP images are allowed.');
    }

    $info = @getimagesize($file['tmp_name']);
    if ($info === false || empty($info[0]) || empty($info[1])) {
        throw new RuntimeException('The file is not a readable image.');
    }
    if ($info[0] > $maxDimension || $info[1] > $maxDimension) {
        throw new RuntimeException('The image dimensions are too large (maximum ' . $maxDimension . ' × ' . $maxDimension . ' px).');
    }

    $extension = UPLOAD_IMAGE_TYPES[$mime];
    $directory = __DIR__ . '/../' . $targets[$kind];
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('The upload folder is missing and could not be created.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = $directory . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('The image could not be saved. Check that the uploads folder is writable by Apache.');
    }
    @chmod($destination, 0644);

    return $targets[$kind] . '/' . $filename;
}

/** Remove a previously uploaded post image (never touches bundled seed images). */
function delete_post_image_file(?string $relativePath): void
{
    if ($relativePath !== null && preg_match('~^uploads/posts/[a-f0-9]{32}\.(?:jpg|png|gif|webp)$~', $relativePath)) {
        $fullPath = __DIR__ . '/../' . $relativePath;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}

/** Remove a previously uploaded profile photo. */
function delete_profile_photo_file(?string $relativePath): void
{
    if ($relativePath !== null && preg_match('~^uploads/profiles/[a-f0-9]{32}\.(?:jpg|png|gif|webp)$~', $relativePath)) {
        $fullPath = __DIR__ . '/../' . $relativePath;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
