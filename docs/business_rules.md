# ConnectSphere — Business Rules

This document describes **what ConnectSphere does and why**, in plain language and in
precise rules. Every rule is tagged with where it is enforced:

| Tag | Meaning |
|-----|---------|
| **DB** | Enforced by the database schema itself (PRIMARY KEY, UNIQUE, FOREIGN KEY, CHECK, ENUM, NOT NULL) |
| **APP** | Enforced by PHP application code, inside a transaction where concurrency matters |
| **BOTH** | The database constraint is the safety net, and the application gives a friendlier message first |

The companion documents are [`erd_spec.md`](erd_spec.md) (entities and relationships),
[`schema_3nf.md`](schema_3nf.md) (normalization proof) and
[`technical_report.md`](technical_report.md) (implementation and tests).

---

## 1. Purpose and scope

ConnectSphere is a small campus social network inspired by Facebook. Signed-in members can:

- create an account and maintain a profile (bio, photo);
- become friends through a **mutual** request / accept flow;
- publish posts that are either **Public** or **Friends Only**, optionally with one photo;
- react to and comment on posts they are allowed to see;
- browse **interest groups**, join or leave them, post inside the group, and (as a group
  admin) promote other members.

Everything is deliberately scoped: there are no private messages, no notifications, no
unfriend/cancel-request UI, no group deletion UI, and no admin "ban" concept. Section 9
explains why each of those is a deliberate boundary rather than an oversight.

---

## 2. Actors and glossary

| Term | Definition |
|------|------------|
| **Member / user** | A row in `users`. Every page except `login.php` and `register.php` requires a logged-in member. |
| **Viewer** | The logged-in member making the current request. |
| **Friendship pair** | Two members and the single `friendships` row that records their relationship, stored once with `user_low_id < user_high_id`. |
| **Requester** | The participant who sent the currently pending (or most recent) friend request. The *addressee* is the other participant and is derived, never stored. |
| **Accepted friend** | A member with an `Accepted` friendship row with the viewer. Only `Accepted` grants friend-level access. |
| **Non-group post** | A post with `group_id IS NULL` and `visibility` equal to `'Public'` or `'Friends Only'`. Appears in newsfeeds and on profiles. |
| **Group post** | A post with `group_id` set and `visibility IS NULL`. Its only audience is the members of that group. |
| **Interest group** | A topic space with a private, members-only feed. All logged-in members may preview a group's name, description, member count and member list. |
| **Admin / Member** | The two values of `group_members.member_role`. The creator of a group is inserted as its first `Admin`. |
| **Reaction** | One of `Like`, `Love`, `Insightful` attached to a post by a user. A user has at most one reaction per post. |

---

## 3. Accounts and profiles

| ID | Rule | Enforced by |
|----|------|-------------|
| BR-U1 | A username is 3–30 characters from `A–Z a–z 0–9 _ .` and is unique (case-insensitive, because the column collation is `utf8mb4_unicode_ci`). | APP + DB (`uq_users_username`, `chk_users_username_length`) |
| BR-U2 | An email address is syntactically valid, at most 255 characters, trimmed and lower-cased by the application, and unique. Email is **never shown to other members** — only the owner sees it on `edit_profile.php`. | APP + DB (`uq_users_email`, `chk_users_email_shape`) |
| BR-U3 | A password has at least 8 characters including at least one letter and one number. Only a `password_hash()` (bcrypt) digest is stored; plaintext passwords are never persisted or logged. | APP |
| BR-U4 | Every new account receives the defaults `bio = NULL`, `profile_photo = NULL`, `join_date = NOW()` (UTC). | DB (defaults) |
| BR-U5 | A member may edit only their own `bio` (≤ 500 characters) and `profile_photo`. Username, email and join date are read-only after registration. | APP |
| BR-U6 | Logging in accepts either username or email plus password and always answers with the same generic error on failure, so account existence is not revealed. Session id is regenerated on login (session-fixation defence). | APP |
| BR-U7 | Logout is a POST with CSRF token; the session is emptied and destroyed server-side. | APP |

---

## 4. Friendships (mutual, canonical, recursive)

