<?php
/**
 * ConnectSphere — friendship queries.
 *
 * A friendship is stored ONCE per unordered pair of users:
 *   user_low_id < user_high_id, and requester_id is one of those two ids.
 * The addressee is therefore derived (the participant who is not the requester).
 */

declare(strict_types=1);

/** Find the single friendship row for a pair of users, regardless of direction. */
function friendship_between(PDO $pdo, int $userA, int $userB): ?array
{
    if ($userA === $userB) {
        return null;
    }
    $low = min($userA, $userB);
    $high = max($userA, $userB);

    $stmt = $pdo->prepare(
        'SELECT user_low_id, user_high_id, requester_id, status, created_at, responded_at
         FROM friendships
         WHERE user_low_id = ? AND user_high_id = ?'
    );
    $stmt->execute([$low, $high]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** True only when an Accepted row exists — pending requests never grant friend access. */
function are_friends(PDO $pdo, int $userA, int $userB): bool
{
    $friendship = friendship_between($pdo, $userA, $userB);
    return $friendship !== null && $friendship['status'] === 'Accepted';
}

/** Number of incoming Pending requests waiting for this user. */
function pending_request_count(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM friendships
         WHERE status = 'Pending'
           AND requester_id <> ?
           AND (user_low_id = ? OR user_high_id = ?)"
    );
    $stmt->execute([$userId, $userId, $userId]);
    return (int) $stmt->fetchColumn();
}

/** Number of Accepted friendships for a user. */
function count_accepted_friends(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM friendships
         WHERE status = 'Accepted' AND (user_low_id = ? OR user_high_id = ?)"
    );
    $stmt->execute([$userId, $userId]);
    return (int) $stmt->fetchColumn();
}

/** Accepted friends, most recently connected first. */
function list_friends(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        "SELECT u.user_id, u.username, u.bio, u.profile_photo, u.join_date,
                f.responded_at AS friends_since
         FROM friendships f
         JOIN users u
           ON u.user_id = IF(f.user_low_id = ?, f.user_high_id, f.user_low_id)
         WHERE f.status = 'Accepted'
           AND (f.user_low_id = ? OR f.user_high_id = ?)
         ORDER BY f.responded_at DESC, u.username ASC"
    );
    $stmt->execute([$userId, $userId, $userId]);
    return $stmt->fetchAll();
}

/** Incoming Pending requests: the requester is the other participant, never the viewer. */
function list_incoming_requests(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        "SELECT u.user_id, u.username, u.bio, u.profile_photo,
                f.created_at AS requested_at
         FROM friendships f
         JOIN users u ON u.user_id = f.requester_id
         WHERE f.status = 'Pending'
           AND f.requester_id <> ?
           AND (f.user_low_id = ? OR f.user_high_id = ?)
         ORDER BY f.created_at DESC"
    );
    $stmt->execute([$userId, $userId, $userId]);
    return $stmt->fetchAll();
}

/** Outgoing Pending requests: the current user is the requester. */
function list_outgoing_requests(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        "SELECT u.user_id, u.username, u.bio, u.profile_photo,
                f.created_at AS requested_at
         FROM friendships f
         JOIN users u
           ON u.user_id = IF(f.requester_id = f.user_low_id, f.user_high_id, f.user_low_id)
         WHERE f.status = 'Pending'
           AND f.requester_id = ?
         ORDER BY f.created_at DESC"
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/**
 * People search / suggestions.
 *
 * With $onlyNew = true, returns users with no Accepted or Pending row with the
 * viewer (Declined rows are allowed because declining re-opens future requests).
 * Otherwise searches usernames; $query = null lists everyone, accepted friends last.
 *
 * Each row includes friendship_status and friendship_requester (NULL when no row).
 */
function find_people(PDO $pdo, int $viewerId, ?string $query = null, int $limit = 24, bool $onlyNew = false): array
{
    $sql = "SELECT u.user_id, u.username, u.bio, u.profile_photo, u.join_date,
                   f.status AS friendship_status,
                   f.requester_id AS friendship_requester
            FROM users u
            LEFT JOIN friendships f
              ON f.user_low_id = LEAST(u.user_id, :viewer_join)
             AND f.user_high_id = GREATEST(u.user_id, :viewer_join_high)
            WHERE u.user_id <> :viewer_exclude";

    $params = [
        ':viewer_join'       => $viewerId,
        ':viewer_join_high'  => $viewerId,
        ':viewer_exclude'    => $viewerId,
    ];

    if ($onlyNew) {
        $sql .= " AND (f.status IS NULL OR f.status = 'Declined')
                  ORDER BY u.join_date DESC, u.username ASC";
    } else {
        if ($query !== null && $query !== '') {
            $sql .= " AND u.username LIKE :pattern ESCAPE '!'
                      ORDER BY CASE WHEN f.status = 'Accepted' THEN 1 ELSE 0 END, u.username ASC";
            $params[':pattern'] = '%' . like_escape($query) . '%';
        } else {
            $sql .= " ORDER BY CASE WHEN f.status = 'Accepted' THEN 1 ELSE 0 END, u.username ASC";
        }
    }

    $sql .= ' LIMIT :limit';

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':viewer_join', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':viewer_join_high', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':viewer_exclude', $viewerId, PDO::PARAM_INT);
    if (isset($params[':pattern'])) {
        // Bound as a string so LIKE wildcards and escaped search text survive intact.
        $stmt->bindValue(':pattern', $params[':pattern'], PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}
