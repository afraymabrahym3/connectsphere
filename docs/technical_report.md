# ConnectSphere — Technical Report

**Course:** Introduction to Database Systems — Bonus Project
**Application:** ConnectSphere, a database-backed campus social network
**Stack:** PHP 8.3 (no framework) · PDO with native prepared statements · MariaDB 10.4 / MySQL 8 compatible · semantic HTML5 + hand-written CSS · progressive-enhancement JavaScript
**Runtime verified:** PHP 8.3.36, MariaDB 10.4.32, Apache 2.4 (XAMPP on Windows)

---

## 1. Executive summary

ConnectSphere implements a complete, defensible social-network feature set on a deliberately
small relational schema:

- **7 relations** in 3NF/BCNF: `users`, `friendships`, `interest_groups`, `group_members`,
  `posts`, `comments`, `reactions`.
- **12 foreign keys**, **9 named CHECK constraints**, **3 named UNIQUE constraints**,
  ENUM domains, and strict SQL mode so invalid data is rejected by the database.
- A **canonical recursive friendship model**: one row per unordered pair, a request lifecycle
  (`Pending` → `Accepted` / `Declined`, declined pairs re-openable), enforced by primary key
  and CHECK constraints.
- **Privacy enforced in SQL and in one authorization function**: Public, Friends Only, and
  group-only posts; images of private posts are streamed through an authorizing endpoint and
  never exposed as direct URLs.
- **Live aggregates** (`COUNT`/`SUM(CASE …)`/`GROUP BY`) computed in pre-aggregated derived
  tables, avoiding both stored-counter drift and join fan-out.
- **Transactions with row locks** (`SELECT … FOR UPDATE`) for reaction toggling, friendship
  transitions, group creation, promotion, and the "last admin cannot leave" rule.
- **Security basics** implemented consistently: bcrypt password hashing, CSRF tokens on every
  state change, session hardening, output escaping, open-redirect protection, strict upload
  validation, and Apache `.htaccess` hardening.
- **Verified end to end**: an automated HTTP + SQL harness ran **607 checks on PHP's built-in
  server and 621 checks under Apache**, with **0 failures** and **no PHP warnings, notices, or
  fatal errors** in any response.

---

## 2. Runtime environment

| Component | Verified version / setting |
|-----------|----------------------------|
| PHP | 8.3.36 (extensions used: PDO, pdo_mysql, fileinfo, mbstring, openssl, session, json) |
| Database | MariaDB 10.4.32 (XAMPP); SQL is compatible with MySQL 8.0+ |
| Web server tested | PHP built-in server (`php -S 127.0.0.1:8000 -t .`) and Apache 2.4 from XAMPP (`http://127.0.0.1/connectsphere/`) |
| Database name | `connectsphere`, `utf8mb4`, `utf8mb4_unicode_ci` |
| Default DB credentials | `127.0.0.1:3306`, user `root`, empty password (overridable with `CONNECTSPHERE_DB_*` environment variables) |
| PHP timezone | `UTC` (`date_default_timezone_set('UTC')` in `src/bootstrap.php`) |
| DB session timezone | `+00:00` (`SET time_zone = '+00:00'` in `config/db.php` and in the import script) |
| SQL mode | Server default on the test machine was non-strict (`NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION`), so the app connection **and** the import script add `STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION` |

**Why strict mode is forced:** under XAMPP's default non-strict MariaDB mode an invalid ENUM
value is silently stored as `''` with a warning. With strict mode enabled, inserting
`'Blocked'` into `friendships.status` or `'Unread'` into `posts.visibility` raises a database
error. The setting is applied per session, so it works regardless of the server's global
configuration and is part of the tested behavior.

**Why UTC everywhere:** every `DATETIME` column stores UTC, the connection sets
`time_zone = '+00:00'`, and all formatting helpers (`src/helpers.php`) parse timestamps as
UTC. The relative "18h ago" labels and the absolute `title` timestamps therefore agree
regardless of the XAMPP machine's local timezone. `DATETIME` is used instead of `TIMESTAMP`
to avoid the 2038 range limit and implicit timezone conversions.

---

## 3. Architecture and file map

ConnectSphere is a classic server-rendered PHP application. Each public `.php` file is a
thin controller: it bootstraps the session/DB, validates input, calls query helpers in
`src/`, and renders a template. There is no framework, no build step, and no JavaScript
dependency for any feature.

### 3.1 Directory layout

```text
D:\Bouns db project\
├── .htaccess                  root Apache hardening (no indexes, dotfiles denied, UTF-8)
├── index.php                  newsfeed + composer + suggestions (8 posts/page)
├── login.php / register.php / logout.php
├── post.php                   post detail, comments, reaction controls
├── create_post.php / edit_post.php / delete_post.php
├── react.php / add_comment.php / delete_comment.php
├── post_image.php             privacy-checked image streaming endpoint
├── profile.php / edit_profile.php
├── friends.php / friend_action.php
├── groups.php / group.php / create_group.php / group_action.php
├── assets/
│   ├── css/style.css          complete responsive stylesheet
│   ├── js/app.js              progressive enhancement only
│   └── img/favicon.svg
├── config/
│   ├── .htaccess              deny all
│   └── db.php                 PDO connection, UTC + strict mode
├── src/                       (.htaccess deny all)
│   ├── bootstrap.php          session, headers, timezone, includes, PDO load
│   ├── helpers.php            e(), CSRF, flash, safe_return_to(), dates, LIKE escape
│   ├── auth.php               current_user(), require_login(), login_user()
│   ├── friends.php            canonical pair lookups, lists, find_people()
│   ├── groups.php             group detail, membership, listing, members
│   ├── posts.php              visibility rule, feeds, aggregates, reaction toggle
│   ├── uploads.php            finfo/getimagesize validation, safe delete helpers
│   └── views.php              icons, avatars, post card, friendship buttons
├── templates/
│   ├── .htaccess              deny all
│   ├── header.php / footer.php
│   ├── error.php              403 / 404 / 405 / 422 / 500 pages
│   └── db_error.php           friendly database connection failure page
├── database/
│   ├── .htaccess              deny all
│   └── connectsphere.sql      full DDL + seed data (drops and recreates tables)
├── docs/                      (.htaccess deny all)
│   ├── business_rules.md      rule table with enforcement location
│   ├── erd_spec.md            entities, relationships, constraints
│   ├── erd.mmd / erd.dot      Mermaid and Graphviz diagrams
│   ├── schema_3nf.md          formal 3NF/BCNF proof
│   └── technical_report.md    this document
├── uploads/
│   ├── profiles/.htaccess     static images allowed, script execution denied
│   ├── posts/.htaccess        deny all (served only via post_image.php)
│   ├── posts/                 uploaded post images (random 32-hex names)
│   └── seed/.htaccess         deny all (bundled seed images)
│       └── *.jpg              5 bundled post images
└── README.md
```