A friendship is a **recursive many-to-many relationship** on `users`: each pair of members
has at most one relationship. To make "one row per pair" a database guarantee, the pair is
stored in canonical order: `user_low_id < user_high_id`, and that pair is the PRIMARY KEY.

| ID | Rule | Enforced by |
|----|------|-------------|
| BR-F1 | A friendship is an unordered pair of **two different** members. `user_low_id < user_high_id` forbids both self-friendship and the reversed duplicate `(B, A)` of `(A, B)`. | DB (`chk_friendships_canonical_order`) |
| BR-F2 | At most one row may exist for a pair, regardless of who sends requests later. | DB (PK `(user_low_id, user_high_id)`) |
| BR-F3 | `requester_id` must be one of the two participants; it records who sent the request (or last re-opened a declined pair). The addressee is **derived** as the other participant. | DB (`chk_friendships_requester_is_participant`) |
| BR-F4 | `status` is one of `Pending`, `Accepted`, `Declined`, default `Pending`. | DB (`ENUM`, `NOT NULL`, `DEFAULT`) |
| BR-F5 | `responded_at` is `NULL` while `Pending`, and must be non-`NULL` once `Accepted` or `Declined`. | DB (`chk_friendships_response_consistency`) |
| BR-F6 | A member cannot send a request to themself, to a non-existent user, or to someone who is already an `Accepted` friend (the action is harmless and changes nothing). | APP |
| BR-F7 | Sending to a pair with **no row** creates `Pending` with `requester_id = sender`. | APP (transaction + `SELECT ... FOR UPDATE`) |
| BR-F8 | Sending again while the sender's own request is `Pending` changes nothing. | APP |
| BR-F9 | If the **other** member already sent a `Pending` request, sending is rejected with a prompt to accept or decline that incoming request instead; ConnectSphere never auto-accepts a crossed request and never creates a second row. | APP |
| BR-F10 | Either participant may re-open a `Declined` pair by sending a new request: the same row becomes `Pending`, `requester_id` becomes the sender, `created_at` is refreshed and `responded_at` returns to `NULL`. A new pair is **not** inserted. | APP + DB (row update + CHECKs) |
| BR-F11 | Only the addressee (the participant who is not `requester_id`) can **accept** or **decline** a `Pending` request. The requester attempting either gets an explanatory message and the row is unchanged. | APP |
| BR-F12 | Accepting sets `status = 'Accepted'`, `responded_at = NOW()`. Declining sets `status = 'Declined'`, `responded_at = NOW()`. Both keep the original `requester_id`. | APP + DB (CHECKs) |
| BR-F13 | Accepting or declining anything that is not `Pending` is harmless ("no longer pending"). | APP |
| BR-F14 | Only an `Accepted` row grants friend access. `Pending` and `Declined` never do. | APP (`are_friends()`, used by every privacy query) |
| BR-F15 | No cancel-request and no unfriend actions exist in this release. | scope |

State machine for a friendship pair (one row per pair, transitions via `friend_action.php`):

```
                 send (no row)                  re-open (either user)
   (no row) ───────────────────► Pending ◄─────────────────────────── Declined
                                  │  ▲                                    ▲
                 addressee accept │  │ addressee decline                  │
                                  ▼  └────────────────────────────────────┘
                               Accepted
```

`Accepted` is terminal in this release (there is no unfriend transition).

---

## 5. Posts, visibility and images

