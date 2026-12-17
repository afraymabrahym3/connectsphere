-- ============================================================================
-- ConnectSphere — Introduction to Database Systems Bonus Project
-- Complete DDL + realistic seed data for MySQL 8.0+ / MariaDB 10.4+
--
-- How to run (XAMPP):
--   phpMyAdmin  -> Import -> choose this file -> Go
--   or CLI      -> mysql -u root -p --default-character-set=utf8mb4 < connectsphere.sql
--
-- WARNING: Re-importing this script drops and recreates the ConnectSphere
-- tables. All demo data is restored; uploaded files on disk are not removed.
--
-- Design notes (full justification in docs/schema_3nf.md):
--   * 7 relations, all in 3NF (and BCNF).
--   * Friendships are stored ONCE per unordered pair: user_low_id < user_high_id.
--     requester_id records who sent the request; the addressee is the other user.
--   * Reactions use PRIMARY KEY (user_id, post_id) => at most one reaction per
--     user per post.
--   * posts.group_id decides group scoping. A group post has visibility = NULL
--     (audience is the group); a non-group post has visibility 'Public' or
--     'Friends Only'. A CHECK constraint enforces this coupling.
--   * ON DELETE CASCADE removes dependent content; ON DELETE RESTRICT protects
--     a user who still owns (created) interest groups.
--   * All timestamps are stored in UTC. DATETIME avoids TIMESTAMP's 2038 limit.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS connectsphere
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE connectsphere;

SET NAMES utf8mb4;
SET time_zone = '+00:00';
-- Run this import in strict mode even on XAMPP builds whose default sql_mode
-- is non-strict, so invalid ENUM/length values fail loudly instead of warning.
SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'STRICT_TRANS_TABLES', 'ERROR_FOR_DIVISION_BY_ZERO', 'NO_ENGINE_SUBSTITUTION');

-- Drop child tables before parents so the script can be re-imported cleanly.
DROP TABLE IF EXISTS reactions;
DROP TABLE IF EXISTS comments;
DROP TABLE IF EXISTS posts;
DROP TABLE IF EXISTS group_members;
DROP TABLE IF EXISTS interest_groups;
DROP TABLE IF EXISTS friendships;
DROP TABLE IF EXISTS users;

-- ----------------------------------------------------------------------------
-- 1. users
-- ----------------------------------------------------------------------------
CREATE TABLE users (
  user_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(30)  NOT NULL,
  email         VARCHAR(255) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  bio           VARCHAR(500) NULL DEFAULT NULL,
  profile_photo VARCHAR(255) NULL DEFAULT NULL,
  join_date     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  CONSTRAINT chk_users_username_length CHECK (CHAR_LENGTH(TRIM(username)) >= 3),
  CONSTRAINT chk_users_email_shape     CHECK (email LIKE '%_@_%._%')
) ENGINE = InnoDB
  DEFAULT CHARACTER SET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. friendships  (recursive M:N on users, one row per unordered pair)