All links and redirects are relative (`profile.php?user_id=1`, `index.php`), so the app works
both at the web root (`http://127.0.0.1:8000/`) and under a subfolder
(`http://127.0.0.1/connectsphere/`). Session cookies use `path = '/'` so sessions work in
either deployment.

### 3.2 Page and action responsibilities

| File | Method | Purpose |
|------|--------|---------|
| `login.php` | GET/POST | Login with username **or** email; `password_verify()`, generic error, rehash if needed, session id regenerated |
| `register.php` | GET/POST | Validate username/email/password, `password_hash()`, insert, catch duplicate-key race, log in |
| `logout.php` | POST | CSRF-protected logout; empties and destroys session |
| `index.php` | GET | Newsfeed for logged-in viewer; Public + own + accepted-friends' Friends Only posts, paginated 8 per page |
| `post.php` | GET | Single post with live metrics and comments; 403 if not visible |
| `create_post.php` | POST | Create newsfeed post (with visibility) or group post (membership required, visibility forced `NULL`); optional image |
| `edit_post.php` | GET/POST | Author-only edit; group posts keep `visibility = NULL`; image replace/remove |
| `delete_post.php` | POST | Author-only delete; DB cascades comments/reactions; uploaded image file removed from disk |
| `react.php` | POST | Validate type + visibility, call `toggle_reaction()` |
| `add_comment.php` | POST | Validate content and post visibility, insert comment |
| `delete_comment.php` | POST | Author-only comment delete; 403 for other users |
| `post_image.php` | GET | Authorize `can_view_post()` first, then stream image with `finfo` MIME check and cache headers |
| `profile.php` | GET | Profile header, visible posts, friends count, groups with role |
| `edit_profile.php` | GET/POST | Edit own bio (≤ 500) and profile photo (≤ 2 MB); username/email/join date read-only |
| `friends.php` | GET | Tabs: My friends, Requests, Sent, Find people (username search with literal `LIKE`) |
| `friend_action.php` | POST | `send`, `accept`, `decline` with transaction + row lock |
| `groups.php` | GET | All groups / My groups with live member counts and membership flags |
| `group.php` | GET | Group profile + member list; members-only composer and feed; promote/leave/join controls |
| `create_group.php` | GET/POST | Validate name/description; insert group + creator Admin membership in one transaction |
| `group_action.php` | POST | `join`, `leave`, `promote` with the sole-admin invariant |

---

## 4. Database implementation

### 4.1 Schema inventory

The complete DDL with comments and seed data is in `database/connectsphere.sql`; the
relational specification and diagrams are in `docs/erd_spec.md`. Table summary:

| Table | PK | Notable uniqueness / checks | FKs (ON DELETE) |
|-------|----|-----------------------------|-----------------|
| `users` | `user_id` | UNIQUE `username`, UNIQUE `email`; username length ≥ 3; email shape | — |
| `friendships` | `(user_low_id, user_high_id)` | `low < high`; requester is participant; `Pending ⇔ responded_at IS NULL`; ENUM `status` | low/high/requester → `users` (CASCADE) |
| `interest_groups` | `group_id` | UNIQUE `name`; name length ≥ 3 | `created_by` → `users` (**RESTRICT**) |
| `group_members` | `(group_id, user_id)` | ENUM `member_role`, default `Member` | group → `interest_groups`, user → `users` (CASCADE) |
| `posts` | `post_id` | content 1–5,000 visible chars; audience scope CHECK; ENUM `visibility` nullable | author → `users`, group → `interest_groups` (CASCADE) |
| `comments` | `comment_id` | content 1–1,000 visible chars | post → `posts`, author → `users` (CASCADE) |
| `reactions` | `(user_id, post_id)` | ENUM `reaction_type` | user → `users`, post → `posts` (CASCADE) |

All seven tables are InnoDB with `utf8mb4` / `utf8mb4_unicode_ci`, giving transactions, row
locks, foreign-key enforcement, and case-insensitive uniqueness/search. Indexes are listed
in `docs/erd_spec.md` §5. The seed file inserts 8 users, 13 friendships, 5 groups, 19
memberships, 22 posts, 46 comments, and 78 reactions inside one transaction.

### 4.2 Integrity constraints and strict mode

The application performs friendly validation first, but the schema is the final authority:

- **Friendship invariants** are database CHECK constraints, not just PHP `if` statements:
  canonical order, requester membership, and status/timestamp consistency. A direct SQL
  insert of `(5, 3, …)`, `(3, 3, …)`, a requester who is not a participant, or
  `status = 'Pending'` with a non-null `responded_at` fails with error 4025.
- **Post audience scope** (`chk_posts_audience_scope`) makes "group post with `Public`
  visibility" or "non-group post with `NULL` visibility" impossible at the storage layer.
