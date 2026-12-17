<?php
/**
 * ConnectSphere — edit bio and profile photo. Join date, username, and email
 * are read-only here (username/email are unique account identifiers).
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$user = require_login();
$userId = (int) $user['user_id'];

$errors = [];
$bio = (string) ($user['bio'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $bio = trim((string) ($_POST['bio'] ?? ''));
    $removePhoto = isset($_POST['remove_photo']);

    if (mb_strlen($bio) > 500) {
        $errors[] = 'Your bio can be at most 500 characters long.';
    }

    if (!$errors) {
        $newPhoto = $user['profile_photo'];
        $savedNewPhoto = null;

        if (is_upload_present('profile_photo')) {
            try {
                $savedNewPhoto = save_uploaded_image($_FILES['profile_photo'], 'profiles', MAX_PROFILE_IMAGE_BYTES);
                $newPhoto = $savedNewPhoto;
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        } elseif ($removePhoto) {
            $newPhoto = null;
        }

        if (!$errors) {
            try {
                $stmt = $pdo->prepare('UPDATE users SET bio = ?, profile_photo = ? WHERE user_id = ?');
                $stmt->execute([$bio === '' ? null : $bio, $newPhoto, $userId]);
            } catch (Throwable $e) {
                if ($savedNewPhoto !== null) {
                    delete_profile_photo_file($savedNewPhoto);
                }
                throw $e;
            }

            if (!empty($user['profile_photo']) && $user['profile_photo'] !== $newPhoto) {
                delete_profile_photo_file($user['profile_photo']);
            }

            flash('success', 'Your profile has been updated.');
            redirect('profile.php');
        }
    }

    http_response_code(422);
}

$pageTitle = 'Edit profile';
$activeNav = '';
$pageClass = 'page-narrow';
require __DIR__ . '/templates/header.php';
?>
<a class="back-link" href="profile.php"><?= icon('arrow-left', 16) ?> Back to my profile</a>

<div class="edit-profile-grid">
  <section class="card form-card">
    <div class="form-card-head">
      <p class="eyebrow">Profile settings</p>
      <h1>Edit your profile</h1>
      <p class="muted">A short bio and a clear photo help friends recognise you across the feed and in groups.</p>
    </div>

    <?php render_error_list($errors); ?>

    <form method="post" action="edit_profile.php" enctype="multipart/form-data" class="form-stack">
      <?= csrf_field() ?>

      <div class="field">
        <label for="bio">Bio</label>
        <textarea id="bio" name="bio" rows="4" maxlength="500" placeholder="Tell people a little about yourself…"><?= e($bio) ?></textarea>
        <p class="field-hint">Up to 500 characters. Shown on your profile and in friend suggestions.</p>
      </div>

      <div class="field">
        <span class="label-text">Profile photo</span>
        <div class="photo-upload-row">
          <span class="photo-preview"><?= avatar_html($user, 'xl') ?></span>
          <div class="photo-upload-controls">
            <label class="btn btn-light btn-sm file-btn" for="profile_photo">
              <?= icon('image', 16) ?> Choose image
            </label>
            <input id="profile_photo" name="profile_photo" type="file" class="sr-only"
                   accept="image/jpeg,image/png,image/gif,image/webp"
                   data-file-label="profile-file-name" data-preview="profile-photo-preview">
            <p class="field-hint" id="profile-file-name">JPG, PNG, GIF, or WebP · up to 2 MB.</p>
            <span class="photo-preview-inline" id="profile-photo-preview" hidden></span>
          </div>
        </div>
        <?php if (!empty($user['profile_photo'])): ?>
          <label class="checkbox-row">
            <input type="checkbox" name="remove_photo" value="1">
            <span>Remove my current photo and use my initial instead</span>
          </label>
        <?php endif; ?>
      </div>

      <div class="account-facts">
        <div><span class="label-text">Username</span><strong>@<?= e($user['username']) ?></strong></div>
        <div><span class="label-text">Email</span><strong><?= e($user['email']) ?></strong></div>
        <div><span class="label-text">Joined</span><strong><?= e(format_date($user['join_date'])) ?></strong></div>
      </div>
      <p class="field-hint">Username, email, and join date are fixed account details in this version of ConnectSphere.</p>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= icon('check', 17) ?> Save profile</button>
        <a class="btn btn-light" href="profile.php">Cancel</a>
      </div>
    </form>
  </section>

  <aside class="card profile-tips">
    <h2><?= icon('shield', 18) ?> Photo safety</h2>
    <ul class="tip-list">
      <li>Only raster images are accepted: JPG, PNG, GIF, or WebP. SVG uploads are rejected.</li>
      <li>The server checks the file’s real MIME type and decodes it with <code>getimagesize()</code>.</li>
      <li>Files are renamed to random 128-bit names and stored in <code>uploads/profiles/</code>.</li>
    </ul>
  </aside>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