| ID | Rule | Enforced by |
|----|------|-------------|
| BR-P1 | A post has an author (`user_id`), non-blank content of at most 5,000 characters, optional single image path, `created_at` and `updated_at` (UTC). | APP + DB (`chk_posts_content_length`, `NOT NULL`) |
| BR-P2 | A post belongs either to the newsfeed world (`group_id IS NULL`) **or** to exactly one interest group (`group_id` references `interest_groups`). | DB (FK `fk_posts_group`) + `chk_posts_audience_scope` |
| BR-P3 | A non-group post has a non-null `visibility` ∈ {`Public`, `Friends Only`} (default `Public`). A group post has `group_id IS NOT NULL` and `visibility IS NULL`. Any other combination is rejected by the database. | DB (`chk_posts_audience_scope`, `ENUM`, `DEFAULT`) |
| BR-P4 | The audience of a post is decided **only** by `group_id` and `visibility`; the application never stores an "audience" string anywhere else. | design |
| BR-P5 | Only the author sees Edit and Delete controls and may call `edit_post.php` / `delete_post.php` for the post. Everyone else receives `403`. | APP |
| BR-P6 | Editing a non-group post may change its text, its image, and its visibility. Editing a group post may change its text and image only: its scope stays `group_id` with `visibility = NULL`, whatever the form posts. | APP + DB (CHECK) |
| BR-P7 | Deleting a post removes the row; all of its comments and reactions disappear through `ON DELETE CASCADE`. The application also deletes a previously **uploaded** image file from `uploads/posts/` (bundled seed images under `uploads/seed/` are never deleted). | DB (CASCADE) + APP |
| BR-P8 | Replacing or removing an image deletes the old uploaded file only after the database update succeeds. If the database write fails after a new file was uploaded, the new file is removed again (no orphans on disk). | APP |
| BR-P9 | Content and bio are always rendered through `htmlspecialchars()` (`e()`), so HTML/JavaScript typed by a member is displayed as text. | APP |

### 5.1 Who may see which post

| Post type | Author | Accepted friend of author | Any other logged-in member | Group member | Non-member |
|-----------|:------:|:-------------------------:|:--------------------------:|:------------:|:----------:|
| Non-group `Public` | ✔ | ✔ | ✔ | ✔ | ✔ |
| Non-group `Friends Only` | ✔ | ✔ | ✘ | n/a | n/a |
| Group post (`group_id` set) | ✔ only if still a member of that group | ✔ only if a member | ✘ | ✔ | ✘ |

Legend: ✔ allowed, ✘ denied.

The rule is implemented once in `can_view_post()` and reused by post detail, reactions,
comments, the edit screen and the image endpoint. Feeds and profiles apply the same rule in
SQL so hidden posts are never even returned to the page (see §6 and `docs/technical_report.md`).

### 5.2 Feeds and profile listing rules

| ID | Rule | Enforced by |
|----|------|-------------|
| BR-P10 | **Newsfeed** (`index.php`): non-group posts only, where the post is `Public`, or written by the viewer, or `Friends Only` and the author is an `Accepted` friend of the viewer. Newest first (`created_at DESC, post_id DESC`), 8 per page. Group posts never appear in the newsfeed. | APP (SQL) |
| BR-P11 | The newsfeed's "N posts visible to you" counter uses the same predicate as the page query, so the count and the cards always agree. | APP (SQL) |
| BR-P12 | **Profile** (`profile.php?user_id=…`): non-group posts only. Self sees all own posts; an accepted friend sees the owner's `Public` + `Friends Only` posts; anyone else sees only the owner's `Public` posts. The profile "Posts" stat counts exactly the posts visible to that viewer. | APP (SQL) |
| BR-P13 | **Group feed** (`group.php?id=…`): visible only to members. Non-members see the group's name, description, member count, member list and a Join prompt, but no posts, no composer and no reactions. | APP |
| BR-P14 | A member who leaves a group (or is removed from it) loses access to its feed, but the posts they wrote in the group remain. | design + APP |
| BR-P15 | Requesting `post.php`, `post_image.php`, `react.php`, `add_comment.php` or `edit_post.php` for a post the viewer may not see returns `403`, regardless of whether the post exists. A missing post returns `404` on `post.php`, `post_image.php` and `edit_post.php` (and is reported with a flash message and redirect on `react.php` and `add_comment.php`). | APP |
| BR-P16 | Reactions and comments on a post are allowed to every member who can see that post (no separate restriction). | APP (`can_view_post()`) |

---

## 6. Reactions

| ID | Rule | Enforced by |
|----|------|-------------|
| BR-R1 | Reaction types are exactly `Like`, `Love`, `Insightful`. | DB (`ENUM`) + APP whitelist |
| BR-R2 | A member has **at most one** reaction per post. | DB (PK `(user_id, post_id)`) |
| BR-R3 | Reactions behave as a toggle: no existing reaction → insert ("added"); clicking the same type → delete ("removed"); clicking a different type → switch the existing row ("changed"). | APP (`toggle_reaction()`, transaction + `SELECT ... FOR UPDATE`) |
| BR-R4 | Toggling requires a logged-in viewer who can see the post, a POST request and a valid CSRF token. Invalid reaction types are rejected with a message and write nothing. | APP |
| BR-R5 | The console shows live aggregates: total reactions, a breakdown per type, and whether the viewer's active reaction is set. | APP (SQL aggregates) |