- **Whitespace-only content** is rejected for both posts and comments. MariaDB's `TRIM()`
  only strips spaces, so the CHECK first replaces `\r`, `\n`, and `\t` with spaces
  (`CHAR_LENGTH(TRIM(REPLACE(REPLACE(REPLACE(content, '\r', ' '), '\n', ' '), '\t', ' '))) BETWEEN 1 AND 5000`).
  This rejects `'   \n\t  '` as well as `''`.
- **Duplicate prevention**: primary keys prevent duplicate friendships, duplicate
  memberships, and multiple reactions per user/post; UNIQUE constraints prevent duplicate
  usernames, emails, and group names. The app catches MySQL error 1062
  (`is_duplicate_key()`) to convert races into form errors.
- **Referential integrity**: orphan foreign keys fail with error 1452.

### 4.3 Referential actions: CASCADE vs RESTRICT

| Relationship | Rule | Justification |
|--------------|------|---------------|
| `friendships` → `users` (all three FKs) | CASCADE | A friendship pair has no meaning if either participant is removed. |
| `group_members` → `interest_groups`, `users` | CASCADE | Membership is a dependent association row. |
| `posts` → `users` | CASCADE | Posts belong to their author. |
| `posts` → `interest_groups` | CASCADE | A group feed belongs to the group. |
| `comments` → `posts`, `users` | CASCADE | Comments are weak dependents of their post and author. |
| `reactions` → `posts`, `users` | CASCADE | A reaction cannot exist without its user or post. |
| `interest_groups.created_by` → `users` | **RESTRICT** | A group is a durable community asset; deleting a founder's account must not silently wipe the group. The DB blocks the delete (error 1451) while the user is still recorded as creator. |

All foreign keys keep the server-default `ON UPDATE RESTRICT`; surrogate integer keys are
never updated. The seed data exercises RESTRICT with user 3 (`marcus_chen`), creator of group
1: `DELETE FROM users WHERE user_id = 3` fails with 1451 even though most of that user's other
rows would cascade.

### 4.4 Canonical friendship model

`friendships` stores each unordered pair once with `user_low_id < user_high_id` as the
composite primary key, plus `requester_id` (a CHECK-constrained participant). The addressee
is always **derived** as the other participant, never stored, so it cannot contradict
`requester_id`.

Queries that read the "other side" use either `IF(f.user_low_id = ?, f.user_high_id,
f.user_low_id)` (lists) or `LEAST()/GREATEST()` (feed visibility join, people search).
`find_people()` LEFT JOINs `friendships` on the canonical pair using `LEAST`/`GREATEST`, so a
single lookup finds the relationship regardless of who is the low id.

State transitions in `friend_action.php` run inside a transaction:

1. `SELECT status, requester_id FROM friendships WHERE user_low_id = ? AND user_high_id = ?
   FOR UPDATE`.
2. `send`: no row → INSERT `Pending`; own pending → no-op message; other user's pending →
   refuse with "Accept or decline it" (no crossed auto-accept, no second row); `Accepted` →
   no-op; `Declined` → UPDATE the same row to `Pending` with the new requester, refreshed
   `created_at`, and `responded_at = NULL`.
3. `accept` / `decline`: only when the row is `Pending` **and** `requester_id` is the other
   participant; otherwise explain why and leave the row unchanged. Success sets
   `status` and `responded_at = NOW()`.

The primary key makes a duplicate pair impossible even under concurrent requests; the
`FOR UPDATE` lock serializes transitions on that pair; the CHECKs validate the resulting
state.

### 4.5 Visibility rules and feed queries

The single authorization rule is `can_view_post()` (`src/posts.php`):

```php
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
```

It is used by post detail, reactions, comments, image streaming, and edit access. Feeds and
profiles mirror the same predicate in SQL so hidden rows are never returned to the page:

- **Newsfeed** (`fetch_feed_posts`, `count_feed_posts`):

```sql
FROM posts p
JOIN users u ON u.user_id = p.user_id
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
LIMIT :limit OFFSET :offset
```

  The LEFT JOIN is on the canonical pair with `status = 'Accepted'`, so `f.user_low_id IS NOT
  NULL` means "an accepted friendship exists between the viewer and the author". `Pending`
  and `Declined` rows do not match the join condition and grant nothing.

- **Profile** (`fetch_profile_posts`, `count_profile_posts`): non-group posts of one owner,
  visible if `Public`, or own, or the viewer is an accepted friend.
- **Group feed** (`fetch_group_posts`): only called after `group.php` verifies membership;
  returns posts with `p.group_id = ?`.
- **Pagination**: 8 posts per page; the displayed "N posts visible to you" uses
  `count_feed_posts()` with the exact same predicate as `fetch_feed_posts()`, so the count,
  page contents, and page numbers cannot disagree.

Seed feed sizes were derived independently in SQL and asserted in the tests:

| Viewer | Visible newsfeed posts |
|--------|-----------------------:|
| `alex_morgan` (1) | 13 |
| `priya_sharma` (2) | 13 |
| `marcus_chen` (3) | 13 |
| `sofia_ramirez` (4) | 12 |
| `david_okafor` (5) | 11 |
| `hana_sato` (6) | 14 |
| `liam_patel` (7) | 10 |
| `emma_wilson` (8) | 12 |
| Newly registered user (no friends) | 10 (all Public non-group posts) |

### 4.6 Live aggregates without join fan-out

All counts are computed live from the normalized tables. Each card needs: total reactions,
per-type reaction counts, comment count, and the viewer's active reaction.

A naive query joining `posts` to both `comments` and `reactions` would multiply rows
(`comments × reactions`) and make `COUNT()` wrong unless `DISTINCT` tricks were used. Instead
`src/posts.php` builds **pre-aggregated derived tables** and LEFT JOINs them:

```sql
LEFT JOIN (
    SELECT post_id,
           COUNT(*) AS reaction_count,
           SUM(CASE WHEN reaction_type = 'Like'       THEN 1 ELSE 0 END) AS like_count,
           SUM(CASE WHEN reaction_type = 'Love'       THEN 1 ELSE 0 END) AS love_count,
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
```

`COALESCE(…, 0)` turns missing groups into zero. The viewer's own reaction is a separate
LEFT JOIN on the composite primary key `(user_id, post_id)`, giving either `NULL` or the
active `reaction_type`. Group member counts use `COUNT(gm.user_id)` with a LEFT JOIN so empty
groups still show `0`, and `MAX(CASE WHEN gm.user_id = :viewer THEN 1 ELSE 0 END)` flags the
viewer's membership in the same `GROUP BY` query (`list_groups()` in `src/groups.php`).
`COUNT`/`GROUP BY` queries are also used for accepted friends, pending requests per user,
groups per user, and the newsfeed count.

### 4.7 Atomic reaction toggling

`reactions` has `PRIMARY KEY (user_id, post_id)`. `toggle_reaction()` implements the toggle
as a single transaction:

1. `SELECT reaction_type FROM reactions WHERE user_id = ? AND post_id = ? FOR UPDATE`
2. no row → `INSERT` (outcome `added`);
3. same type → `DELETE` (outcome `removed`);
4. different type → `UPDATE reaction_type = ?, created_at = NOW()` (outcome `changed`);
5. commit, or roll back on any exception.

The row lock prevents two simultaneous clicks by the same user from racing, and the
composite primary key is the schema-level guarantee that a user can never hold two reactions
on one post. The reaction buttons in `src/views.php` show the active state with
`aria-pressed` and `is-active`, and the card displays live chips (`title="N Likes"` etc.),
total reactions, and comment count.

### 4.8 Group invariants and transactions

| Operation | Transaction / lock | Invariant protected |
|-----------|--------------------|---------------------|
| Create group (`create_group.php`) | INSERT group + INSERT creator as `Admin` + commit; catch 1062 for duplicate name | A group always has an admin; no group exists without its creator membership |
| Join (`group_action.php`) | INSERT membership as `Member`; duplicate key means already a member | Composite PK prevents double membership |
| Leave (`group_action.php`) | Lock own membership row; if Admin, lock other Admin rows and require ≥ 1 before DELETE | **Sole admin cannot leave**; last admin remains |
| Promote (`group_action.php`) | Lock actor row, verify `Admin`; lock target row, verify member and not already Admin; UPDATE role | Only admins promote; target must belong to the group |

Group posts: `create_post.php` verifies membership before inserting and forces
`visibility = null`; `edit_post.php` forces `visibility = null` for group posts and never
renders a visibility selector for them; `chk_posts_audience_scope` rejects any contrary row.
Non-members can preview a group's name, description, member count, and member list, but the
feed query is not run and the composer is not rendered (`group.php`). Leaving a group deletes
only the membership row; posts written in the group remain (authored content is not owned by
the membership).

### 4.9 Keeping files and rows consistent

- **Post images**: on create, the image is uploaded and validated first; if the INSERT throws,
  the new file is deleted. On edit, a replacement file is saved first; if the UPDATE throws,
  the new file is removed; after a successful UPDATE, the old uploaded file is removed (the
  successful path only). On delete, the DB row is deleted first (comments/reactions cascade),
  then the uploaded image file is removed.
- **Seed images** under `uploads/seed/` are shared by several seed posts (for example post 1
  and group post 16) and are **never** deleted by the app: `delete_post_image_file()` only
  removes paths matching `^uploads/posts/[a-f0-9]{32}\.(jpg|png|gif|webp)$`, and
  `delete_profile_photo_file()` only removes the analogous `uploads/profiles/` pattern. A
  malicious or corrupted DB value cannot be used to unlink arbitrary files.

---

## 5. Security implementation

### 5.1 Authentication and sessions

- `password_hash($password, PASSWORD_DEFAULT)` stores bcrypt digests (seed password
  `Password123!`); plaintext passwords are never stored or logged.
- `login.php` accepts username or email, verifies with `password_verify()`, rehashes via
  `password_needs_rehash()` when PHP's default changes, and shows one generic failure message
  for unknown accounts and wrong passwords.
- `login_user()` calls `session_regenerate_id(true)` before storing `user_id`, preventing
  session fixation. `current_user()` reloads the user row once per request and clears a stale
  session if the account no longer exists.
- Session cookies: `HttpOnly`, `SameSite=Lax`, `Secure` when HTTPS is detected,
  `session.use_strict_mode=1`, custom session name `connectsphere_session`.
- Logout is POST-only with CSRF; the session array is emptied and the session destroyed.
- Every page except `login.php`, `register.php`, and the guest branch of `post_image.php`
  calls `require_login()`, which redirects guests to `login.php` with a flash message.

### 5.2 CSRF and HTTP methods

- Every state-changing form includes `csrf_field()` (a 64-hex token from `random_bytes(32)`).
- Every state-changing endpoint calls `require_csrf()`; a missing or wrong token renders the
  styled error page with HTTP **403** ("Session expired"). (The initial implementation used
  419, but Apache's mod_php maps non-standard codes such as 419 to a generic 500; 403 is
  handled consistently by both Apache and the built-in server, so the token failure is 403.)
- Action scripts reject non-POST requests before doing any work and return **405** with an
  explanatory error page.
- `safe_return_to()` whitelists redirect targets with a strict regex
  (`page.php?query#anchor` only); external URLs, protocol-relative `//evil.example`, and
  arbitrary paths fall back to a fixed local page, blocking open redirects.

### 5.3 SQL injection

- One PDO connection with `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`,
  `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`, and
  `PDO::ATTR_EMULATE_PREPARES => false` (native server-side prepares).
