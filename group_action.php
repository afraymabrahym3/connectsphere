<?php
/**
 * ConnectSphere — group membership actions: join, leave, promote.
 *
 * Rules enforced here in addition to the database constraints:
 *   - joining creates a Member row; the creator was inserted as Admin with the group
 *   - an Admin cannot leave while they are the only Admin (promote someone first)
 *   - only an Admin can promote another member to Admin
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort_page(405, 'Method not allowed', 'Group actions are sent from the buttons on the Groups pages.');
}
require_csrf();

$action = $_POST['action'] ?? null;
$groupId = filter_var($_POST['group_id'] ?? null, FILTER_VALIDATE_INT);

if (!is_string($action) || !in_array($action, ['join', 'leave', 'promote'], true)) {
    flash('error', 'Unknown group action.');
    redirect('groups.php');
}
if ($groupId === false || $groupId === null || $groupId <= 0) {
    flash('error', 'Invalid group.');
    redirect('groups.php');
}
$groupId = (int) $groupId;

$group = get_group($pdo, $groupId);
if (!$group) {
    flash('error', 'That group no longer exists.');
    redirect('groups.php');
}

$returnTo = safe_return_to($_POST['return_to'] ?? null, group_url($groupId));
$groupName = $group['name'];
$messageType = 'info';
$message = '';

if ($action === 'join') {
    $existing = get_membership($pdo, $groupId, $viewerId);
    if ($existing) {
        $message = 'You are already a member of ' . $groupName . '.';
    } else {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO group_members (group_id, user_id, member_role, joined_at) VALUES (?, ?, 'Member', NOW())"
            );
            $stmt->execute([$groupId, $viewerId]);
            $messageType = 'success';
            $message = 'Welcome to ' . $groupName . '! You can now post and react in the group.';
        } catch (PDOException $e) {
            if (is_duplicate_key($e)) {
                $message = 'You are already a member of ' . $groupName . '.';
            } else {
                throw $e;
            }
        }
    }
    flash($messageType, $message);
    redirect($returnTo);
}

if ($action === 'leave') {
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT member_role FROM group_members WHERE group_id = ? AND user_id = ? FOR UPDATE'
        );
        $stmt->execute([$groupId, $viewerId]);
        $role = $stmt->fetchColumn();

        if ($role === false) {
            $pdo->commit();
            $message = 'You are not a member of ' . $groupName . '.';
        } elseif ($role === 'Admin') {
            // Lock the other admin rows and check whether at least one remains.
            $stmt = $pdo->prepare(
                "SELECT user_id FROM group_members
                 WHERE group_id = ? AND member_role = 'Admin' AND user_id <> ?
                 FOR UPDATE"
            );
            $stmt->execute([$groupId, $viewerId]);
            $otherAdmins = $stmt->fetchAll();

            if (!$otherAdmins) {
                $pdo->commit();
                $messageType = 'error';
                $message = 'You are the only admin of ' . $groupName . '. Promote another member to admin before leaving.';
            } else {
                $stmt = $pdo->prepare('DELETE FROM group_members WHERE group_id = ? AND user_id = ?');
                $stmt->execute([$groupId, $viewerId]);
                $pdo->commit();
                $messageType = 'success';
                $message = 'You left ' . $groupName . '. Your posts stay in the group.';
            }
        } else {
            $stmt = $pdo->prepare('DELETE FROM group_members WHERE group_id = ? AND user_id = ?');
            $stmt->execute([$groupId, $viewerId]);
            $pdo->commit();
            $messageType = 'success';
            $message = 'You left ' . $groupName . '. Your posts stay in the group.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    flash($messageType, $message);
    redirect($returnTo);
}

/* promote */
$targetId = filter_var($_POST['target_id'] ?? null, FILTER_VALIDATE_INT);
if ($targetId === false || $targetId === null || $targetId <= 0) {
    flash('error', 'Invalid member.');
    redirect($returnTo);
}
$targetId = (int) $targetId;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT member_role FROM group_members WHERE group_id = ? AND user_id = ? FOR UPDATE'
    );
    $stmt->execute([$groupId, $viewerId]);
    $viewerRole = $stmt->fetchColumn();

    if ($viewerRole !== 'Admin') {
        $pdo->rollBack();
        $messageType = 'error';
        $message = 'Only a group admin can promote members.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT member_role FROM group_members WHERE group_id = ? AND user_id = ? FOR UPDATE'
        );
        $stmt->execute([$groupId, $targetId]);
        $targetRole = $stmt->fetchColumn();

        if ($targetRole === false) {
            $pdo->rollBack();
            $messageType = 'error';
            $message = 'That user is not a member of this group.';
        } elseif ($targetRole === 'Admin') {
            $pdo->commit();
            $message = 'That member is already an admin.';
        } else {
            $stmt = $pdo->prepare(
                "UPDATE group_members SET member_role = 'Admin' WHERE group_id = ? AND user_id = ?"
            );
            $stmt->execute([$groupId, $targetId]);
            $pdo->commit();
            $messageType = 'success';
            $message = 'Member promoted to admin.';
        }
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

flash($messageType, $message);
redirect($returnTo);