---

## 7. Comments

| ID | Rule | Enforced by |
|----|------|-------------|
| BR-C1 | A comment belongs to exactly one post and one author; content is non-blank and at most 1,000 characters. | DB (`chk_comments_content_length`, FKs) + APP |
| BR-C2 | Only members who can see the post can comment on it. | APP |
| BR-C3 | A member may delete only their own comment. Attempting to delete someone else's returns `403` and leaves the comment intact. | APP |
| BR-C4 | Comments are listed oldest first. | APP |
| BR-C5 | Deleting a post deletes all of its comments; deleting a user deletes their comments. | DB (`ON DELETE CASCADE`) |

---

## 8. Interest groups and membership

| ID | Rule | Enforced by |
|----|------|-------------|
| BR-G1 | A group has a unique name of 3–80 characters (uniqueness is case-insensitive under the column collation), an optional description (≤ 500 characters) and a creator (`created_by`). | DB (`uq_groups_name`, `chk_groups_name_length`, `fk_groups_creator`) + APP |
| BR-G2 | Creating a group inserts the `interest_groups` row and the creator's `group_members` row with `member_role = 'Admin'` and `joined_at = NOW()` **in one transaction**. If either insert fails, neither persists. | APP (transaction) |
| BR-G3 | A duplicate group name is rejected by the `UNIQUE` constraint (error 1062), which the application turns into a form error. | BOTH |
| BR-G4 | Every logged-in member can list all groups with live member counts, see which groups they belong to, and preview any group. | APP |
| BR-G5 | Joining inserts a `group_members` row with `member_role = 'Member'` and `joined_at = NOW()`. Joining twice is harmless and reports that the viewer is already a member. | APP + DB (PK `(group_id, user_id)`) |
| BR-G6 | Only an `Admin` can promote another member of the same group to `Admin`. Promoting a non-member, or someone who is already an `Admin`, changes nothing and explains why. Regular members cannot promote. | APP (transaction + `FOR UPDATE`) |
| BR-G7 | A `Member` may always leave a group. An `Admin` may leave only if at least one other `Admin` remains; the check and the delete happen in one transaction with the admin rows locked. A sole admin attempting to leave is refused with an explanation. | APP (transaction + `FOR UPDATE`) |
| BR-G8 | Leaving a group deletes only the membership row. The member's group posts, comments and reactions are kept. | APP |
| BR-G9 | Group posts can be created, edited and deleted by their author like other posts, but always keep `visibility = NULL` and can only be created while the author is a member of the group. | APP + DB (CHECK) |
| BR-G10 | `interest_groups.created_by` is protected with `ON DELETE RESTRICT`: a user who still created a group cannot be deleted. Every other dependency on a user cascades (see §10). | DB |
| BR-G11 | There is no group deletion, demotion, or member-removal UI in this release. | scope |

Group membership state summary:

| Actor / state | Join | Leave | Promote |
|---------------|------|-------|---------|
| Non-member | → `Member` | no-op message | ✘ |
| Member | no-op ("already a member") | allowed, row deleted | ✘ |
| Admin (another admin exists) | n/a | allowed, row deleted | ✔ for any member |
| Admin (sole admin) | n/a | **refused** ("promote another member first") | ✔ for any member |
| Admin promoting an admin / non-member | — | — | no-op with message |

---

## 9. Scope boundaries (deliberate non-goals)

These are intentional for a one-term database project and keep the rule set small enough to
defend line by line:

- **No unfriend or cancel-request action.** `Accepted` has no outgoing transition, and a
  `Pending` request can only be answered by its addressee. This keeps the friendship state
  machine tiny; the schema would support adding those transitions later without change.
- **No group delete, demote, or kick.** The `ON DELETE CASCADE` rules on groups are still
  exercised by the schema tests (and would apply if a delete were added). The `RESTRICT`
  rule on `created_by` is real and actively prevents deleting group creators.