- **Every** query uses prepared statements with positional or named placeholders. Numeric
  values are validated with `filter_var(..., FILTER_VALIDATE_INT)` and/or bound with
  `PDO::PARAM_INT`; `LIMIT`/`OFFSET` are bound as integers.
- `LIKE` search escapes `!`, `%`, and `_` with `like_escape()` and uses `ESCAPE '!'`, so a
  search for `%` or `_` matches those characters literally rather than acting as wildcards.
- No user input is concatenated into an SQL string. The only dynamic SQL fragments are
  fixed strings chosen by code paths (e.g. adding an `ORDER BY` clause for empty vs. entered
  search).

### 5.4 Output escaping / XSS

- `e()` wraps `htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.
- Post content, comments, bios, usernames, group names/descriptions, flash messages, search
  queries, error titles/messages, and attribute values are all rendered through `e()`.
- Tests create posts/comments/bios containing `<script>`, quotes, and ampersands and verify
  the raw tags never appear and the escaped entities do. The UI intentionally supports no
  raw HTML in user content.

### 5.5 Upload security and private image serving

`src/uploads.php` validates every uploaded image in order:

1. PHP upload status and size (`MAX_POST_IMAGE_BYTES = 3 MB`, `MAX_PROFILE_IMAGE_BYTES = 2 MB`).
2. `is_uploaded_file()` check.
3. Real MIME type via `finfo(FILEINFO_MIME_TYPE)` — never the filename or browser MIME.
4. Allow-list of raster types: `image/jpeg`, `image/png`, `image/gif`, `image/webp`. SVG is
   rejected because it can carry scripts; PHP disguised as an image fails the MIME and
   `getimagesize()` checks.
5. `getimagesize()` must decode the bytes and dimensions must be ≤ 8000 × 8000 px.
6. Stored under a fixed directory (`uploads/posts` or `uploads/profiles`) with a random
   128-bit hex filename (`bin2hex(random_bytes(16)) . '.' . ext`) — no user-controlled path.
7. `move_uploaded_file()` and `chmod 0644`.

**Serving design:**

| Asset | Storage | HTTP access |
|-------|---------|-------------|
| Post images (bundled seed + uploaded) | `uploads/seed/`, `uploads/posts/` | **Denied directly** by per-folder `.htaccess` (`Require all denied`). Rendered as `post_image.php?id=<post_id>&v=<updated_at_unix>`. The endpoint checks login (403 plain `Authentication required.` for guests), validates `id`, fetches the post, and calls `can_view_post()` **before** checking whether `image_path` is empty — so a private post's image presence is not revealed. Only then does it validate the path against `^uploads/(posts|seed)/…$`, confirm `realpath()` stays inside the expected base directory, check the file MIME via `finfo`, and stream it with `Content-Type`, `Content-Length`, `Cache-Control: private, max-age=3600`, and `Content-Disposition: inline`. Missing post/image → 404 once authorized. |
| Profile photos | `uploads/profiles/` | Served statically. The folder's `.htaccess` disables the PHP engine (`php_flag engine off` where available) and denies script extensions (`php`, `php[0-9]`, `phtml`, `phar`, `pht`, `cgi`, `pl`, `py`, `sh`, `.htaccess`). Profile photos are public profile content for signed-in members. |
| Internal code, config, docs, SQL | `config/`, `src/`, `templates/`, `database/`, `docs/` | Each folder ships a deny-all `.htaccess`; the root `.htaccess` also denies dotfiles and disables directory indexes. |

The `post_image.php` version parameter (`v` = `strtotime(updated_at)`) busts browser caches
after an edit replaces a post image while the URL keeps `id` stable.

### 5.6 HTTP headers and miscellaneous hardening

`src/bootstrap.php` sends on every request (unless headers already sent):

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: SAMEORIGIN`
- `Referrer-Policy: strict-origin-when-cross-origin`

The root `.htaccess` also sets `Options -Indexes`, `DirectoryIndex index.php`,
`AddDefaultCharset UTF-8`, and denies hidden files. Output is HTML-escaped; redirects are
local; uploaded files are never included or executed.

### 5.7 Apache `.htaccess` validation versus the built-in server

The PHP built-in server ignores `.htaccess` files, so during the built-in-server test run the
harness could only verify their presence and contents on disk. To verify real enforcement,
the project was exposed to XAMPP Apache 2.4 under `http://127.0.0.1/connectsphere/` and the
full end-to-end suite was re-run. Apache confirmed:

- `403` for `src/bootstrap.php`, `config/db.php`, `database/connectsphere.sql`,
  `docs/business_rules.md`, `templates/header.php`, `.htaccess`, `docs/`, and for both
  `uploads/posts/` and `uploads/seed/` direct file requests (including `.htaccess` and seed
  image files);
- `403` for `uploads/` directory access (no directory listing) and `uploads/profiles/.htaccess`;
- `200` with correct `Content-Type` for `assets/css/style.css` (`text/css`) and
  `assets/img/favicon.svg` (`image/svg+xml`).

---

## 6. User-interface notes

- **Newsfeed:** three-column responsive layout with profile card/stats, composer (text,
  optional image, visibility selector), post cards, pagination, pending-request prompt,
  "People you may know" suggestions, and group shortcuts.
- **Post cards:** author avatar (uploaded photo or deterministic initial tile), visibility
  badge (Public / Friends only / Group only + group chip), relative and absolute timestamps,
  "Edited" marker when `updated_at` differs from `created_at`, escaped text, privacy-checked
  image, live reaction breakdown, live comment count, three reaction toggle buttons with
  active state, comment link; owner-only edit/delete controls.
- **Post detail:** full post, comments oldest-first, add-comment form, author-only delete for
  each comment.
