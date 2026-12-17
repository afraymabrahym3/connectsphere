<?php
/**
 * ConnectSphere — send, accept, or decline a friend request.
 *
 * The canonical pair row is locked with SELECT ... FOR UPDATE inside a
 * transaction, then transitioned:
 *   none / Declined --send--> Pending (requester = sender, responded_at = NULL)
 *   Pending (other is requester) --accept--> Accepted (responded_at = NOW())
 *   Pending (other is requester) --decline-> Declined  (responded_at = NOW())
 *
 * Sending while the other person already has a Pending request incoming is
 * rejected with a prompt to accept/decline that request instead. This keeps
 * every transition explicit and prevents duplicate or crossed requests.
 */

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
$viewer = require_login();
$viewerId = (int) $viewer['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abort_page(405, 'Method not allowed', 'Friend requests are sent from the buttons on a profile or the Friends page.');
}
require_csrf();

$returnTo = safe_return_to($_POST['return_to'] ?? null, 'friends.php');
$action = $_POST['action'] ?? null;
$targetId = filter_var($_POST['target_id'] ?? null, FILTER_VALIDATE_INT);

if (!is_string($action) || !in_array($action, ['send', 'accept', 'decline'], true)) {
    flash('error', 'Unknown friend action.');
    redirect($returnTo);
}
if ($targetId === false || $targetId === null || $targetId <= 0) {
    flash('error', 'Invalid user.');
    redirect($returnTo);
}
$targetId = (int) $targetId;

if ($targetId === $viewerId) {
    flash('error', 'You cannot send a friend request to yourself.');
    redirect($returnTo);
}

$target = find_user_by_id($pdo, $targetId);
if (!$target) {
    flash('error', 'That user no longer exists.');
    redirect($returnTo);
}
$targetName = $target['username'];

$low = min($viewerId, $targetId);
$high = max($viewerId, $targetId);
$messageType = 'info';
$message = '';

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT status, requester_id FROM friendships WHERE user_low_id = ? AND user_high_id = ? FOR UPDATE'
    );
    $stmt->execute([$low, $high]);
    $row = $stmt->fetch();

    if ($action === 'send') {
        if (!$row) {
            $stmt = $pdo->prepare(
                "INSERT INTO friendships (user_low_id, user_high_id, requester_id, status, created_at, responded_at)
                 VALUES (?, ?, ?, 'Pending', NOW(), NULL)"
            );
            $stmt->execute([$low, $high, $viewerId]);
            $messageType = 'success';
            $message = 'Friend request sent to @' . $targetName . '.';
        } elseif ($row['status'] === 'Accepted') {
            $messageType = 'info';
            $message = 'You and @' . $targetName . ' are already friends.';
        } elseif ($row['status'] === 'Pending') {
            if ((int) $row['requester_id'] === $viewerId) {
                $messageType = 'info';
                $message = 'You already have a pending request with @' . $targetName . '.';
            } else {
                $messageType = 'error';
                $message = '@' . $targetName . ' already sent you a friend request. Accept or decline it from your requests.';
            }
        } else { // Declined: either user may re-open the pair with a fresh request.
            $stmt = $pdo->prepare(
                "UPDATE friendships
                 SET requester_id = ?, status = 'Pending', created_at = NOW(), responded_at = NULL
                 WHERE user_low_id = ? AND user_high_id = ?"
            );
            $stmt->execute([$viewerId, $low, $high]);
            $messageType = 'success';
            $message = 'Friend request sent to @' . $targetName . '.';
        }
    } elseif ($action === 'accept') {
        if (!$row || $row['status'] !== 'Pending') {
            $messageType = 'error';
            $message = 'That friend request is no longer pending.';
        } elseif ((int) $row['requester_id'] === $viewerId) {
            $messageType = 'error';
            $message = 'You cannot accept a friend request that you sent.';
        } else {
            $stmt = $pdo->prepare(
                "UPDATE friendships SET status = 'Accepted', responded_at = NOW()
                 WHERE user_low_id = ? AND user_high_id = ?"
            );
            $stmt->execute([$low, $high]);
            $messageType = 'success';
            $message = 'You and @' . $targetName . ' are now friends.';
        }
    } else { // decline
        if (!$row || $row['status'] !== 'Pending') {
            $messageType = 'error';
            $message = 'That friend request is no longer pending.';
        } elseif ((int) $row['requester_id'] === $viewerId) {
            $messageType = 'error';
            $message = 'You cannot decline a friend request that you sent.';
        } else {
            $stmt = $pdo->prepare(
                "UPDATE friendships SET status = 'Declined', responded_at = NOW()
                 WHERE user_low_id = ? AND user_high_id = ?"
            );
            $stmt->execute([$low, $high]);
            $messageType = 'info';
            $message = 'Friend request from @' . $targetName . ' declined.';
        }
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (is_duplicate_key($e)) {
        flash('info', 'A friendship request for this person already exists. Please refresh and try again.');
        redirect($returnTo);
    }
    throw $e;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

flash($messageType, $message);
redirect($returnTo);