-- ----------------------------------------------------------------------------
CREATE TABLE friendships (
  user_low_id   INT UNSIGNED NOT NULL,
  user_high_id  INT UNSIGNED NOT NULL,
  requester_id  INT UNSIGNED NOT NULL,
  status        ENUM('Pending', 'Accepted', 'Declined') NOT NULL DEFAULT 'Pending',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  responded_at  DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (user_low_id, user_high_id),
  KEY idx_friendships_high (user_high_id, user_low_id),
  KEY idx_friendships_requester (requester_id),
  KEY idx_friendships_status (status),
  CONSTRAINT fk_friendships_low
    FOREIGN KEY (user_low_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_friendships_high
    FOREIGN KEY (user_high_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_friendships_requester
    FOREIGN KEY (requester_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT chk_friendships_canonical_order
    CHECK (user_low_id < user_high_id),
  CONSTRAINT chk_friendships_requester_is_participant
    CHECK (requester_id = user_low_id OR requester_id = user_high_id),
  CONSTRAINT chk_friendships_response_consistency
    CHECK (
      (status = 'Pending' AND responded_at IS NULL)
      OR (status IN ('Accepted', 'Declined') AND responded_at IS NOT NULL)
    )
) ENGINE = InnoDB
  DEFAULT CHARACTER SET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. interest_groups  ("groups" is a reserved word in MySQL 8, so we prefix it)
-- ----------------------------------------------------------------------------
CREATE TABLE interest_groups (
  group_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(80)  NOT NULL,
  description VARCHAR(500) NULL DEFAULT NULL,
  created_by  INT UNSIGNED NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (group_id),
  UNIQUE KEY uq_groups_name (name),
  KEY idx_groups_created_by (created_by),
  CONSTRAINT fk_groups_creator
    FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE RESTRICT,
  CONSTRAINT chk_groups_name_length CHECK (CHAR_LENGTH(TRIM(name)) >= 3)
) ENGINE = InnoDB
  DEFAULT CHARACTER SET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. group_members  (M:N associative table with role and joined_at)
-- ----------------------------------------------------------------------------
CREATE TABLE group_members (
  group_id    INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  member_role ENUM('Admin', 'Member') NOT NULL DEFAULT 'Member',
  joined_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (group_id, user_id),
  KEY idx_group_members_user (user_id),
  KEY idx_group_members_role (group_id, member_role),
  CONSTRAINT fk_group_members_group
    FOREIGN KEY (group_id) REFERENCES interest_groups (group_id) ON DELETE CASCADE,
  CONSTRAINT fk_group_members_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARACTER SET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. posts  (1:N with users; optional 1:N with interest_groups)
-- ----------------------------------------------------------------------------
CREATE TABLE posts (
  post_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  group_id    INT UNSIGNED NULL DEFAULT NULL,
  content     TEXT NOT NULL,
  image_path  VARCHAR(255) NULL DEFAULT NULL,
  visibility  ENUM('Public', 'Friends Only') NULL DEFAULT 'Public',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id),
  KEY idx_posts_user_created (user_id, created_at),
  KEY idx_posts_group_created (group_id, created_at),
  KEY idx_posts_feed (group_id, visibility, created_at),
  CONSTRAINT fk_posts_author
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_posts_group
    FOREIGN KEY (group_id) REFERENCES interest_groups (group_id) ON DELETE CASCADE,
  -- Newlines/tabs are turned into spaces before TRIM so a post cannot consist
  -- only of invisible whitespace (TRIM on its own removes spaces only).
  CONSTRAINT chk_posts_content_length
    CHECK (CHAR_LENGTH(TRIM(REPLACE(REPLACE(REPLACE(content, '\r', ' '), '\n', ' '), '\t', ' '))) BETWEEN 1 AND 5000),
  CONSTRAINT chk_posts_audience_scope
    CHECK (
      (group_id IS NULL AND visibility IS NOT NULL)
      OR (group_id IS NOT NULL AND visibility IS NULL)
    )
) ENGINE = InnoDB
  DEFAULT CHARACTER SET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. comments  (weak/associative entity between users and posts)
-- ----------------------------------------------------------------------------
CREATE TABLE comments (
  comment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id    INT UNSIGNED NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  content    TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (comment_id),
  KEY idx_comments_post_created (post_id, created_at),
  KEY idx_comments_user (user_id),
  CONSTRAINT fk_comments_post
    FOREIGN KEY (post_id) REFERENCES posts (post_id) ON DELETE CASCADE,
  CONSTRAINT fk_comments_author
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT chk_comments_content_length
    CHECK (CHAR_LENGTH(TRIM(REPLACE(REPLACE(REPLACE(content, '\r', ' '), '\n', ' '), '\t', ' '))) BETWEEN 1 AND 1000)
) ENGINE = InnoDB
  DEFAULT CHARACTER SET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. reactions  (M:N between users and posts; composite PK = one per pair)
-- ----------------------------------------------------------------------------
CREATE TABLE reactions (
  user_id       INT UNSIGNED NOT NULL,
  post_id       INT UNSIGNED NOT NULL,
  reaction_type ENUM('Like', 'Love', 'Insightful') NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, post_id),
  KEY idx_reactions_post_type (post_id, reaction_type),
  CONSTRAINT fk_reactions_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_reactions_post
    FOREIGN KEY (post_id) REFERENCES posts (post_id) ON DELETE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARACTER SET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA
-- Demo password for every account below: Password123!
-- (bcrypt hash produced with PHP password_hash('Password123!', PASSWORD_DEFAULT))
-- ============================================================================
START TRANSACTION;

INSERT INTO users (user_id, username, email, password_hash, bio, profile_photo, join_date) VALUES
(1, 'alex_morgan',   'alex@connectsphere.test',   '$2y$10$IVCqAUkMMh09WO94tCgWm.YZZekg511poLhT2GdBhp6Q8ZTxQX48.', 'CS senior, coffee-powered, building things for campus.',              NULL, DATE_SUB(NOW(), INTERVAL 400 DAY)),
(2, 'priya_sharma',  'priya@connectsphere.test',  '$2y$10$IVCqAUkMMh09WO94tCgWm.YZZekg511poLhT2GdBhp6Q8ZTxQX48.', 'Design club organizer. Sketches, sunsets, and strong chai.',            NULL, DATE_SUB(NOW(), INTERVAL 380 DAY)),
(3, 'marcus_chen',   'marcus@connectsphere.test', '$2y$10$IVCqAUkMMh09WO94tCgWm.YZZekg511poLhT2GdBhp6Q8ZTxQX48.', 'Photography enthusiast chasing golden hour.',                         NULL, DATE_SUB(NOW(), INTERVAL 350 DAY)),
(4, 'sofia_ramirez', 'sofia@connectsphere.test',  '$2y$10$IVCqAUkMMh09WO94tCgWm.YZZekg511poLhT2GdBhp6Q8ZTxQX48.', 'Study-group regular · library corner-table specialist.',              NULL, DATE_SUB(NOW(), INTERVAL 300 DAY)),
(5, 'david_okafor',  'david@connectsphere.test',  '$2y$10$IVCqAUkMMh09WO94tCgWm.YZZekg511poLhT2GdBhp6Q8ZTxQX48.', 'Intramural football and weekend hikes.',                             NULL, DATE_SUB(NOW(), INTERVAL 280 DAY)),
(6, 'hana_sato',     'hana@connectsphere.test',   '$2y$10$IVCqAUkMMh09WO94tCgWm.YZZekg511poLhT2GdBhp6Q8ZTxQX48.', 'Book club, baking experiments, and campus gardens.',                  NULL, DATE_SUB(NOW(), INTERVAL 250 DAY)),
(7, 'liam_patel',    'liam@connectsphere.test',   '$2y$10$IVCqAUkMMh09WO94tCgWm.YZZekg511poLhT2GdBhp6Q8ZTxQX48.', 'Aspiring entrepreneur · chess and coffee.',                          NULL, DATE_SUB(NOW(), INTERVAL 180 DAY)),
(8, 'emma_wilson',   'emma@connectsphere.test',   '$2y$10$IVCqAUkMMh09WO94tCgWm.YZZekg511poLhT2GdBhp6Q8ZTxQX48.', 'Exchange student exploring the city one café at a time.',             NULL, DATE_SUB(NOW(), INTERVAL 60 DAY));

-- Friendships: canonical pair (low, high), requester_id is one of the two.
INSERT INTO friendships (user_low_id, user_high_id, requester_id, status, created_at, responded_at) VALUES
(1, 2, 1, 'Accepted', DATE_SUB(NOW(), INTERVAL 200 DAY), DATE_SUB(NOW(), INTERVAL 199 DAY)),
(1, 3, 3, 'Accepted', DATE_SUB(NOW(), INTERVAL 180 DAY), DATE_SUB(NOW(), INTERVAL 179 DAY)),
(1, 4, 1, 'Accepted', DATE_SUB(NOW(), INTERVAL 160 DAY), DATE_SUB(NOW(), INTERVAL 159 DAY)),
(1, 5, 5, 'Pending',  DATE_SUB(NOW(), INTERVAL 14 HOUR), NULL),
(1, 8, 8, 'Pending',  DATE_SUB(NOW(), INTERVAL 20 HOUR), NULL),
(2, 4, 4, 'Accepted', DATE_SUB(NOW(), INTERVAL 140 DAY), DATE_SUB(NOW(), INTERVAL 139 DAY)),
(2, 6, 2, 'Accepted', DATE_SUB(NOW(), INTERVAL 120 DAY), DATE_SUB(NOW(), INTERVAL 119 DAY)),
(2, 7, 7, 'Declined', DATE_SUB(NOW(), INTERVAL 10 DAY),  DATE_SUB(NOW(), INTERVAL 9 DAY)),
(3, 5, 5, 'Accepted', DATE_SUB(NOW(), INTERVAL 100 DAY), DATE_SUB(NOW(), INTERVAL 99 DAY)),
(3, 6, 3, 'Accepted', DATE_SUB(NOW(), INTERVAL 90 DAY),  DATE_SUB(NOW(), INTERVAL 89 DAY)),
(4, 5, 4, 'Pending',  DATE_SUB(NOW(), INTERVAL 2 DAY),   NULL),
(6, 7, 7, 'Pending',  DATE_SUB(NOW(), INTERVAL 1 DAY),   NULL),
(6, 8, 8, 'Accepted', DATE_SUB(NOW(), INTERVAL 30 DAY),  DATE_SUB(NOW(), INTERVAL 29 DAY));

INSERT INTO interest_groups (group_id, name, description, created_by, created_at) VALUES
(1, 'Campus Photography Club', 'Share shots, routes, and golden-hour tips around campus. Weekly challenges and weekend photo walks.', 3, DATE_SUB(NOW(), INTERVAL 150 DAY)),
(2, 'Web Dev & Databases',     'Study circle for SQL, PHP, and building projects that actually ship. ERD reviews and demo prep welcome.', 1, DATE_SUB(NOW(), INTERVAL 120 DAY)),
(3, 'Campus Garden Collective','Growing herbs, sharing harvests, and swapping plant care tips. No experience needed — just bring gloves.', 6, DATE_SUB(NOW(), INTERVAL 90 DAY)),
(4, 'Study Sprint Society',    'Pomodoro sessions, exam prep, and accountability check-ins in the library.', 4, DATE_SUB(NOW(), INTERVAL 75 DAY)),
(5, 'Intramural Football',     'Pickup matches, team news, and weekend fixtures on the north field.', 5, DATE_SUB(NOW(), INTERVAL 60 DAY));

INSERT INTO group_members (group_id, user_id, member_role, joined_at) VALUES
(1, 1, 'Member', DATE_SUB(NOW(), INTERVAL 140 DAY)),
(1, 2, 'Member', DATE_SUB(NOW(), INTERVAL 138 DAY)),
(1, 3, 'Admin',  DATE_SUB(NOW(), INTERVAL 150 DAY)),
(1, 5, 'Member', DATE_SUB(NOW(), INTERVAL 80 DAY)),
(1, 6, 'Member', DATE_SUB(NOW(), INTERVAL 100 DAY)),
(2, 1, 'Admin',  DATE_SUB(NOW(), INTERVAL 120 DAY)),
(2, 2, 'Member', DATE_SUB(NOW(), INTERVAL 115 DAY)),
(2, 4, 'Member', DATE_SUB(NOW(), INTERVAL 110 DAY)),
(2, 7, 'Member', DATE_SUB(NOW(), INTERVAL 40 DAY)),
(2, 8, 'Member', DATE_SUB(NOW(), INTERVAL 20 DAY)),
(3, 2, 'Member', DATE_SUB(NOW(), INTERVAL 85 DAY)),
(3, 4, 'Member', DATE_SUB(NOW(), INTERVAL 70 DAY)),
(3, 6, 'Admin',  DATE_SUB(NOW(), INTERVAL 90 DAY)),
(3, 8, 'Member', DATE_SUB(NOW(), INTERVAL 25 DAY)),
(4, 1, 'Member', DATE_SUB(NOW(), INTERVAL 60 DAY)),
(4, 4, 'Admin',  DATE_SUB(NOW(), INTERVAL 75 DAY)),
(4, 5, 'Member', DATE_SUB(NOW(), INTERVAL 55 DAY)),
(5, 3, 'Member', DATE_SUB(NOW(), INTERVAL 45 DAY)),
(5, 5, 'Admin',  DATE_SUB(NOW(), INTERVAL 60 DAY));

-- Non-group posts: visibility is 'Public' or 'Friends Only'.
-- Group posts: group_id is set and visibility is NULL (members-only by scope).
INSERT INTO posts (post_id, user_id, group_id, content, image_path, visibility, created_at, updated_at) VALUES
(1, 1, NULL, 'Kickoff week at campus! The leaves are turning, the coffee line is long, and the new semester finally feels real. What are you most excited to learn this term?', 'uploads/seed/campus-autumn.jpg', 'Public', DATE_SUB(NOW(), INTERVAL 122 HOUR), DATE_SUB(NOW(), INTERVAL 122 HOUR)),
(2, 2, NULL, 'Golden hour on the east lawn never misses. Took a short walk after studio and came back with a full camera roll and a calmer head.', 'uploads/seed/golden-hour.jpg', 'Public', DATE_SUB(NOW(), INTERVAL 100 HOUR), DATE_SUB(NOW(), INTERVAL 100 HOUR)),
(3, 3, NULL, 'Spent the morning testing a new 35mm preset on my desk setup. I think I finally found a warm look I like — next up: portraits at the photo walk.', 'uploads/seed/coffee-study.jpg', 'Friends Only', DATE_SUB(NOW(), INTERVAL 78 HOUR), DATE_SUB(NOW(), INTERVAL 78 HOUR)),
(4, 1, NULL, 'Study group check-in: we have the library room booked for Thursday at 6. Bring your ERD drafts and your toughest normalization questions.', NULL, 'Friends Only', DATE_SUB(NOW(), INTERVAL 56 HOUR), DATE_SUB(NOW(), INTERVAL 56 HOUR)),
(5, 4, NULL, 'The third floor of the library is open late again this week. I claimed the corner table by the window for a marathon revision session — come say hi if you need a study buddy.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 50 HOUR), DATE_SUB(NOW(), INTERVAL 50 HOUR)),
(6, 6, NULL, 'First proper basil harvest from the community garden! We are making pesto on Friday afternoon and anyone who wants to lend a hand (or taste-test) is welcome.', 'uploads/seed/community-garden.jpg', 'Public', DATE_SUB(NOW(), INTERVAL 44 HOUR), DATE_SUB(NOW(), INTERVAL 44 HOUR)),
(7, 5, NULL, 'Saturday pickup football is ON. 9am at the north field, all skill levels welcome. We need two more people to make even teams — comment if you are in.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 22 HOUR), DATE_SUB(NOW(), INTERVAL 22 HOUR)),
(8, 2, NULL, 'Behind-the-scenes from tonight’s design club crit. So proud of everyone who presented their first poster drafts. Special thanks to Alex for the last-minute print run!', NULL, 'Friends Only', DATE_SUB(NOW(), INTERVAL 20 HOUR), DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(9, 1, NULL, 'Tiny reminder for anyone shipping a project this week: write down the rules first, draw the relationships second, and let the database enforce what matters. It saves hours of debugging later.', 'uploads/seed/study-desk.jpg', 'Public', DATE_SUB(NOW(), INTERVAL 18 HOUR), DATE_SUB(NOW(), INTERVAL 18 HOUR)),
(10, 3, NULL, 'Night market walk with the photography club. The dumpling stand alone was worth the trip. Gallery from the evening coming soon.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 10 HOUR), DATE_SUB(NOW(), INTERVAL 10 HOUR)),
(11, 7, NULL, 'Looking for two teammates for a weekend pitch: a campus lost-and-found app with photo posts and claim verification. I will handle the pitch — who is in for design and backend?', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 8 HOUR), DATE_SUB(NOW(), INTERVAL 8 HOUR)),
(12, 8, NULL, 'One month in and I finally know which bus gets me to campus without a detour. Small wins! Also looking for a good weekend brunch spot — drop your favorites.', NULL, 'Friends Only', DATE_SUB(NOW(), INTERVAL 6 HOUR), DATE_SUB(NOW(), INTERVAL 6 HOUR)),
(13, 6, NULL, 'Book club pick for December is “The Overstory”. It is long, but the first fifty pages already have me looking at trees differently. Who is reading along?', NULL, 'Friends Only', DATE_SUB(NOW(), INTERVAL 3 HOUR), DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(14, 4, NULL, 'Poll for the study sprint playlist: lo-fi beats, movie scores, or complete silence? I am firmly in the movie-scores camp — my vote is anything that sounds like a heist.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 90 MINUTE), DATE_SUB(NOW(), INTERVAL 90 MINUTE)),
(15, 1, NULL, 'Just finished the ConnectSphere database schema: 7 tables, canonical friend pairs, and one reaction per person per post. Importing the seed data now and hoping the feed query behaves.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 25 MINUTE), DATE_SUB(NOW(), INTERVAL 25 MINUTE)),
(16, 3, 1, 'This week’s challenge is leading lines. Post your best shot in the comments — paths, staircases, window frames, anything that pulls the eye through the frame.', 'uploads/seed/golden-hour.jpg', NULL, DATE_SUB(NOW(), INTERVAL 52 HOUR), DATE_SUB(NOW(), INTERVAL 52 HOUR)),
(17, 2, 1, 'Scouting a route along the river for Saturday’s photo walk. Easy pace, about two hours, and the light should hit the bridge right around 5pm. Who is coming?', NULL, NULL, DATE_SUB(NOW(), INTERVAL 26 HOUR), DATE_SUB(NOW(), INTERVAL 26 HOUR)),
(18, 1, 2, 'ERD review checklist for Thursday: (1) every relationship has cardinality, (2) no hidden many-to-many left unmapped, (3) every FK has a deliberate ON DELETE rule. Add yours below.', 'uploads/seed/study-desk.jpg', NULL, DATE_SUB(NOW(), INTERVAL 29 HOUR), DATE_SUB(NOW(), INTERVAL 29 HOUR)),
(19, 7, 2, 'Sharing a short PDO cheat sheet I made for the group: use prepared statements every time, set ERRMODE_EXCEPTION, and turn off emulated prepares. Happy to walk through transactions after the demo.', NULL, NULL, DATE_SUB(NOW(), INTERVAL 5 HOUR), DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(20, 6, 3, 'Watering rota for the week is up on the shed door. Thank you to everyone who signed up for the early shifts — the tomatoes are thriving.', 'uploads/seed/community-garden.jpg', NULL, DATE_SUB(NOW(), INTERVAL 24 HOUR), DATE_SUB(NOW(), INTERVAL 24 HOUR)),
(21, 4, 4, 'Finals sprint schedule: 45 minutes focused, 10 minutes off, three rounds per session. Thursday’s session starts at 6pm in the library. Reply with your target for the night.', NULL, NULL, DATE_SUB(NOW(), INTERVAL 6 HOUR), DATE_SUB(NOW(), INTERVAL 6 HOUR)),
(22, 5, 5, 'Sunday’s match has moved to 4pm on the north field. Bring water and both shirt colors — we will sort teams on the sideline.', NULL, NULL, DATE_SUB(NOW(), INTERVAL 12 HOUR), DATE_SUB(NOW(), INTERVAL 12 HOUR));

-- Comments. Every commenter is allowed to view the target post:
-- Public -> anyone; Friends Only -> accepted friend or author; Group -> group member.
INSERT INTO comments (post_id, user_id, content, created_at) VALUES
(1, 2, 'Welcome back! I am most excited about the database unit — obviously.', DATE_SUB(NOW(), INTERVAL 116 HOUR)),
(1, 6, 'The community garden has a new bed this term. Come by on Friday!', DATE_SUB(NOW(), INTERVAL 108 HOUR)),
(1, 5, 'Intramural football starts Saturday. You should come out!', DATE_SUB(NOW(), INTERVAL 98 HOUR)),
(1, 4, 'Same here — save me a seat in the library?', DATE_SUB(NOW(), INTERVAL 92 HOUR)),

(2, 1, 'That sky is unreal. Which lens did you use?', DATE_SUB(NOW(), INTERVAL 96 HOUR)),
(2, 6, 'Adding this spot to my evening walk list.', DATE_SUB(NOW(), INTERVAL 90 HOUR)),
(2, 3, 'Try it at 35mm next time — the lawn light is perfect for it.', DATE_SUB(NOW(), INTERVAL 82 HOUR)),

(3, 1, 'Warm and moody — this preset suits your desk shots.', DATE_SUB(NOW(), INTERVAL 74 HOUR)),
(3, 6, 'The little plant in the corner ties it all together.', DATE_SUB(NOW(), INTERVAL 68 HOUR)),

(4, 2, 'I will bring my ERD draft — the friendship table is giving me trouble.', DATE_SUB(NOW(), INTERVAL 54 HOUR)),
(4, 4, 'Count me in. I will bring snacks and extra markers.', DATE_SUB(NOW(), INTERVAL 51 HOUR)),
(4, 3, 'I can walk through the recursive relationship with everyone.', DATE_SUB(NOW(), INTERVAL 46 HOUR)),

(5, 2, 'The corner table by the window is the best one in the building.', DATE_SUB(NOW(), INTERVAL 48 HOUR)),
(5, 1, 'Might take you up on that after my afternoon lecture.', DATE_SUB(NOW(), INTERVAL 42 HOUR)),

(6, 2, 'I can help with taste-testing. Quality assurance is a serious job.', DATE_SUB(NOW(), INTERVAL 42 HOUR)),
(6, 8, 'This sounds lovely — is it open to complete beginners?', DATE_SUB(NOW(), INTERVAL 36 HOUR)),
(6, 4, 'Bringing a jar for leftovers!', DATE_SUB(NOW(), INTERVAL 30 HOUR)),

(7, 3, 'I am in. I will bring the cones and a pump.', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(7, 7, 'Count me in too — have not played since high school.', DATE_SUB(NOW(), INTERVAL 18 HOUR)),

(8, 1, 'The prints looked great — glad the late run worked out!', DATE_SUB(NOW(), INTERVAL 18 HOUR)),
(8, 6, 'So sorry I missed it! Save me a seat at the next crit.', DATE_SUB(NOW(), INTERVAL 16 HOUR)),

(9, 6, 'Necessary reminder. Rules first, tables second — writing that on a sticky note.', DATE_SUB(NOW(), INTERVAL 16 HOUR)),
(9, 7, 'This is exactly what I needed before Thursday’s demo.', DATE_SUB(NOW(), INTERVAL 14 HOUR)),

(10, 2, 'The dumpling stand is elite. Save me a spot on the next walk!', DATE_SUB(NOW(), INTERVAL 9 HOUR)),

(11, 1, 'I can help with the backend and data model. Sending you a message.', DATE_SUB(NOW(), INTERVAL 7 HOUR)),

(12, 6, 'Welcome to the neighborhood! Saturday farmers market is the answer.', DATE_SUB(NOW(), INTERVAL 5 HOUR)),

(13, 2, 'I am in — I have been meaning to read it for ages.', DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(13, 8, 'Ordered a copy. Is there a meeting date yet?', DATE_SUB(NOW(), INTERVAL 1 HOUR)),

(14, 6, 'Movie scores, no question. Something with strings.', DATE_SUB(NOW(), INTERVAL 60 MINUTE)),
(14, 1, 'Silence is underrated, but I will allow it.', DATE_SUB(NOW(), INTERVAL 30 MINUTE)),

(16, 1, 'Tried this on the stairwell by the library — the railing makes a great diagonal.', DATE_SUB(NOW(), INTERVAL 48 HOUR)),
(16, 2, 'Love that idea. I will look for leading lines on the river walk.', DATE_SUB(NOW(), INTERVAL 44 HOUR)),
(16, 6, 'The garden fence has repeating posts that might work.', DATE_SUB(NOW(), INTERVAL 36 HOUR)),

(17, 6, 'I am in! Is the pace beginner-friendly?', DATE_SUB(NOW(), INTERVAL 22 HOUR)),
(17, 1, 'Count me in — I will bring my camera and an extra lens.', DATE_SUB(NOW(), INTERVAL 20 HOUR)),

(18, 4, 'Add: every many-to-many needs its own associative table. No shortcuts.', DATE_SUB(NOW(), INTERVAL 26 HOUR)),
(18, 7, 'Also check that cascades do not delete more than you expect.', DATE_SUB(NOW(), INTERVAL 24 HOUR)),
(18, 2, 'Mine: write down the privacy rule in plain English before writing the SQL.', DATE_SUB(NOW(), INTERVAL 22 HOUR)),

(19, 1, 'This is great — the transaction section will be handy for the group demo.', DATE_SUB(NOW(), INTERVAL 4 HOUR)),
(19, 4, 'Saving this. The note about emulated prepares is a good reminder.', DATE_SUB(NOW(), INTERVAL 3 HOUR)),

(20, 2, 'I will take Wednesday morning — I am usually on campus by eight.', DATE_SUB(NOW(), INTERVAL 22 HOUR)),
(20, 8, 'I can do Friday afternoon if the slot is still open.', DATE_SUB(NOW(), INTERVAL 18 HOUR)),
(20, 4, 'Thank you for organizing this. The tomatoes look incredible.', DATE_SUB(NOW(), INTERVAL 12 HOUR)),

(21, 1, 'My target is finishing the normalization write-up tonight.', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(21, 5, 'I will be there — aiming to finish two chapters of revision.', DATE_SUB(NOW(), INTERVAL 4 HOUR)),

(22, 3, '4pm works. I will bring my camera for a few team photos.', DATE_SUB(NOW(), INTERVAL 11 HOUR));

-- Reactions. Each row respects post visibility and the composite PK
-- (user_id, post_id) guarantees one reaction per user per post.
INSERT INTO reactions (user_id, post_id, reaction_type, created_at) VALUES
-- Post 1 (Public)
(2, 1, 'Like', DATE_SUB(NOW(), INTERVAL 120 HOUR)),
(3, 1, 'Love', DATE_SUB(NOW(), INTERVAL 118 HOUR)),
(4, 1, 'Like', DATE_SUB(NOW(), INTERVAL 96 HOUR)),
(5, 1, 'Insightful', DATE_SUB(NOW(), INTERVAL 94 HOUR)),
(6, 1, 'Love', DATE_SUB(NOW(), INTERVAL 110 HOUR)),
(7, 1, 'Like', DATE_SUB(NOW(), INTERVAL 80 HOUR)),
-- Post 2 (Public)
(1, 2, 'Love', DATE_SUB(NOW(), INTERVAL 98 HOUR)),
(3, 2, 'Love', DATE_SUB(NOW(), INTERVAL 86 HOUR)),
(4, 2, 'Like', DATE_SUB(NOW(), INTERVAL 88 HOUR)),
(6, 2, 'Love', DATE_SUB(NOW(), INTERVAL 92 HOUR)),
(8, 2, 'Like', DATE_SUB(NOW(), INTERVAL 60 HOUR)),
-- Post 3 (Friends Only, author 3; friends 1, 5, 6)
(1, 3, 'Like', DATE_SUB(NOW(), INTERVAL 76 HOUR)),
(5, 3, 'Love', DATE_SUB(NOW(), INTERVAL 70 HOUR)),
(6, 3, 'Insightful', DATE_SUB(NOW(), INTERVAL 66 HOUR)),
-- Post 4 (Friends Only, author 1; friends 2, 3, 4)
(2, 4, 'Love', DATE_SUB(NOW(), INTERVAL 54 HOUR)),
(3, 4, 'Like', DATE_SUB(NOW(), INTERVAL 48 HOUR)),
(4, 4, 'Insightful', DATE_SUB(NOW(), INTERVAL 50 HOUR)),
-- Post 5 (Public)
(1, 5, 'Like', DATE_SUB(NOW(), INTERVAL 44 HOUR)),
(2, 5, 'Like', DATE_SUB(NOW(), INTERVAL 49 HOUR)),
(5, 5, 'Insightful', DATE_SUB(NOW(), INTERVAL 40 HOUR)),
(6, 5, 'Like', DATE_SUB(NOW(), INTERVAL 38 HOUR)),
(8, 5, 'Like', DATE_SUB(NOW(), INTERVAL 30 HOUR)),
-- Post 6 (Public)
(1, 6, 'Like', DATE_SUB(NOW(), INTERVAL 40 HOUR)),
(2, 6, 'Love', DATE_SUB(NOW(), INTERVAL 43 HOUR)),
(4, 6, 'Insightful', DATE_SUB(NOW(), INTERVAL 34 HOUR)),
(6, 6, 'Love', DATE_SUB(NOW(), INTERVAL 42 HOUR)),
(8, 6, 'Love', DATE_SUB(NOW(), INTERVAL 35 HOUR)),
-- Post 7 (Public)
(1, 7, 'Like', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(2, 7, 'Insightful', DATE_SUB(NOW(), INTERVAL 18 HOUR)),
(3, 7, 'Like', DATE_SUB(NOW(), INTERVAL 21 HOUR)),
-- Post 8 (Friends Only, author 2; friends 1, 4, 6)
(1, 8, 'Love', DATE_SUB(NOW(), INTERVAL 19 HOUR)),
(4, 8, 'Love', DATE_SUB(NOW(), INTERVAL 17 HOUR)),
(6, 8, 'Insightful', DATE_SUB(NOW(), INTERVAL 15 HOUR)),
-- Post 9 (Public)
(2, 9, 'Insightful', DATE_SUB(NOW(), INTERVAL 16 HOUR)),
(4, 9, 'Like', DATE_SUB(NOW(), INTERVAL 13 HOUR)),
(5, 9, 'Like', DATE_SUB(NOW(), INTERVAL 12 HOUR)),
(6, 9, 'Insightful', DATE_SUB(NOW(), INTERVAL 15 HOUR)),
(7, 9, 'Love', DATE_SUB(NOW(), INTERVAL 14 HOUR)),
-- Post 10 (Public)
(1, 10, 'Like', DATE_SUB(NOW(), INTERVAL 9 HOUR)),
(2, 10, 'Love', DATE_SUB(NOW(), INTERVAL 8 HOUR)),
-- Post 11 (Public)
(1, 11, 'Insightful', DATE_SUB(NOW(), INTERVAL 7 HOUR)),
(4, 11, 'Like', DATE_SUB(NOW(), INTERVAL 6 HOUR)),
-- Post 12 (Friends Only, author 8; friend 6 only)
(6, 12, 'Love', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(8, 12, 'Like', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
-- Post 13 (Friends Only, author 6; friends 2, 3, 8)
(2, 13, 'Love', DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(3, 13, 'Like', DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(8, 13, 'Insightful', DATE_SUB(NOW(), INTERVAL 1 HOUR)),
-- Post 14 (Public)
(1, 14, 'Love', DATE_SUB(NOW(), INTERVAL 40 MINUTE)),
(2, 14, 'Like', DATE_SUB(NOW(), INTERVAL 50 MINUTE)),
(6, 14, 'Like', DATE_SUB(NOW(), INTERVAL 55 MINUTE)),
-- Post 15 (Public)
(2, 15, 'Insightful', DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
-- Post 16 (Group 1)
(1, 16, 'Like', DATE_SUB(NOW(), INTERVAL 46 HOUR)),
(2, 16, 'Love', DATE_SUB(NOW(), INTERVAL 44 HOUR)),
(3, 16, 'Love', DATE_SUB(NOW(), INTERVAL 50 HOUR)),
(5, 16, 'Insightful', DATE_SUB(NOW(), INTERVAL 38 HOUR)),
(6, 16, 'Like', DATE_SUB(NOW(), INTERVAL 34 HOUR)),
-- Post 17 (Group 1)
(1, 17, 'Like', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(2, 17, 'Like', DATE_SUB(NOW(), INTERVAL 24 HOUR)),
(3, 17, 'Love', DATE_SUB(NOW(), INTERVAL 23 HOUR)),
(6, 17, 'Love', DATE_SUB(NOW(), INTERVAL 21 HOUR)),
-- Post 18 (Group 2)
(1, 18, 'Like', DATE_SUB(NOW(), INTERVAL 26 HOUR)),
(2, 18, 'Insightful', DATE_SUB(NOW(), INTERVAL 21 HOUR)),
(4, 18, 'Insightful', DATE_SUB(NOW(), INTERVAL 25 HOUR)),
(7, 18, 'Like', DATE_SUB(NOW(), INTERVAL 23 HOUR)),
(8, 18, 'Love', DATE_SUB(NOW(), INTERVAL 18 HOUR)),
-- Post 19 (Group 2)
(1, 19, 'Love', DATE_SUB(NOW(), INTERVAL 4 HOUR)),
(2, 19, 'Like', DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(4, 19, 'Insightful', DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(7, 19, 'Love', DATE_SUB(NOW(), INTERVAL 3 HOUR)),
-- Post 20 (Group 3)
(2, 20, 'Love', DATE_SUB(NOW(), INTERVAL 21 HOUR)),
(4, 20, 'Insightful', DATE_SUB(NOW(), INTERVAL 11 HOUR)),
(6, 20, 'Like', DATE_SUB(NOW(), INTERVAL 22 HOUR)),
(8, 20, 'Love', DATE_SUB(NOW(), INTERVAL 17 HOUR)),
-- Post 21 (Group 4)
(1, 21, 'Like', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(4, 21, 'Insightful', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(5, 21, 'Like', DATE_SUB(NOW(), INTERVAL 4 HOUR)),
-- Post 22 (Group 5)
(3, 22, 'Like', DATE_SUB(NOW(), INTERVAL 10 HOUR)),
(5, 22, 'Insightful', DATE_SUB(NOW(), INTERVAL 10 HOUR));

COMMIT;

-- ============================================================================
-- Quick sanity checks (optional; run manually after import)
-- ============================================================================
-- SELECT COUNT(*) AS users FROM users;                         -- 8
-- SELECT status, COUNT(*) FROM friendships GROUP BY status;    -- Accepted 8, Pending 4, Declined 1
-- SELECT COUNT(*) AS posts FROM posts;                         -- 22 (15 non-group, 7 group posts)
-- SELECT COUNT(*) AS comments FROM comments;                   -- 46
-- SELECT COUNT(*) AS reactions FROM reactions;                 -- 78
-- SELECT COUNT(*) AS groups_count FROM interest_groups;        -- 5
-- SELECT COUNT(*) AS memberships FROM group_members;           -- 19