- **Profiles:** cover tone, avatar, bio, join date, visible post count/friend count/group
  count, friends-only privacy message, friendship action buttons (Add friend / Request sent /
  Accept + Decline / Friends), groups list with Admin/Member badge.
- **Friends hub:** tabs for My friends, Requests (incoming with accept/decline), Sent
  (outgoing), Find people (suggestions when empty, username search with accepted friends
  listed last).
- **Groups:** browse all/my groups with live member counts and joined badges; group detail
  with hero/meta, locked preview for non-members, member list with role badges and Admin
  promote buttons, member-only composer and feed; Create group page with rules sidebar.
- **Authentication:** split layout with brand panel and form card, inline validation errors
  (HTTP 422), demo account quick-fill buttons (progressive enhancement only).
- **Accessibility/semantics:** semantic landmarks (`header`, `nav`, `main`, `aside`,
  `section`, `article`), skip link, labelled form inputs, `aria-current`, `aria-pressed` on
  reaction buttons, alt text on images, visible focus styles, responsive breakpoints.
- **JavaScript** (`assets/js/app.js`) is optional: flash dismissal, `data-confirm`
  confirmation for destructive forms, local filename/preview before upload, and demo
  credential fill. All core flows (create/edit/delete/react/comment/friends/groups) work
  without JS, confirmed by the HTTP test client.
- **Errors:** styled error pages for 403, 404, 405, 422, and 500; a dedicated friendly
  database-connection error page (`templates/db_error.php`) if the DB is unreachable.

---

## 7. Testing and verification

### 7.1 Method

An automated end-to-end harness (PHP CLI client) was written during development and run
against the live application. It uses no curl extension: HTTP requests are made with
`file_get_contents()` + `stream_context_create()` (`ignore_errors`, no auto-follow), managing
the `connectsphere_session` cookie manually and building multipart bodies for uploads. The
harness:

1. Re-imports `database/connectsphere.sql` for a fresh, deterministic seed database.
2. Exercises pages and actions as different logged-in users and as a guest.
3. Asserts status codes, headers, HTML content, database state, file existence
   (`clearstatcache()` for files removed by the server process), and exact counts.
4. Runs direct SQL constraint tests inside transactions that are rolled back, so seed state
   is preserved.
5. Re-imports the seed again before the final database-invariant part.
6. Scans every HTTP response body for PHP warnings/notices/fatal errors.

The harness was run twice:

- against the **PHP built-in server** (`http://127.0.0.1:8000/`) — **PASS 607, FAIL 0**, no PHP
  warnings/notices/fatal errors in any response;
- against **Apache 2.4 under XAMPP** (`http://127.0.0.1/connectsphere/`) — **PASS 621, FAIL 0**,
  no PHP warnings/notices/fatal errors in any response.

The Apache run includes 15 additional `.htaccess`/asset-type checks and skips one
built-in-server-only check (direct 404 under `uploads/posts/`), hence the +14 net checks.
All PHP files were also syntax-checked with `php -l`; the seed SQL was imported cleanly on
MariaDB 10.4 and the post-import database matches the documented seed counts.

### 7.2 Coverage by area