- **No direct-message or notification system.**
- **Profile photos are public to logged-in members** and served statically from
  `uploads/profiles/`. Post images are private content and are streamed through
  `post_image.php` after a visibility check (see §11).
- **Single reaction per user per post** (no reaction history) — the composite primary key is
  the entire rule.

---

## 10. Referential integrity policy (ON DELETE / ON UPDATE)

All foreign keys use the server default `ON UPDATE RESTRICT` (the parent keys are immutable
surrogate integers, so no update action is ever needed) and one of two deliberately chosen
delete rules:

| Child table → parent | ON DELETE | Why |
|----------------------|-----------|-----|
| `friendships.user_low_id` / `user_high_id` / `requester_id` → `users` | CASCADE | A friendship cannot exist without both participants (or its requester). Removing an account removes its friendship rows. |
| `group_members.group_id` → `interest_groups` | CASCADE | A membership has no meaning without its group. |
| `group_members.user_id` → `users` | CASCADE | A deleted account should not linger as a phantom group member. |
| `posts.user_id` → `users` | CASCADE | Posts are owned by their author. |
| `posts.group_id` → `interest_groups` | CASCADE | A group's feed is part of the group; if the group row is ever deleted its posts go with it. |
| `comments.post_id` → `posts` | CASCADE | Comments are weak entities of a post. |
| `comments.user_id` → `users` | CASCADE | An author's comments go with the author. |
| `reactions.user_id` → `users`, `reactions.post_id` → `posts` | CASCADE | A reaction is a dependent association row; it cannot exist without both endpoints. |
| `interest_groups.created_by` → `users` | **RESTRICT** | A group is a long-lived community asset. Deleting the founder's account must not silently destroy the group (nor fail silently). The database refuses the delete while the user is still recorded as creator. This is the one relationship where "losing the parent" should be an explicit decision, not a side effect. |

The application currently exposes no "delete account" or "delete group" button, so these
rules act as schema-level invariants; they are verified directly in the database tests
(document statistics in `docs/technical_report.md`).

---

## 11. Media and privacy of files

| ID | Rule | Enforced by |
|----|------|-------------|
| BR-M1 | Accepted formats are raster images only: JPEG, PNG, GIF, WebP. SVG is rejected because it can carry scripts. | APP (finfo + whitelist) |
| BR-M2 | Validation checks, in order: PHP upload status → size limit → real MIME type via `finfo` (never the filename or browser-supplied MIME) → `getimagesize()` decode check and dimension limit (≤ 8000 px) → move to a fixed folder under a random 32-hex filename. | APP |
| BR-M3 | Limits: post images ≤ 3 MB, profile photos ≤ 2 MB. | APP constants |
| BR-M4 | Only one image per post; uploading a new one on edit replaces the old one. | APP |
| BR-M5 | **Post images** (both bundled seed images in `uploads/seed/` and uploaded images in `uploads/posts/`) are not directly reachable over HTTP: each folder has a deny-all `.htaccess`. They are streamed only by `post_image.php?id=…`, which requires a logged-in member who passes `can_view_post()` for the owning post. Unauthenticated requests receive `403 Authentication required.`; a member who may not see the post receives `403` even if the post has no image (the endpoint never reveals whether a private post has an image). | APP + Apache `.htaccess` |
| BR-M6 | **Profile photos** in `uploads/profiles/` are served statically (they are public profile content for signed-in members), but that folder's `.htaccess` turns off the PHP engine and denies every script extension (`php`, `phtml`, `phar`, `cgi`, `pl`, `py`, `sh`, …), so an uploaded file can never execute. | Apache `.htaccess` + APP |
| BR-M7 | `config/`, `src/`, `templates/`, `database/`, `docs/` and dotfiles are never served over HTTP (deny-all `.htaccess` per folder and an `<FilesMatch "^\.">` block at the root). Directory listing is disabled. | Apache `.htaccess` |

The schema also stores image references as a relative path inside a fixed prefix, and the
upload helper only accepts a regex-validated relative path before deleting a file, so a
malicious value in the database cannot be used to unlink arbitrary files.

---

