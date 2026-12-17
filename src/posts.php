<?php
/**
 * ConnectSphere — posts, feed, comments, reactions, and visibility rules.
 *
 * Visibility is decided in ONE place, can_view_post(), and mirrored by the
 * WHERE clauses of the feed/profile queries:
 *   - group post  (group_id NOT NULL, visibility NULL)  -> group members only
 *   - Public      (group_id NULL, visibility 'Public')   -> any logged-in user
 *   - Friends Only(group_id NULL, visibility 'Friends Only')-> author + Accepted friends
 *
 * Metrics are computed live with aggregate subqueries (GROUP BY + COUNT) and
 * LEFT JOINed to posts, so a post with many comments and many reactions is
 * never multiplied into a comments x reactions row explosion.
 */

declare(strict_types=1);

const REACTION_TYPES = ['Like', 'Love', 'Insightful'];

/** Raw post row with author and (optional) group name. No privacy filtering. */
function get_post_raw(PDO $pdo, int $postId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility,
                p.created_at, p.updated_at,
                u.username, u.profile_photo, g.name AS group_name
         FROM posts p
         JOIN users u ON u.user_id = p.user_id
         LEFT JOIN interest_groups g ON g.group_id = p.group_id
         WHERE p.post_id = ?
         LIMIT 1'
    );
    $stmt->execute([$postId]);
    $post = $stmt->fetch();
    return $post ?: null;
}

/** Central authorization rule for reading, reacting to, or commenting on a post. */
function can_view_post(PDO $pdo, array $post, int $viewerId): bool
{
    if ($post['group_id'] !== null) {
        return is_group_member($pdo, (int) $post['group_id'], $viewerId);
    }
    if ((int) $post['user_id'] === $viewerId) {
        return true;
    }
    if ($post['visibility'] === 'Public') {
        return true;
    }
    if ($post['visibility'] === 'Friends Only') {
        return are_friends($pdo, $viewerId, (int) $post['user_id']);
    }
    return false;
}

/** Link to the privacy-aware image endpoint; the version parameter busts caches after edits. */
function post_image_url(array $post): string
{
    $version = isset($post['updated_at']) ? (string) strtotime($post['updated_at'] . ' UTC') : '0';
    return 'post_image.php?id=' . (int) $post['post_id'] . '&v=' . rawurlencode($version);
}

/**
 * Main newsfeed.
 * Visible non-group posts = all Public posts + own posts + Friends Only posts
 * written by Accepted friends. Group posts live only in their group feed.
 */