| Test area | What was asserted |
|-----------|-------------------|
| Guest access & login | Guest redirects with flash; CSRF-protected login; generic invalid-credential message; session regeneration; logout destroys session; replay after logout denied; login with username and with email |
| Newsfeed visibility & pagination | Alex's feed shows 13 posts over 2 pages (8 + 5) in `created_at DESC, post_id DESC` order; Friends Only posts from accepted friends appear, pending/declined authors' do not; group posts never appear; page clamping; count text matches card count |
| Demo accounts & feed sizes | Every seed user's feed size matches the independently computed SQL value (13/13/13/12/11/14/10/12) |
| Post detail & reaction toggling | Visible post renders metrics; hidden Friends Only and group posts return 403 for unauthorized users; missing post on `post.php` returns 404; invalid IDs handled safely; reaction add → switch → remove; one row per user/post; live counts/breakdown/active state; invalid reaction type rejected with a message; user without access gets 403 and no row is written |
| Comments | Add comment on visible post; validation for blank/too long; hidden post 403; delete own comment; deleting someone else's comment 403 and row remains; post detail lists comments oldest-first; live comment count updates |
| Creating posts | Public and Friends Only creation; direct POST cannot create group post without membership; XSS payload stored raw and rendered escaped; blank/oversized validation; image post create; group composer posts with `visibility = NULL` |
| Image uploads & streaming | Valid PNG upload saved under random 32-hex name and rendered through `post_image.php?id=...&v=...`; direct `uploads/posts/...` blocked (Apache); SVG rejected; PHP disguised as PNG rejected; oversized file rejected; no file / bad MIME rejected; guest image request returns 403 plain text; non-member/unauthorized viewer gets 403 even when the post has no image; visible post with missing image gets 404; seed image streams to authorized viewer |
| Editing posts | Author can edit text and visibility; non-owner 403; group post stays group-scoped (`visibility = NULL`) even if form sends a visibility value; invalid visibility rejected; image replace/remove updates DB and deletes old uploaded file after success; "Edited" marker appears |
| Deleting posts | Author delete removes row; comments and reactions cascade (verified via SQL); other user's delete attempt 403 and row remains; uploaded image file removed; redirect fallback leaves deleted post detail page; CSRF missing 403; GET 405 |
| Profile privacy | Self sees all own non-group posts; friend sees Public + Friends Only; non-friend sees Public only; profile post count matches visible cards; non-integer/unknown `user_id` → 404; profile photo upload/edit/remove; seed users show initial avatars |
| Groups | All/my group listing with live counts; non-member preview shows about/members but locked feed and no composer; join → member; post inside group; non-member cannot view group post, react, or comment; group post edit/delete by author; promote rules (admin can promote member, member cannot promote, non-member target no-op); sole admin cannot leave; promoted admin allows original admin to leave; create group transaction inserts Admin row; duplicate name case-insensitive rejected; duplicate join is harmless |
| Friends | Tabs show accepted/incoming/outgoing counts; send request from profile/find; duplicate send no-op; crossed pending request rejected with accept/decline guidance; accept turns row Accepted and unlocks Friends Only post; decline sets Declined; either user can re-open Declined row (stays one row); requester cannot accept/decline own request; self-request rejected; find people excludes self and suggests only new/declined; username search matches literally (`%`/`_` escaped) and accepted friends last; non-existent target handled |
| Registration | Field validation (username pattern, email format, password length/letter+number, confirmation); duplicate username/email rejected; successful registration hashes password, logs in, creates no friendships, sees exactly 10 Public posts, can edit profile |
| Error handling & routing | Guest redirects for every protected page; 404 for unknown pages and unknown routes; 405 for GET on POST-only actions; open-redirect payloads (`https://evil.example`, `//evil.example`, `javascript:...`, `index.php%0d%0a…`) fall back safely while legitimate local returns are preserved |
| Security headers & HTML | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` present; `<!DOCTYPE html>`, `lang="en"`, viewport meta, stylesheet and favicon links, skip link, `aria-pressed`, alt text, `loading="lazy"`, owner-only controls |
| Apache access control | 403 on protected directories/files and private images/directories; 200 with correct MIME for public CSS/SVG; no directory listing on `uploads/` |
| Schema structure | Table count and names; 7 PKs; 12 FKs with expected columns and delete rules; 3 UNIQUE constraints; 9 CHECK constraints; ENUM columns contain expected values; all tables InnoDB and `utf8mb4`; `posts.visibility` nullable; indexes present |
| CHECK / UNIQUE / ENUM enforcement (direct SQL, rolled back) | Self-friendship, reversed pair, requester not participant, status/timestamp mismatch, blank or whitespace-only post/comment, group/visibility mismatch, invalid ENUM values (strict mode), duplicate friendship pair, duplicate reaction, orphan FKs, over-long values — all rejected with the expected error numbers (4025 CHECK, 1062 duplicate, 1265 invalid ENUM in strict mode, 1452 FK) |
| RESTRICT & CASCADE (direct SQL, rolled back) | Deleting user 3 (group creator) fails with 1451; deleting a post removes its comments and reactions; deleting a user cascades their dependent rows once the RESTRICT block is accounted for |
| Seed referential integrity | Every commenter/reacter can see the target post under the documented visibility rules; friendship pairs are canonical; one admin or more per group; no orphan rows; creator is an Admin; counts match the documented profile |

### 7.3 Representative database-level test assertions

| Test | SQL (inside a rolled-back transaction) | Expected error |
|------|----------------------------------------|----------------|
| Self-friendship | `INSERT INTO friendships (user_low_id, user_high_id, requester_id) VALUES (2, 2, 2)` | 4025 (CHECK canonical order) |
| Reversed pair | `INSERT INTO friendships (user_low_id, user_high_id, requester_id) VALUES (4, 1, 4)` for an existing `(1,4)` pair | 4025 / 1062 |
| Requester not participant | `INSERT INTO friendships (...) VALUES (1, 6, 2)` | 4025 |
| Pending with responded_at | `INSERT INTO friendships (...) VALUES (1, 6, 1, 'Pending', NOW(), NOW())` | 4025 |
| Accepted without responded_at | `... VALUES (1, 6, 1, 'Accepted', NOW(), NULL)` | 4025 |
| Invalid friendship status | `... status = 'Blocked'` | 1265 (strict ENUM) |
| Group member invalid role | `INSERT INTO group_members (...) VALUES (1, 7, 'Owner')` | 1265 |
| Group post with Public visibility | `INSERT INTO posts (user_id, group_id, content, visibility) VALUES (1, 1, 'x', 'Public')` | 4025 |
| Non-group post with NULL visibility | `INSERT INTO posts (user_id, group_id, content, visibility) VALUES (1, NULL, 'x', NULL)` | 4025 |
| Non-group post invalid visibility | `... visibility = 'Unlisted'` | 1265 |
| Whitespace/newline-only post or comment | `content = ' \n\t\r\n '` | 4025 |
| Invalid reaction type | `INSERT INTO reactions (...) VALUES (8, 1, 'Angry')` | 1265 |
| Duplicate reaction (same user+post) | second `(2, 1)` row | 1062 |
| Duplicate membership | second `(1, 1)` group member row | 1062 |
| Orphan FK | comment/post/reaction referencing a missing user, post, or group | 1452 |
| RESTRICT protects creator | `DELETE FROM users WHERE user_id = 3` | 1451 (`fk_groups_creator`) |
| Post delete cascades | delete a post with comments/reactions, count children | 0 remaining |
| User delete cascades | delete a non-creator user with dependents | dependent rows removed |

### 7.4 Bugs found and fixed during verification

The end-to-end runs were valuable beyond confirming features; they surfaced and fixed these
real issues:

| Issue found | Fix |
|-------------|-----|
| `config/db.php` defined local `$user = 'root'`, which leaked into global scope and overwrote the page's `$user` before `templates/header.php` rendered | Renamed connection variables to `$dbHost`, `$dbPort`, `$dbName`, `$dbUser`, `$dbPass`, `$dbDsn` |
| Some pages set `$viewer` while `header.php` expected `$user` (or vice versa) | `header.php` normalizes `$user = $user ?? $viewer ?? null` |
| `find_people()` bound all parameters as integers in a loop, corrupting the `LIKE` pattern | Bind `:pattern` explicitly as `PDO::PARAM_STR`; viewer and limit as `PDO::PARAM_INT` |
| `post_image.php` checked for an empty `image_path` before authorization, allowing an unauthorized viewer to distinguish "private post with no image" (404) from "private post with image" (403) | Moved `can_view_post()` ahead of the `image_path` check; unauthorized always gets 403 |
| `profile.php` accepted non-integer/negative `user_id` values loosely | Strict `filter_var` parsing; invalid or ≤ 0 returns 404 |
| MariaDB's default non-strict mode accepted invalid ENUM values as `''` | Force strict SQL mode on the PDO session and in the import script |
| CSRF failure used status 419, which Apache mod_php turned into 500 | CSRF failures now return 403 with the same styled "Session expired" page |
| Whitespace-only content with newlines/tabs could pass `TRIM()` | CHECKs normalize `\r`, `\n`, `\t` to spaces before `TRIM()`; tested directly in SQL |

### 7.5 Post-test cleanup

After the final runs the seed script was re-imported and the upload folders were checked:
`uploads/posts/` and `uploads/profiles/` contain only their `.htaccess` files, and the
database matches the fresh seed counts (users 8, posts 22, comments 46, reactions 78,
friendships 13, groups 5, group_members 19).

---

## 8. Known limitations and future work

ConnectSphere deliberately scopes itself to a one-term database project; these are
intentional boundaries, not hidden gaps:

- **No unfriend/cancel-request UI** (`Accepted` is terminal; pending requests can be
  declined). The schema supports adding transitions without migration.
- **No group delete, demote, or kick UI.** The CASCADE rules on groups and the RESTRICT rule
  on creators are implemented and tested at the database level.
- **Profile photos are static public content** for signed-in members; post images are
  private and streamed. If profile-photo privacy were required, the same `post_image.php`
  pattern could be extended to them.
- **No real-time push / notifications / direct messages**, no email verification or password
  reset, no account deletion UI.
- **Pagination is offset-based** (8 per page); for very large datasets keyset pagination on
  `(created_at, post_id)` would scale better.
- **Aggregates are computed per request**; for a large production dataset, indexed summary
  tables or caching could be added (with careful consistency handling), but live computation
  is the right choice for correctness in this project.
- **`ENUM` columns** are convenient and self-documenting on MySQL/MariaDB; on other engines
  they would be replaced by lookup tables or CHECK constraints. They are single-valued
  domains and do not violate 1NF.
- **No formal automated browser/layout tests** were run; visual verification is covered by
  the README screenshot checklist, while HTML structure, accessibility attributes, headers,
  and behavior are covered by the HTTP test suite.

---

## 9. Defense quick reference

| Question | Short answer |
|----------|--------------|
| "Where is 3NF proven?" | `docs/schema_3nf.md`: FDs, candidate keys, determinants for all 7 relations; every determinant is a candidate key, so all relations are BCNF (hence 3NF). |
| "Why `user_low_id < user_high_id` instead of `user1_id, user2_id`?" | The pair is unordered. Canonical ordering + composite PK guarantees one row per pair, forbids self-friendship and reversed duplicates at the DB level. `requester_id` stores direction; the addressee is derived. |
| "Why is `visibility` NULL for group posts?" | A group post's audience is the group, not a visibility level. Making `visibility` NULL and enforcing `(group_id IS NULL AND visibility IS NOT NULL) OR (group_id IS NOT NULL AND visibility IS NULL)` prevents contradictory rows like "Public group post". |
| "Why CASCADE for everything except `interest_groups.created_by`?" | Dependent rows (friendships, memberships, comments, reactions, posts) have no meaning without their parent. A group is a community asset; deleting its creator must be an explicit decision, so the DB blocks it with RESTRICT. Test: delete user 3 fails with 1451. |
| "Why not store reaction/comment counts on posts?" | They are derivable aggregates; storing them risks drift and conflicts with 3NF. Live aggregation uses pre-aggregated derived tables per post and LEFT JOINs them, avoiding the comments × reactions fan-out. |
| "How do you prevent two reactions from the same user on one post?" | `PRIMARY KEY (user_id, post_id)` makes it impossible; the toggle transaction locks the row with `SELECT … FOR UPDATE` and inserts/updates/deletes. |
| "How is a Friends Only image protected?" | `uploads/posts/` and `uploads/seed/` deny direct access via `.htaccess`; `post_image.php` checks login and `can_view_post()` before revealing whether an image exists, then validates the path and MIME before streaming. Apache test confirmed direct URLs return 403. |
| "What if the sole group admin leaves?" | `group_action.php` locks membership rows, counts other admins, and refuses the delete unless another admin exists. The UI disables the button and explains why; the server enforces it even if the button is bypassed. |
| "How is SQL injection prevented?" | PDO native prepares (`ATTR_EMULATE_PREPARES = false`) for every query, integer validation/binding for IDs and limits, `like_escape()` + `ESCAPE '!'` for search. |
| "How did you test the database constraints?" | Direct SQL inside rolled-back transactions expecting MariaDB error numbers 4025 (CHECK), 1062 (duplicate), 1265 (invalid ENUM under strict mode), 1452 (FK), 1451 (RESTRICT); plus cascade checks. Documented in §7. |
| "How do you know the app works?" | 621 HTTP/HTML/DB checks under Apache and 607 under the built-in server, 0 failures, no PHP warnings; see §7 and the traceability table in `docs/business_rules.md` §13. |
| "Why no framework?" | The course requires clear, defensible SQL and PHP fundamentals. The custom structure (`src/` query helpers, prepared statements, transactions) keeps every database interaction visible and reviewable. |

---

## 10. Conclusion

ConnectSphere meets the bonus-project goals: a normalized, constraint-rich relational schema;
a complete working PHP/PDO application with every required module; privacy and integrity
enforced in the database and in well-defined application layers; and documentation that
traces each business rule from specification to SQL/transaction to verified test. The schema
is in BCNF, the critical invariants are protected by keys, CHECKs, foreign keys, and row
locks, and the automated end-to-end suite passed with zero failures on both supported
runtime setups.
