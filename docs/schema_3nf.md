# ConnectSphere — Normalization Analysis (3NF / BCNF)

This document proves that the seven relations in `database/connectsphere.sql` are in
**Third Normal Form (3NF)** and in **Boyce–Codd Normal Form (BCNF)**, and explains the
design decisions that keep them there. It is written so every claim can be checked against
the schema.

---

## 1. Notation and method

- A relation schema is written `R(A, B, C, …)`; a **candidate key** is a minimal set of
  attributes that functionally determines every attribute in `R`.
- `X → Y` means "if two tuples agree on all attributes of `X`, they must agree on all
  attributes of `Y`" (a functional dependency, FD).
- A **superkey** is any attribute set containing a candidate key.
- An attribute is **prime** if it belongs to at least one candidate key.
- Definitions used:

| Normal form | Requirement (for a relation in 1NF) |
|-------------|--------------------------------------|
| **1NF** | Every attribute holds a single atomic value; no repeating groups and no multi-valued attributes. |
| **2NF** | 1NF, and every non-prime attribute is fully functionally dependent on every candidate key (no partial dependency on part of a composite key). |
| **3NF** | 1NF, and for every non-trivial FD `X → A`: either `X` is a superkey, **or** `A` is prime. |
| **BCNF** | 1NF, and for every non-trivial FD `X → A`: `X` is a superkey. |

BCNF implies 3NF, and 3NF implies 2NF. Therefore proving BCNF for a 1NF relation proves
3NF as well. Note that CHECK constraints (`x < y`, ENUM memberships, length rules) restrict
which tuples are legal; they are not functional dependencies unless they force agreement on
another attribute.

---

## 2. First normal form (all relations)

Every column is scalar and stores one value per row:

- `users`: one bio, one profile photo path, one email, one join date.
- `friendships`: one status, one requester, one created-at and one responded-at timestamp.
- `interest_groups`: one name, one description, one creator.
- `group_members`: one role and one join timestamp **per (group, member) pair** — the pair is
  the key, so a member joining several groups produces several rows, not a list in one row.
- `posts`: one content value and at most one `image_path` (the "one image per post" rule is
  a single nullable column, not a comma-separated list).
- `comments`: one content value per comment row.
- `reactions`: one reaction type per `(user_id, post_id)` row.

`ENUM(...)` columns are constrained domains: a row stores exactly **one** label such as
`'Accepted'` or `'Like'`. An ENUM is not a repeating group; it is a string domain with a
fixed allowed set. Likewise `TEXT` content holds one text string even though it may contain
newlines.

No relation contains a set of values in a single column, so all seven are in 1NF.

---

## 3. Functional dependencies per relation

Only semantic FDs are listed. "Only these" is justified by the meaning of the attributes:
none of the descriptive attributes (bio, content, timestamps, counts, text) is unique, and
no combination of descriptive attributes is declared or logically guaranteed unique.

### 3.1 `users`

Attributes: `user_id, username, email, password_hash, bio, profile_photo, join_date`

- `user_id → username, email, password_hash, bio, profile_photo, join_date` (primary key)
- `username → user_id` (and therefore all attributes), because `username` is `UNIQUE NOT NULL`
- `email → user_id` (and therefore all attributes), because `email` is `UNIQUE NOT NULL`

Candidate keys: `{user_id}`, `{username}`, `{email}`. Every determinant is a candidate key
→ **BCNF**.

### 3.2 `friendships`

Attributes: `user_low_id, user_high_id, requester_id, status, created_at, responded_at`

- `{user_low_id, user_high_id} → requester_id, status, created_at, responded_at`

Candidate key: `{user_low_id, user_high_id}`. The only non-trivial FDs have the full pair
(or a superset) as determinant → **BCNF**.

Checks such as `user_low_id < user_high_id`, `requester_id IN (user_low_id, user_high_id)`,
and the `status`/`responded_at` coupling restrict values but do not create new
determinants. In particular, `requester_id` does **not** determine `status`: the same
requester can have several rows with different statuses.

### 3.3 `interest_groups`

Attributes: `group_id, name, description, created_by, created_at`

- `group_id → name, description, created_by, created_at`
- `name → group_id, description, created_by, created_at` (because `name` is `UNIQUE NOT NULL`)

Candidate keys: `{group_id}`, `{name}`. Both determinants are candidate keys → **BCNF**.

### 3.4 `group_members`

Attributes: `group_id, user_id, member_role, joined_at`

- `{group_id, user_id} → member_role, joined_at`

Candidate key: `{group_id, user_id}` → **BCNF**.

The non-key attributes depend on the **whole pair**: the role and join time describe one
user's membership in one group. Neither `group_id` alone nor `user_id` alone determines
them (a group has members with different roles and join dates; a user can hold different
roles in different groups).

### 3.5 `posts`

Attributes: `post_id, user_id, group_id, content, image_path, visibility, created_at, updated_at`

