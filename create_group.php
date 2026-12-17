<?php
/**
 * ConnectSphere — create an interest group.
 * The group and its first Admin membership are inserted in one transaction.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

$errors = [];
$name = '';
$description = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $name = trim((string) ($_POST['name'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));

    if (mb_strlen($name) < 3 || mb_strlen($name) > 80) {
        $errors[] = 'Group name must be between 3 and 80 characters long.';
    }
    if (mb_strlen($description) > 500) {
        $errors[] = 'The description can be at most 500 characters long.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            // Let the UNIQUE constraint catch case-insensitive duplicate names too.
            $stmt = $pdo->prepare(
                'INSERT INTO interest_groups (name, description, created_by) VALUES (?, ?, ?)'
            );
            $stmt->execute([$name, $description === '' ? null : $description, $viewerId]);
            $groupId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "INSERT INTO group_members (group_id, user_id, member_role, joined_at) VALUES (?, ?, 'Admin', NOW())"
            );
            $stmt->execute([$groupId, $viewerId]);

            $pdo->commit();

            flash('success', '“' . $name . '” is live! You are the group’s first admin.');
            redirect(group_url($groupId));
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (is_duplicate_key($e)) {
                $errors[] = 'A group with that name already exists. Try a more specific name.';
            } else {
                throw $e;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    http_response_code(422);
}

$pageTitle = 'Create a group';
$activeNav = 'groups';
$pageClass = 'page-narrow';
require __DIR__ . '/templates/header.php';
?>
<a class="back-link" href="groups.php"><?= icon('arrow-left', 16) ?> Back to groups</a>

<div class="edit-profile-grid">
  <section class="card form-card">
    <div class="form-card-head">
      <p class="eyebrow">Start something</p>
      <h1>Create a group</h1>
      <p class="muted">Give your topic a clear name and a short description so people know what they are joining.</p>
    </div>

    <?php render_error_list($errors); ?>

    <form method="post" action="create_group.php" class="form-stack">
      <?= csrf_field() ?>
      <div class="field">
        <label for="name">Group name</label>
        <input id="name" name="name" type="text" value="<?= e($name) ?>" required minlength="3" maxlength="80"
               placeholder="e.g. Campus Film Society" aria-describedby="name-hint">
        <p class="field-hint" id="name-hint">3–80 characters. Group names are unique (case-insensitive).</p>
      </div>
      <div class="field">
        <label for="description">Description <span class="label-optional">optional</span></label>
        <textarea id="description" name="description" rows="4" maxlength="500"
                  placeholder="What is this group for? When and where do members meet?"><?= e($description) ?></textarea>
        <p class="field-hint">Up to 500 characters.</p>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= icon('plus', 17) ?> Create group</button>
        <a class="btn btn-light" href="groups.php">Cancel</a>
      </div>
    </form>
  </section>

  <aside class="card profile-tips">
    <h2><?= icon('shield', 18) ?> How groups work</h2>
    <ul class="tip-list">
      <li>You become the group’s first <strong>Admin</strong>; everyone else joins as a <strong>Member</strong>.</li>
      <li>Only members can read the group feed, post in it, comment, or react.</li>
      <li>Admins can promote other members to Admin. An Admin cannot leave while they are the only Admin.</li>
      <li>Group posts are visible to members only — they never leak into the public newsfeed.</li>
    </ul>
  </aside>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