function fetch_feed_posts(PDO $pdo, int $viewerId, int $limit, int $offset): array
{
    $sql = "SELECT p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility,
                   p.created_at, p.updated_at,
                   u.username, u.profile_photo,
                   COALESCE(rc.reaction_count, 0)  AS reaction_count,
                   COALESCE(rc.like_count, 0)      AS like_count,
                   COALESCE(rc.love_count, 0)      AS love_count,
                   COALESCE(rc.insightful_count, 0) AS insightful_count,
                   COALESCE(cc.comment_count, 0)   AS comment_count,
                   vr.reaction_type                AS viewer_reaction
            FROM posts p
            JOIN users u ON u.user_id = p.user_id
            LEFT JOIN (
                SELECT post_id,
                       COUNT(*) AS reaction_count,
                       SUM(CASE WHEN reaction_type = 'Like' THEN 1 ELSE 0 END) AS like_count,
                       SUM(CASE WHEN reaction_type = 'Love' THEN 1 ELSE 0 END) AS love_count,
                       SUM(CASE WHEN reaction_type = 'Insightful' THEN 1 ELSE 0 END) AS insightful_count
                FROM reactions
                GROUP BY post_id
            ) rc ON rc.post_id = p.post_id
            LEFT JOIN (
                SELECT post_id, COUNT(*) AS comment_count
                FROM comments
                GROUP BY post_id
            ) cc ON cc.post_id = p.post_id
            LEFT JOIN reactions vr
              ON vr.post_id = p.post_id AND vr.user_id = :viewer_reaction
            LEFT JOIN friendships f
              ON f.status = 'Accepted'
             AND f.user_low_id  = LEAST(p.user_id, :viewer_low)
             AND f.user_high_id = GREATEST(p.user_id, :viewer_high)
            WHERE p.group_id IS NULL
              AND (
                    p.visibility = 'Public'
                 OR p.user_id = :viewer_own
                 OR (p.visibility = 'Friends Only' AND f.user_low_id IS NOT NULL)
              )
            ORDER BY p.created_at DESC, p.post_id DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':viewer_reaction', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':viewer_low', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':viewer_high', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':viewer_own', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Total number of posts visible in the viewer's newsfeed (for pagination). */
function count_feed_posts(PDO $pdo, int $viewerId): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM posts p
         LEFT JOIN friendships f
           ON f.status = 'Accepted'
          AND f.user_low_id  = LEAST(p.user_id, ?)
          AND f.user_high_id = GREATEST(p.user_id, ?)
         WHERE p.group_id IS NULL
           AND (
                 p.visibility = 'Public'
              OR p.user_id = ?
              OR (p.visibility = 'Friends Only' AND f.user_low_id IS NOT NULL)
           )"
    );
    $stmt->execute([$viewerId, $viewerId, $viewerId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Posts shown on a profile (non-group only).
 *   - owner viewing own profile: every non-group post they wrote
 *   - Accepted friend:          Public + Friends Only
 *   - anyone else:              Public only
 */
function fetch_profile_posts(PDO $pdo, int $viewerId, int $ownerId, bool $viewerIsFriend): array
{
    $sql = "SELECT p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility,
                   p.created_at, p.updated_at,
                   u.username, u.profile_photo,
                   COALESCE(rc.reaction_count, 0)  AS reaction_count,
                   COALESCE(rc.like_count, 0)      AS like_count,
                   COALESCE(rc.love_count, 0)      AS love_count,
                   COALESCE(rc.insightful_count, 0) AS insightful_count,
                   COALESCE(cc.comment_count, 0)   AS comment_count,
                   vr.reaction_type                AS viewer_reaction
            FROM posts p
            JOIN users u ON u.user_id = p.user_id
            LEFT JOIN (
                SELECT post_id,
                       COUNT(*) AS reaction_count,
                       SUM(CASE WHEN reaction_type = 'Like' THEN 1 ELSE 0 END) AS like_count,
                       SUM(CASE WHEN reaction_type = 'Love' THEN 1 ELSE 0 END) AS love_count,
                       SUM(CASE WHEN reaction_type = 'Insightful' THEN 1 ELSE 0 END) AS insightful_count
                FROM reactions
                GROUP BY post_id
            ) rc ON rc.post_id = p.post_id
            LEFT JOIN (
                SELECT post_id, COUNT(*) AS comment_count
                FROM comments
                GROUP BY post_id
            ) cc ON cc.post_id = p.post_id
            LEFT JOIN reactions vr
              ON vr.post_id = p.post_id AND vr.user_id = :viewer_reaction
            WHERE p.user_id = :owner_id
              AND p.group_id IS NULL
              AND (
                    p.visibility = 'Public'
                 OR p.user_id = :viewer_own
                 OR :viewer_is_friend = 1
              )
            ORDER BY p.created_at DESC, p.post_id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':viewer_reaction', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':owner_id', $ownerId, PDO::PARAM_INT);
    $stmt->bindValue(':viewer_own', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':viewer_is_friend', $viewerIsFriend ? 1 : 0, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Count of non-group posts on a profile that the viewer is allowed to see. */
function count_profile_posts(PDO $pdo, int $viewerId, int $ownerId, bool $viewerIsFriend): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM posts p
         WHERE p.user_id = ?
           AND p.group_id IS NULL
           AND (p.visibility = 'Public' OR p.user_id = ? OR ? = 1)"
    );
    $stmt->execute([$ownerId, $viewerId, $viewerIsFriend ? 1 : 0]);
    return (int) $stmt->fetchColumn();
}

/** Group feed. Caller MUST verify group membership before calling. */
function fetch_group_posts(PDO $pdo, int $viewerId, int $groupId): array
{
    $sql = "SELECT p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility,
                   p.created_at, p.updated_at,
                   u.username, u.profile_photo,
                   COALESCE(rc.reaction_count, 0)  AS reaction_count,
                   COALESCE(rc.like_count, 0)      AS like_count,
                   COALESCE(rc.love_count, 0)      AS love_count,
                   COALESCE(rc.insightful_count, 0) AS insightful_count,
                   COALESCE(cc.comment_count, 0)   AS comment_count,
                   vr.reaction_type                AS viewer_reaction
            FROM posts p
            JOIN users u ON u.user_id = p.user_id
            LEFT JOIN (
                SELECT post_id,
                       COUNT(*) AS reaction_count,
                       SUM(CASE WHEN reaction_type = 'Like' THEN 1 ELSE 0 END) AS like_count,
                       SUM(CASE WHEN reaction_type = 'Love' THEN 1 ELSE 0 END) AS love_count,
                       SUM(CASE WHEN reaction_type = 'Insightful' THEN 1 ELSE 0 END) AS insightful_count
                FROM reactions
                GROUP BY post_id
            ) rc ON rc.post_id = p.post_id
            LEFT JOIN (
                SELECT post_id, COUNT(*) AS comment_count
                FROM comments
                GROUP BY post_id
            ) cc ON cc.post_id = p.post_id
            LEFT JOIN reactions vr
              ON vr.post_id = p.post_id AND vr.user_id = :viewer_reaction
            WHERE p.group_id = :group_id
            ORDER BY p.created_at DESC, p.post_id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':viewer_reaction', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':group_id', $groupId, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** One post with live metrics, author, group name, and the viewer's active reaction. */
function fetch_post_with_metrics(PDO $pdo, int $postId, int $viewerId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility,
                p.created_at, p.updated_at,
                u.username, u.profile_photo, g.name AS group_name,
                COALESCE(rc.reaction_count, 0)  AS reaction_count,
                COALESCE(rc.like_count, 0)      AS like_count,
                COALESCE(rc.love_count, 0)      AS love_count,
                COALESCE(rc.insightful_count, 0) AS insightful_count,
                COALESCE(cc.comment_count, 0)   AS comment_count,
                vr.reaction_type                AS viewer_reaction
         FROM posts p
         JOIN users u ON u.user_id = p.user_id
         LEFT JOIN interest_groups g ON g.group_id = p.group_id
         LEFT JOIN (
             SELECT post_id,
                    COUNT(*) AS reaction_count,
                    SUM(CASE WHEN reaction_type = 'Like' THEN 1 ELSE 0 END) AS like_count,
                    SUM(CASE WHEN reaction_type = 'Love' THEN 1 ELSE 0 END) AS love_count,
                    SUM(CASE WHEN reaction_type = 'Insightful' THEN 1 ELSE 0 END) AS insightful_count
             FROM reactions
             GROUP BY post_id
         ) rc ON rc.post_id = p.post_id
         LEFT JOIN (
             SELECT post_id, COUNT(*) AS comment_count
             FROM comments
             GROUP BY post_id
         ) cc ON cc.post_id = p.post_id
         LEFT JOIN reactions vr
           ON vr.post_id = p.post_id AND vr.user_id = :viewer_reaction
         WHERE p.post_id = :post_id"
    );
    $stmt->bindValue(':viewer_reaction', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':post_id', $postId, PDO::PARAM_INT);
    $stmt->execute();
    $post = $stmt->fetch();
    return $post ?: null;
}

/** Comments for a post, oldest first. */
function fetch_comments(PDO $pdo, int $postId): array
{
    $stmt = $pdo->prepare(
        'SELECT c.comment_id, c.post_id, c.user_id, c.content, c.created_at,
                u.username, u.profile_photo
         FROM comments c
         JOIN users u ON u.user_id = c.user_id
         WHERE c.post_id = ?
         ORDER BY c.created_at ASC, c.comment_id ASC'
    );
    $stmt->execute([$postId]);
    return $stmt->fetchAll();
}

/**
 * Toggle a reaction atomically.
 *   no row yet            -> INSERT the chosen type           ("added")
 *   same type already set -> DELETE the row                   ("removed")
 *   different type        -> UPDATE to the new type           ("changed")
 *
 * SELECT ... FOR UPDATE serializes two simultaneous clicks from the same user,
 * and PRIMARY KEY (user_id, post_id) makes a second active reaction impossible.
 */
function toggle_reaction(PDO $pdo, int $userId, int $postId, string $type): string
{
    if (!in_array($type, REACTION_TYPES, true)) {
        throw new InvalidArgumentException('Unsupported reaction type.');
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT reaction_type FROM reactions WHERE user_id = ? AND post_id = ? FOR UPDATE'
        );
        $stmt->execute([$userId, $postId]);
        $existing = $stmt->fetchColumn();

        if ($existing === false) {
            $stmt = $pdo->prepare(
                'INSERT INTO reactions (user_id, post_id, reaction_type) VALUES (?, ?, ?)'
            );
            $stmt->execute([$userId, $postId, $type]);
            $outcome = 'added';
        } elseif ($existing === $type) {
            $stmt = $pdo->prepare('DELETE FROM reactions WHERE user_id = ? AND post_id = ?');
            $stmt->execute([$userId, $postId]);
            $outcome = 'removed';
        } else {
            $stmt = $pdo->prepare(
                'UPDATE reactions SET reaction_type = ?, created_at = NOW() WHERE user_id = ? AND post_id = ?'
            );
            $stmt->execute([$type, $userId, $postId]);
            $outcome = 'changed';
        }

        $pdo->commit();
        return $outcome;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
