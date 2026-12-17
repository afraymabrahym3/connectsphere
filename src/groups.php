<?php
/**
 * ConnectSphere — interest group queries.
 *
 * interest_groups (1) --- (N) group_members (N) --- (1) users
 * group_members is the associative entity carrying member_role and joined_at.
 */

declare(strict_types=1);

/** Fetch a group with its creator username and live member count. */
function get_group(PDO $pdo, int $groupId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT g.group_id, g.name, g.description, g.created_by, g.created_at,
                u.username AS creator_username,
                (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.group_id) AS member_count
         FROM interest_groups g
         JOIN users u ON u.user_id = g.created_by
         WHERE g.group_id = ?
         LIMIT 1'
    );
    $stmt->execute([$groupId]);
    $group = $stmt->fetch();
    return $group ?: null;
}

/** The viewer's membership row for a group, or null when not a member. */
function get_membership(PDO $pdo, int $groupId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT group_id, user_id, member_role, joined_at
         FROM group_members
         WHERE group_id = ? AND user_id = ?'
    );
    $stmt->execute([$groupId, $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function is_group_member(PDO $pdo, int $groupId, int $userId): bool
{
    return get_membership($pdo, $groupId, $userId) !== null;
}

/** Number of groups a user belongs to. */
function count_user_groups(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM group_members WHERE user_id = ?');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

/** Groups a user belongs to, with their role and join date. */
function list_user_groups(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT g.group_id, g.name, g.description, gm.member_role, gm.joined_at
         FROM group_members gm
         JOIN interest_groups g ON g.group_id = gm.group_id
         WHERE gm.user_id = ?
         ORDER BY gm.joined_at DESC, g.name ASC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/**
 * All groups with live member counts and a flag telling whether the viewer
 * is already a member. One row per group thanks to GROUP BY.
 */
function list_groups(PDO $pdo, int $viewerId): array
{
    $stmt = $pdo->prepare(
        'SELECT g.group_id, g.name, g.description, g.created_by, g.created_at,
                u.username AS creator_username,
                COUNT(gm.user_id) AS member_count,
                MAX(CASE WHEN gm.user_id = :viewer_member THEN 1 ELSE 0 END) AS viewer_is_member
         FROM interest_groups g
         JOIN users u ON u.user_id = g.created_by
         LEFT JOIN group_members gm ON gm.group_id = g.group_id
         GROUP BY g.group_id, g.name, g.description, g.created_by, g.created_at, u.username
         ORDER BY member_count DESC, g.name ASC'
    );
    $stmt->execute([':viewer_member' => $viewerId]);
    return $stmt->fetchAll();
}

/** Members of a group, admins first, then in join order. */
function fetch_group_members(PDO $pdo, int $groupId): array
{
    $stmt = $pdo->prepare(
        "SELECT gm.user_id, gm.member_role, gm.joined_at,
                u.username, u.bio, u.profile_photo
         FROM group_members gm
         JOIN users u ON u.user_id = gm.user_id
         WHERE gm.group_id = ?
         ORDER BY (gm.member_role = 'Admin') DESC, gm.joined_at ASC, u.username ASC"
    );
    $stmt->execute([$groupId]);
    return $stmt->fetchAll();
}