## 12. Security and request rules

| ID | Rule | Enforced by |
|----|------|-------------|
| BR-S1 | Every page and action except `login.php`, `register.php` and the guest-facing part of `post_image.php` requires a logged-in session; guests are redirected to `login.php` with a flash message. | APP (`require_login()`) |
| BR-S2 | Every request that changes state (login, register, logout, create/edit/delete post, comment, react, friend actions, group actions, profile edit) must be a `POST` carrying the session's CSRF token. Missing/invalid token → `403` error page ("Session expired"); non-POST on an action script → `405`. | APP |
| BR-S3 | All database access uses PDO prepared statements with native prepares (`ATTR_EMULATE_PREPARES = false`); values are never concatenated into SQL. `LIKE` search escapes `%`, `_` and the escape character so user input is matched literally. | APP |
| BR-S4 | All dynamic output is escaped with `htmlspecialchars()`; every page sends `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN` and `Referrer-Policy`. | APP |
| BR-S5 | Redirect targets supplied by forms (`return_to`) are whitelisted by `safe_return_to()`: only local `page.php?query#anchor` targets are accepted, everything else falls back to a fixed page. This blocks open redirects. | APP |
| BR-S6 | Session cookies are `HttpOnly`, `SameSite=Lax`, and `Secure` on HTTPS; strict session mode is enabled; the session id is regenerated at login and the session is destroyed at logout. | APP |
| BR-S7 | All timestamps are stored and compared in UTC (`SET time_zone = '+00:00'` on the connection, `date_default_timezone_set('UTC')` in PHP); timestamps are `DATETIME` (no 2038 limit, no implicit server-timezone conversion). | APP + DB |
| BR-S8 | The connection and the SQL import script enable strict SQL mode (`STRICT_TRANS_TABLES`, `ERROR_FOR_DIVISION_BY_ZERO`) so invalid ENUM values and over-long data raise errors instead of being silently truncated. | APP + SQL script |

---

## 13. Rule → implementation → test traceability

The end-to-end suite (Apache run: 621 checks, built-in-server run: 607 checks, 0 failures)
exercises every rule group above. Representative traceability:

| Rules | Where implemented | Verified by |
|-------|-------------------|-------------|
| BR-U1…U7 | `register.php`, `login.php`, `logout.php`, `edit_profile.php`, `src/auth.php` | Registration validation, duplicate email/username, generic login error, session replay after logout |
| BR-F1…F5 | `database/connectsphere.sql` CHECKs and PK | Direct SQL inserts expecting errors 4025 (CHECK) and 1062 (duplicate key) |
| BR-F6…F14 | `friend_action.php`, `src/friends.php`, `friends.php`, `profile.php` | Send / duplicate / crossed / accept / decline / re-open / self-request flows; canonical row assertions |
| BR-P1…P9 | `create_post.php`, `edit_post.php`, `delete_post.php`, `src/posts.php`, `src/views.php` | Create/edit/delete, XSS escaping, image replace/remove, cascade tests |
| BR-P10…P16 | `index.php`, `profile.php`, `group.php`, `post.php`, `post_image.php`, `src/posts.php` | Feed sizes for all 8 demo users derived independently in SQL, page contents, 403/404 matrix |
| BR-R1…R5 | `react.php`, `toggle_reaction()` | Toggle add/remove/switch, invalid type, invisible post, DB aggregate display |
| BR-C1…C5 | `add_comment.php`, `delete_comment.php`, `post.php` | Add, delete own, 403 on other's comment, validation, cascade on post delete |
| BR-G1…G11 | `create_group.php`, `group_action.php`, `group.php`, `groups.php`, `src/groups.php` | Join/leave, sole-admin block, promote rules, duplicate name, transaction creation, locked feed |
| BR-M1…M7 | `src/uploads.php`, `post_image.php`, `.htaccess` files | Multipart uploads (PNG accepted; SVG, disguised PHP, oversized rejected), image streaming auth, direct 403 under Apache |
| BR-S1…S8 | `src/helpers.php`, `src/bootstrap.php`, `config/db.php` | Guest redirects, CSRF 403, GET 405, open-redirect cases, security headers, strict-mode ENUM rejection |
