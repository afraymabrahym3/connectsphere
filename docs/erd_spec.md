# ConnectSphere — ERD Specification

This document is the conceptual and relational specification of the ConnectSphere
database. Machine-readable diagrams live next to it:

| File | Format | How to render |
|------|--------|---------------|
| [`erd.mmd`](erd.mmd) | Mermaid `erDiagram` | Paste into <https://mermaid.live>, open this folder in a GitHub/GitLab Markdown viewer, or run `mmdc -i docs/erd.mmd -o docs/erd.svg` (Mermaid CLI) |
| [`erd.dot`](erd.dot) | Graphviz DOT (crow's-foot tables) | `dot -Tsvg docs/erd.dot -o docs/erd.svg` (Graphviz) |

Both diagrams describe the exact schema created by `database/connectsphere.sql`:
**7 relations, 12 foreign keys, 3 secondary UNIQUE constraints, 9 named CHECK constraints**,
all InnoDB / `utf8mb4` / `utf8mb4_unicode_ci`.

Legend used in both diagrams:

- **PK** primary key, **FK** foreign key, **UK / AK** unique alternate key.
- Crow's-foot: `||` exactly one, `|o` zero or one, `o{` zero or many, `|{` one or many.
- `RESTRICT` on delete means a parent row cannot be deleted while child rows reference it;
  `CASCADE` means child rows are deleted with the parent.

---

## 1. Domain overview

ConnectSphere is a campus social network. The database has to answer four kinds of
questions correctly:

1. **Who is friends with whom?** — a *recursive* many-to-many relationship on `users`
   with a request/accept/decline lifecycle.
2. **What can this member see?** — posts are either public, friends-only, or scoped to an
   interest group; visibility must be enforceable from the data alone.
3. **What is happening on a post?** — comments and three reaction types, with live counts
   and at most one reaction per member per post.
4. **Who belongs to which interest group and with what role?** — many-to-many membership
   carrying `member_role` and `joined_at`.

---

## 2. Entities and attributes

Notation: **bold** = primary key, *italic* = alternate key, `→` = foreign key.
All `DATETIME` values are stored in UTC.

### 2.1 `users` — a registered member

| Attribute | Type | Null | Key / rule |
|-----------|------|------|------------|
| **user_id** | `INT UNSIGNED AUTO_INCREMENT` | no | PK |
| *username* | `VARCHAR(30)` | no | UNIQUE `uq_users_username`; `CHECK` trimmed length ≥ 3; app enforces 3–30 and `[A-Za-z0-9_.]` |
| *email* | `VARCHAR(255)` | no | UNIQUE `uq_users_email`; `CHECK` shape `LIKE '%_@_%._%'`; never shown to other members |
| password_hash | `VARCHAR(255)` | no | bcrypt digest from `password_hash()` |
| bio | `VARCHAR(500)` | yes | profile text |
| profile_photo | `VARCHAR(255)` | yes | relative path `uploads/profiles/<32hex>.<ext>` |
| join_date | `DATETIME` | no | `DEFAULT CURRENT_TIMESTAMP` |

Candidate keys: `{user_id}`, `{username}`, `{email}`.

### 2.2 `friendships` — one row per unordered pair of members (recursive M:N)

| Attribute | Type | Null | Key / rule |
|-----------|------|------|------------|
| **user_low_id** | `INT UNSIGNED` | no | PK, FK → `users.user_id` `ON DELETE CASCADE`; must be the smaller id |
| **user_high_id** | `INT UNSIGNED` | no | PK, FK → `users.user_id` `ON DELETE CASCADE`; must be the larger id |
| requester_id | `INT UNSIGNED` | no | FK → `users.user_id` `ON DELETE CASCADE`; must equal one of the two participants |
| status | `ENUM('Pending','Accepted','Declined')` | no | `DEFAULT 'Pending'` |
| created_at | `DATETIME` | no | `DEFAULT CURRENT_TIMESTAMP` (when the current request cycle started) |
| responded_at | `DATETIME` | yes | `NULL` while `Pending`; `NOT NULL` once `Accepted` or `Declined` |

Named constraints:

- `chk_friendships_canonical_order`: `user_low_id < user_high_id` — forbids self-friendship
  and the reversed duplicate `(B, A)` of `(A, B)`.
- `chk_friendships_requester_is_participant`: `requester_id = user_low_id OR requester_id = user_high_id`.
- `chk_friendships_response_consistency`:
  `(status = 'Pending' AND responded_at IS NULL) OR (status IN ('Accepted','Declined') AND responded_at IS NOT NULL)`.

Candidate key: `{user_low_id, user_high_id}`. The row is the relationship itself; there is no
surrogate `friendship_id`.

### 2.3 `interest_groups` — a topic space with a members-only feed

| Attribute | Type | Null | Key / rule |
|-----------|------|------|------------|
| **group_id** | `INT UNSIGNED AUTO_INCREMENT` | no | PK |
| *name* | `VARCHAR(80)` | no | UNIQUE `uq_groups_name` (case-insensitive under collation); `CHECK` trimmed length ≥ 3 |
| description | `VARCHAR(500)` | yes | optional text |
| created_by | `INT UNSIGNED` | no | FK → `users.user_id` **`ON DELETE RESTRICT`** |
| created_at | `DATETIME` | no | `DEFAULT CURRENT_TIMESTAMP` |

Candidate keys: `{group_id}`, `{name}`. The table is named `interest_groups` because
`GROUPS` is a reserved word in MySQL 8.

### 2.4 `group_members` — M:N membership with role and join time

| Attribute | Type | Null | Key / rule |
|-----------|------|------|------------|
| **group_id** | `INT UNSIGNED` | no | PK, FK → `interest_groups.group_id` `ON DELETE CASCADE` |
| **user_id** | `INT UNSIGNED` | no | PK, FK → `users.user_id` `ON DELETE CASCADE` |
| member_role | `ENUM('Admin','Member')` | no | `DEFAULT 'Member'` |
| joined_at | `DATETIME` | no | `DEFAULT CURRENT_TIMESTAMP` |

Candidate key: `{group_id, user_id}`. The creator receives an `Admin` row in the same
transaction as the group insert.

### 2.5 `posts` — an authored post, optionally scoped to one group

| Attribute | Type | Null | Key / rule |
|-----------|------|------|------------|
| **post_id** | `INT UNSIGNED AUTO_INCREMENT` | no | PK |
| user_id | `INT UNSIGNED` | no | FK → `users.user_id` `ON DELETE CASCADE` (author) |
| group_id | `INT UNSIGNED` | yes | FK → `interest_groups.group_id` `ON DELETE CASCADE`; `NULL` = newsfeed/profile post, non-`NULL` = group post |
| content | `TEXT` | no | `CHECK` 1–5,000 visible characters |
| image_path | `VARCHAR(255)` | yes | at most one image: `uploads/seed/...` or `uploads/posts/<32hex>.<ext>` |
| visibility | `ENUM('Public','Friends Only')` | yes | `DEFAULT 'Public'`; non-`NULL` iff `group_id IS NULL` |
| created_at | `DATETIME` | no | `DEFAULT CURRENT_TIMESTAMP` |
| updated_at | `DATETIME` | no | `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Named constraints:

- `chk_posts_content_length`: after replacing `\r`, `\n`, `\t` with spaces, the trimmed
  content has `CHAR_LENGTH` between 1 and 5,000. (Comments use the same whitespace-safe
  pattern with a 1–1,000 bound: `chk_comments_content_length`.)
- `chk_posts_audience_scope`:
  `(group_id IS NULL AND visibility IS NOT NULL) OR (group_id IS NOT NULL AND visibility IS NULL)`.

Why `visibility` is nullable: a group post's audience is **the group itself**, not a second
visibility level. Storing `Public` on a group post would be a contradictory fact ("public"
vs. "members only"). Nulling `visibility` for group posts makes the audience rule total and
mutually exclusive, and the CHECK constraint rejects any row that mixes the two scopes.
For non-group posts the column defaults to `'Public'` when omitted.

Candidate key: `{post_id}`. One post has exactly one author and zero or one group.

### 2.6 `comments` — a comment on a post

| Attribute | Type | Null | Key / rule |
|-----------|------|------|------------|
| **comment_id** | `INT UNSIGNED AUTO_INCREMENT` | no | PK |
| post_id | `INT UNSIGNED` | no | FK → `posts.post_id` `ON DELETE CASCADE` |
| user_id | `INT UNSIGNED` | no | FK → `users.user_id` `ON DELETE CASCADE` (author) |
| content | `TEXT` | no | `CHECK` 1–1,000 visible characters (`chk_comments_content_length`) |
| created_at | `DATETIME` | no | `DEFAULT CURRENT_TIMESTAMP` |

Candidate key: `{comment_id}`. A comment cannot exist without both its post and its author.

### 2.7 `reactions` — one reaction per member per post (M:N between users and posts)

| Attribute | Type | Null | Key / rule |
|-----------|------|------|------------|
| **user_id** | `INT UNSIGNED` | no | PK, FK → `users.user_id` `ON DELETE CASCADE` |
| **post_id** | `INT UNSIGNED` | no | PK, FK → `posts.post_id` `ON DELETE CASCADE` |
| reaction_type | `ENUM('Like','Love','Insightful')` | no | required |
| created_at | `DATETIME` | no | `DEFAULT CURRENT_TIMESTAMP` |

Candidate key: `{user_id, post_id}`. The composite primary key *is* the "at most one
reaction per user per post" business rule. Changing a reaction updates `reaction_type`;
removing it deletes the row.

---

## 3. Relationships and cardinalities

| # | Parent → Child | Cardinality | Participation | FK column(s) | ON DELETE |
|---|----------------|-------------|---------------|--------------|-----------|
| R1 | `users` → `friendships` (low participant) | 1 : 0..N | partial on both sides | `user_low_id` | CASCADE |
| R2 | `users` → `friendships` (high participant) | 1 : 0..N | partial on both sides | `user_high_id` | CASCADE |
| R3 | `users` → `friendships` (requester) | 1 : 0..N | partial on both sides | `requester_id` | CASCADE |
| R4 | `users` → `interest_groups` (creator) | 1 : 0..N | partial on child (`created_by NOT NULL`), optional on parent | `created_by` | **RESTRICT** |
| R5 | `interest_groups` → `group_members` | 1 : 0..N | partial on both sides | `group_id` | CASCADE |
| R6 | `users` → `group_members` | 1 : 0..N | partial on both sides | `user_id` | CASCADE |
| R7 | `users` → `posts` (author) | 1 : 0..N | partial on both sides | `user_id` | CASCADE |
| R8 | `interest_groups` → `posts` (scope) | 0..1 : 0..N | optional on both sides | `group_id` (nullable) | CASCADE |
| R9 | `users` → `comments` (author) | 1 : 0..N | partial on both sides | `user_id` | CASCADE |
| R10 | `posts` → `comments` | 1 : 0..N | partial on both sides | `post_id` | CASCADE |
| R11 | `users` → `reactions` | 1 : 0..N | partial on both sides | `user_id` | CASCADE |
| R12 | `posts` → `reactions` | 1 : 0..N | partial on both sides | `post_id` | CASCADE |

### 3.1 Recursive friendship relationship

A friendship is a **recursive many-to-many** relationship on `users`: one user can be
friends with many users, and every friendship involves two users. A plain associative
table `(user_a, user_b)` would store each friendship twice (or risk reversed duplicates),
and a self-referencing one-column FK cannot capture the pair.

Instead, `friendships` is an associative entity whose composite primary key is the
canonicalised unordered pair `(user_low_id, user_high_id)`:

- exactly **one row** represents the relationship, no matter who sent the request;
- `user_low_id < user_high_id` is a database CHECK, so `(5, 3)` and `(3, 3)` are impossible;
- `requester_id` records the sender (it equals one of the two key columns, also a CHECK);
- the **addressee is derived** as `IF(requester_id = user_low_id, user_high_id, user_low_id)`
  — it is never stored, so it cannot disagree with `requester_id`.

In crow's-foot terms the same `users` entity participates three times: as low participant,
as high participant, and as requester. In the diagrams these are three labelled edges
between `users` and `friendships`; in SQL they are three separate foreign keys.

The **recursive query** pattern appears in every friendship lookup (`src/friends.php`).
For example, the accepted-friends list joins each `friendships` row to the *other*
participant using `IF(f.user_low_id = ?, f.user_high_id, f.user_low_id)`, and feed
visibility joins on

```sql
LEFT JOIN friendships f
  ON f.status = 'Accepted'
 AND f.user_low_id  = LEAST(p.user_id, :viewer)
 AND f.user_high_id = GREATEST(p.user_id, :viewer)
```

so one canonical row answers "are these two users accepted friends?" in either direction.

### 3.2 Group membership and roles

`group_members` resolves the M:N relationship between `users` and `interest_groups`.
Its non-key attributes describe the relationship, not either entity: a member's role
(`Admin`/`Member`) and the date they joined. The same user can be an `Admin` in one group
and a `Member` in another because role lives on the membership row.

Application-level invariant (not expressible as a simple row CHECK): every group must
keep at least one `Admin`. `create_group.php` inserts the creator as `Admin` in one
transaction, `group_action.php` refuses when the sole admin tries to leave, and promotion
updates an existing member's `member_role` inside a locking transaction.

### 3.3 The posts ↔ interest_groups optional relationship

`posts.group_id` is nullable, giving a `0..1 : 0..N` relationship: a post belongs to zero
or one group; a group has zero or many posts. The `chk_posts_audience_scope` CHECK couples
this nullable FK to `visibility` so the two possible post worlds are cleanly separated:

```
newsfeed / profile post : group_id IS NULL,     visibility IN ('Public','Friends Only')
group post               : group_id IS NOT NULL, visibility IS NULL
```

---

## 4. Relational schema summary

```text
users(user_id PK, username AK, email AK, password_hash, bio, profile_photo, join_date)

friendships(user_low_id PK/FK→users, user_high_id PK/FK→users, requester_id FK→users,
            status, created_at, responded_at)
  PK(user_low_id, user_high_id)
  CHECK user_low_id < user_high_id
  CHECK requester_id IN (user_low_id, user_high_id)
  CHECK (status='Pending') = (responded_at IS NULL)

interest_groups(group_id PK, name AK, description, created_by FK→users, created_at)

group_members(group_id PK/FK→interest_groups, user_id PK/FK→users, member_role, joined_at)
  PK(group_id, user_id)

posts(post_id PK, user_id FK→users, group_id FK→interest_groups NULL, content,
      image_path, visibility, created_at, updated_at)
  CHECK (group_id IS NULL AND visibility IS NOT NULL)
     OR (group_id IS NOT NULL AND visibility IS NULL)

comments(comment_id PK, post_id FK→posts, user_id FK→users, content, created_at)

reactions(user_id PK/FK→users, post_id PK/FK→posts, reaction_type, created_at)
  PK(user_id, post_id)
```

`ON DELETE`: every FK is `CASCADE` except `interest_groups.created_by → users` which is
`RESTRICT`. All FKs keep the default `ON UPDATE RESTRICT`; the surrogate keys never change.

---

## 5. Indexes and why they exist

| Table | Index | Columns | Purpose |
|-------|-------|---------|---------|
| `users` | `PRIMARY` | `user_id` | surrogate PK |
| `users` | `uq_users_username` | `username` | login + uniqueness |
| `users` | `uq_users_email` | `email` | login + uniqueness |
| `friendships` | `PRIMARY` | `user_low_id, user_high_id` | one row per pair; lookups by low id |
| `friendships` | `idx_friendships_high` | `user_high_id, user_low_id` | lookups by the high participant (covering for the pair) |
| `friendships` | `idx_friendships_requester` | `requester_id` | FK support + outgoing request queries |
| `friendships` | `idx_friendships_status` | `status` | pending/incoming lists |
| `interest_groups` | `PRIMARY` / `uq_groups_name` | `group_id` / `name` | PK + unique name |
| `interest_groups` | `idx_groups_created_by` | `created_by` | FK support for RESTRICT checks |
| `group_members` | `PRIMARY` | `group_id, user_id` | one membership per pair |
| `group_members` | `idx_group_members_user` | `user_id` | "my groups" lookups |
| `group_members` | `idx_group_members_role` | `group_id, member_role` | admin counts / ordering |
| `posts` | `PRIMARY` | `post_id` | PK |
| `posts` | `idx_posts_user_created` | `user_id, created_at` | profile posts, newest first |
| `posts` | `idx_posts_group_created` | `group_id, created_at` | group feed, newest first |
| `posts` | `idx_posts_feed` | `group_id, visibility, created_at` | newsfeed filter/order |
| `comments` | `PRIMARY` | `comment_id` | PK |
| `comments` | `idx_comments_post_created` | `post_id, created_at` | comments per post, oldest first |
| `comments` | `idx_comments_user` | `user_id` | FK support / user's comments |
| `reactions` | `PRIMARY` | `user_id, post_id` | one reaction per user per post; viewer-reaction lookup |
| `reactions` | `idx_reactions_post_type` | `post_id, reaction_type` | per-post counts and type breakdown |

InnoDB automatically creates indexes for foreign keys when no suitable index exists; the
explicit secondary indexes above cover both FK checks and the app's access paths.

---

## 6. Deletion behavior map

```
users ──CASCADE──► friendships (all three FKs)
users ──CASCADE──► group_members
users ──CASCADE──► posts ──CASCADE──► comments
                         └──CASCADE──► reactions
users ──CASCADE──► comments
users ──CASCADE──► reactions
interest_groups ──CASCADE──► group_members
interest_groups ──CASCADE──► posts
users ◄──RESTRICT── interest_groups.created_by
```

- Deleting a **post** removes its comments and reactions automatically.
- Deleting a **group** (no UI, schema-level behavior) removes its memberships and posts
  (and, transitively, those posts' comments and reactions).
- Deleting a **user** removes their friendships, memberships, posts, comments, and
  reactions — but is **blocked** if they created any interest group, because
  `interest_groups.created_by` is `ON DELETE RESTRICT`. In the seed data, user 3
  (`marcus_chen`) created group 1; `DELETE FROM users WHERE user_id = 3` fails with
  error 1451. This is verified directly in the database tests.

---

## 7. Derived data (computed, not stored)

To keep the schema in 3NF there are **no** `reaction_count`, `comment_count`, or
`friend_count` columns. Counts are computed live with `COUNT` / `SUM(CASE …)` / `GROUP BY`
over pre-aggregated derived tables and `LEFT JOIN`ed to `posts` (see
`docs/schema_3nf.md` §5 and `docs/technical_report.md` §4).

---

## 8. Seed data profile

After importing `database/connectsphere.sql`:

| Table | Rows | Notes |
|-------|-----:|-------|
| `users` | 8 | demo password for all: `Password123!` |
| `friendships` | 13 | 8 Accepted, 4 Pending, 1 Declined |
| `interest_groups` | 5 | groups 1–5 were created by Marcus, Alex, Hana, Sofia, and David respectively |
| `group_members` | 19 | at least one Admin per group |
| `posts` | 22 | 15 newsfeed/profile posts (10 Public + 5 Friends Only) and 7 group posts |
| `comments` | 46 | every commenter can see the target post |
| `reactions` | 78 | at most one per (user, post) by PK |

Seed accounts: `alex_morgan`, `priya_sharma`, `marcus_chen`, `sofia_ramirez`,
`david_okafor`, `hana_sato`, `liam_patel`, `emma_wilson`; emails follow
`<first_name>@connectsphere.test`.
