<?php
/**
 * ConnectSphere — session authentication helpers.
 */

declare(strict_types=1);

/** Currently logged-in user row, or null. Loaded fresh from the database once per request. */
function current_user(): ?array
{
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
        return null;
    }

    $stmt = db()->prepare('SELECT user_id, username, email, bio, profile_photo, join_date FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([(int) $userId]);
    $row = $stmt->fetch();

    if (!$row) {
        // Account no longer exists: clear the stale session.
        unset($_SESSION['user_id']);
        return null;
    }
    $user = $row;
    return $user;
}

/** Require a logged-in user; otherwise send the visitor to the login page. */
function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('info', 'Please log in to continue.');
        redirect('login.php');
    }
    return $user;
}

/** For login.php and register.php: logged-in users go straight to the feed. */
function require_guest(): void
{
    if (current_user()) {
        redirect('index.php');
    }
}

/** Fetch any user's public profile row by id. */
function find_user_by_id(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT user_id, username, email, bio, profile_photo, join_date FROM users WHERE user_id = ? LIMIT 1'
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    return $user ?: null;
}

/** Log a user in: regenerate the session id (prevents session fixation) and store the id. */
function login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
}