- `post_id → user_id, group_id, content, image_path, visibility, created_at, updated_at`

Candidate key: `{post_id}`. No other attribute is unique, and no combination of the
remaining attributes functionally determines another: authors write many posts, a group
has many posts, and content is arbitrary text. → **BCNF**.

Does `group_id → visibility`? No. `group_id` is `NULL` for all non-group posts, and those
posts can have either `'Public'` or `'Friends Only'` visibility, so two tuples with the same
`group_id` (NULL) can disagree on `visibility`. (Group posts do all have
`visibility IS NULL`, but that is a constraint tying `visibility` to the *scope flag*
`group_id IS NULL`, not a dependency of `visibility` on a particular group id.)
Does `visibility → group_id`? No: `visibility = NULL` occurs with many different
`group_id`s. The CHECK `chk_posts_audience_scope` constrains legal combinations; it does
not make either column redundant.

### 3.6 `comments`

Attributes: `comment_id, post_id, user_id, content, created_at`

- `comment_id → post_id, user_id, content, created_at`

Candidate key: `{comment_id}`. A user can comment many times on the same post at different
times, so `{post_id, user_id}` is not a key and determines nothing on its own beyond the
existence of rows. → **BCNF**.

### 3.7 `reactions`

Attributes: `user_id, post_id, reaction_type, created_at`

- `{user_id, post_id} → reaction_type, created_at`

Candidate key: `{user_id, post_id}`. A user has at most one reaction per post, so the
pair is a key; `reaction_type` is not unique (many users can choose `Like`), and
`created_at` is not guaranteed unique. → **BCNF**.

---

## 4. Summary of the normalization proof

| Relation | Candidate key(s) | Determinants of non-trivial FDs | 2NF | 3NF | BCNF |
|----------|------------------|----------------------------------|:---:|:---:|:----:|
| `users` | `user_id`; `username`; `email` | `user_id`, `username`, `email` (all keys) | ✔ | ✔ | ✔ |
| `friendships` | `(user_low_id, user_high_id)` | the full pair only | ✔ | ✔ | ✔ |
| `interest_groups` | `group_id`; `name` | `group_id`, `name` (both keys) | ✔ | ✔ | ✔ |
| `group_members` | `(group_id, user_id)` | the full pair only | ✔ | ✔ | ✔ |
| `posts` | `post_id` | `post_id` only | ✔ | ✔ | ✔ |
| `comments` | `comment_id` | `comment_id` only | ✔ | ✔ | ✔ |
| `reactions` | `(user_id, post_id)` | the full pair only | ✔ | ✔ | ✔ |

Because every determinant of a non-trivial FD in every relation is a candidate key, each
relation is in BCNF. Consequently every non-prime attribute is fully dependent on every
candidate key (2NF) and no non-prime attribute is transitively dependent on a key (3NF).
The composite-key relations (`friendships`, `group_members`, `reactions`) contain **no
partial dependencies**: every non-key attribute (`status`/timestamps, `member_role`/`joined_at`,
`reaction_type`/`created_at`) describes the pair as a whole.

---

## 5. How the design avoids common normalization mistakes

These are the concrete "bad designs" that were deliberately rejected; each one would break
3NF or create update anomalies.

### 5.1 No duplicated author or group details inside `posts`

A flat table
`posts(post_id, content, author_username, author_email, group_name, visibility, …)` would
contain `post_id → user_id → author_username` (a transitive dependency) and repeated group
names. Updating a username would require touching every post. ConnectSphere stores only
`posts.user_id` and `posts.group_id`; names are retrieved with `JOIN users` and
`LEFT JOIN interest_groups`.

### 5.2 No stored counters (`reaction_count`, `comment_count`, `friend_count`)

Counts are derivable from `reactions`, `comments`, and `friendships`. Storing
`reaction_count` in `posts` would create a dependency on an aggregate of other rows, would
not be a simple FD on `post_id` maintained by the DBMS, and would drift out of sync after a
failed update. Instead every page computes counts live:

```sql
SELECT post_id,
       COUNT(*) AS reaction_count,
       SUM(CASE WHEN reaction_type = 'Like'       THEN 1 ELSE 0 END) AS like_count,
       SUM(CASE WHEN reaction_type = 'Love'       THEN 1 ELSE 0 END) AS love_count,
       SUM(CASE WHEN reaction_type = 'Insightful' THEN 1 ELSE 0 END) AS insightful_count
FROM reactions
GROUP BY post_id
```

and joins that derived table to `posts` (`src/posts.php`). This is also why a post with
many comments **and** many reactions is not multiplied into a cross-product: reactions and
comments are aggregated in **separate** derived tables before being `LEFT JOIN`ed to the
post.

### 5.3 Friendship is not duplicated in two directions

A naive `friendships(user_id, friend_id)` would store both `(1, 2)` and `(2, 1)` (or allow
only one direction and miss lookups from the other side). Besides duplicating the
relationship, the two rows could disagree about `status`. The canonical `(user_low_id,
user_high_id)` row with `requester_id` stores the relationship exactly once.

### 5.4 The addressee is derived, not stored

Storing both `requester_id` and `addressee_id` would introduce a dependency between them
(`requester_id` + the pair determines the addressee) and allow inconsistent rows such as
`requester_id = addressee_id` or a third user as addressee. Since the pair is the key and
`requester_id` must be one of the two, the addressee is simply the other participant:

```sql
IF(requester_id = user_low_id, user_high_id, user_low_id)
```

### 5.5 Group role lives on the membership, not on the user or group

`users.is_admin` would wrongly make one user an admin of every group (or force one user
per group). `interest_groups.admin_id` would allow only one admin per group and would
duplicate the membership fact. `group_members.member_role` records "this user is an Admin
**of this group**", a fact about the M:N relationship.

### 5.6 The associative tables are real relations, not hidden lists

- `group_members(group_id, user_id, member_role, joined_at)` resolves the M:N between
  users and interest groups.
- `reactions(user_id, post_id, reaction_type, created_at)` resolves the M:N between users
  and posts and carries the reaction attributes. The composite primary key enforces at most
  one reaction per user per post, and "toggle" is implemented as insert / update / delete of
  this single row (`toggle_reaction()` in `src/posts.php`, inside a transaction with
  `SELECT … FOR UPDATE`).

### 5.7 `visibility` is NULL for group posts, not `'Public'`

Putting `'Public'` on a group post while `group_id` is set would store a contradictory
fact ("public" and "members only") in one row. The schema instead makes the two scopes
disjoint with `chk_posts_audience_scope`:

```sql
(group_id IS NULL     AND visibility IS NOT NULL)
OR (group_id IS NOT NULL AND visibility IS NULL)
```

The audience rule is therefore total and unambiguous from a single row. The small cost —
`visibility` is nullable and the application passes `NULL` for group posts — buys a
database-enforced invariant instead of an application convention.

### 5.8 Image storage is a path, not a BLOB or a separate media table

Storing binary image data in `posts` would bloat every row and every feed query. Each post
needs at most one image, so a nullable `image_path` in `posts` is a single-valued attribute
already in 1NF. Post images are served through `post_image.php` after the same visibility
check as the post, and uploads are validated for type, size, and dimensions (`src/uploads.php`).

---

## 6. Constraints that complement normalization

Normalization removes redundancy; constraints prevent invalid states that FDs cannot
express. The schema has:

- **7 primary keys** (one per table).
- **12 foreign keys** (all `ON DELETE CASCADE` except `interest_groups.created_by → users`,
  which is `ON DELETE RESTRICT`; all `ON UPDATE RESTRICT`, the server default).
- **3 named UNIQUE constraints**: `uq_users_username`, `uq_users_email`, `uq_groups_name`
  (plus the implicit unique composite primary keys).
- **9 named CHECK constraints**:
  - `chk_users_username_length`, `chk_users_email_shape`
  - `chk_friendships_canonical_order`, `chk_friendships_requester_is_participant`,
    `chk_friendships_response_consistency`
  - `chk_groups_name_length`
  - `chk_posts_content_length`, `chk_posts_audience_scope`
  - `chk_comments_content_length`
- **ENUM domains** for `friendships.status`, `group_members.member_role`,
  `posts.visibility`, and `reactions.reaction_type`.
- **Strict SQL mode** enabled on the connection and during import
  (`STRICT_TRANS_TABLES`, `ERROR_FOR_DIVISION_BY_ZERO`, `NO_ENGINE_SUBSTITUTION`) so an
  invalid ENUM value raises an error instead of silently becoming `''`.

Application-level invariants that need multi-row reasoning live in PHP transactions:
one Admin minimum per group, one friendship row per pair (guaranteed by the PK), and the
reaction toggle. See `docs/business_rules.md` for the complete rule table with enforcement
locations.

---

## 7. Transactional dependencies (not normalization)

Normalization governs which facts live in which relation. Concurrency rules govern how
rows change together:

- Creating a group inserts `interest_groups` and the creator's `Admin` row in
  `group_members` in **one transaction**.
- Leaving a group locks the group's admin rows with `SELECT … FOR UPDATE`, counts admins,
  and deletes the membership only if at least one other admin remains.
- Promoting a member checks the actor's admin role and the target's current membership in
  one transaction.
- Toggling a reaction locks the `(user_id, post_id)` row, then inserts, updates, or deletes
  it so simultaneous clicks cannot create two active reactions or lose an update.
- Friendship transitions lock the canonical pair row with `SELECT … FOR UPDATE` and validate
  the current status before changing it; the composite primary key already makes a second
  row for the same pair impossible.

These guarantees do not weaken the normal-form proof; they protect the invariants that
span multiple rows or multiple statements.
