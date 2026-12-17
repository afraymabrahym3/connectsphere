# ConnectSphere

A Facebook-inspired campus social network built for an **Introduction to Database Systems**
bonus project. ConnectSphere combines a normalized, constraint-rich relational schema with a
complete server-rendered PHP application:

- accounts, login, profiles and profile photos;
- mutual friendships with a request / accept / decline workflow (canonical one-row-per-pair model);
- posts with optional images and `Public` / `Friends Only` visibility;
- comments and three toggleable reactions (`Like`, `Love`, `Insightful`) with live counts;
- interest groups with `Admin` / `Member` roles, members-only feeds, and join / leave / promote rules.

The database is the centerpiece: **7 tables in 3NF/BCNF**, 12 foreign keys, 9 named CHECK
constraints, strict SQL mode, transactional invariants, and live aggregate queries.

---

## 1. Project contents

```text
.
├── README.md                       ← this file
├── database/
│   └── connectsphere.sql           ← complete DDL + seed data (import this)
├── docs/
│   ├── business_rules.md           ← every rule and where it is enforced
│   ├── erd_spec.md                 ← entities, relationships, constraints
│   ├── erd.mmd                     ← Mermaid ER diagram
│   ├── erd.dot                     ← Graphviz ER diagram (crow's-foot tables)
│   ├── schema_3nf.md               ← formal 3NF/BCNF normalization proof
│   └── technical_report.md         ← implementation, security, test results, defense notes
├── config/db.php                   ← PDO connection settings (UTC + strict mode)
├── src/                            ← query helpers, auth, uploads, view builders
├── templates/                      ← header, footer, error pages
├── assets/                         ← CSS, JS, favicon
├── uploads/
│   ├── seed/                       ← 5 bundled post images (served only via post_image.php)
│   ├── posts/                      ← uploaded post images (served only via post_image.php)
│   └── profiles/                   ← uploaded profile photos (static, scripts disabled)
├── *.php                           ← pages and form action scripts
└── .htaccess files                 ← Apache hardening (deny internals, private uploads, scripts)
```

All internal folders (`config/`, `src/`, `templates/`, `database/`, `docs/`) ship with
deny-all `.htaccess` files. `uploads/posts/` and `uploads/seed/` are also deny-all; post
images are streamed by `post_image.php` after a visibility check.

---

## 2. Requirements

- **XAMPP** with Apache 2.4, PHP 8.x (verified on PHP 8.3.36), and MySQL/MariaDB
  (verified on MariaDB 10.4.32; SQL is MySQL 8 compatible).
- PHP extensions: `pdo`, `pdo_mysql`, `fileinfo`, `mbstring`, `openssl` (all enabled in a
  stock XAMPP PHP build). No Composer, no Node, no build step.
- A modern browser.
- Apache must have `AllowOverride All` for the project directory so the `.htaccess` files
  take effect. XAMPP's default `httpd.conf` already sets this for `D:/xampp/htdocs`.

> **Use Apache for the real demo.** PHP's built-in server ignores `.htaccess` files, so
> private post images and internal folders would not be blocked there. Apache is required
> to demonstrate `.htaccess` enforcement.

---

## 3. XAMPP setup (step by step)

### 3.1 Start services

Open **XAMPP Control Panel** and start **Apache** and **MySQL**. (Or start
`D:\xampp\apache\bin\httpd.exe` and `D:\xampp\mysql\bin\mysqld.exe` manually.)

### 3.2 Place the project in `htdocs`

Copy the project folder to:

```text
D:\xampp\htdocs\connectsphere
```

You can also use a directory junction (run in PowerShell as Administrator):

```powershell
New-Item -ItemType Junction -Path 'D:\xampp\htdocs\connectsphere' -Target 'D:\Bouns db project'
```

The app uses only relative links/redirects and works at the web root or under
`/connectsphere/`.

### 3.3 Create and seed the database

**Option A — phpMyAdmin**

1. Open <http://localhost/phpmyadmin>.
2. Click **Import**, choose `database/connectsphere.sql`, and click **Go**.
   The script creates the `connectsphere` database itself if it does not exist.

**Option B — command line (recommended)**

```powershell
& 'D:\xampp\mysql\bin\mysql.exe' -h 127.0.0.1 -P 3306 -u root --default-character-set=utf8mb4 -e "source D:/xampp/htdocs/connectsphere/database/connectsphere.sql"
```

After import you should have:

| Table | Rows |
|-------|-----:|
| `users` | 8 |
| `friendships` | 13 (8 Accepted, 4 Pending, 1 Declined) |
| `interest_groups` | 5 |
| `group_members` | 19 |
| `posts` | 22 (15 non-group + 7 group posts) |
| `comments` | 46 |
| `reactions` | 78 |

> **Warning:** Re-importing `connectsphere.sql` drops and recreates all ConnectSphere tables.
> All demo data returns to its original state. Files uploaded to `uploads/posts/` and
> `uploads/profiles/` are not removed by the import; delete those manually if you want a
> completely clean slate (keep the `.htaccess` files).

### 3.4 Check the database connection

The defaults are in `config/db.php`:

```text
host: 127.0.0.1   port: 3306   database: connectsphere   user: root   password: (empty)
```

If your MySQL/MariaDB differs, either edit `config/db.php` or set environment variables before
starting Apache:

```text
CONNECTSPHERE_DB_HOST, CONNECTSPHERE_DB_PORT, CONNECTSPHERE_DB_NAME,
CONNECTSPHERE_DB_USER, CONNECTSPHERE_DB_PASS
```

`config/db.php` also sets `SET time_zone = '+00:00'` and enables strict SQL mode for the
connection, so invalid ENUM values and bad lengths fail loudly.

### 3.5 Open the app

- Under Apache: <http://localhost/connectsphere/login.php>
- If you placed the files directly in `htdocs` instead of a subfolder:
  <http://localhost/login.php>

### 3.6 Optional: run without Apache (quick development check)

From the project root:

```powershell
& 'D:\xampp\php\php.exe' -S 127.0.0.1:8000 -t .
```

Then open <http://127.0.0.1:8000/login.php>. This is convenient for trying features, but
remember that `.htaccess` protection and direct-file blocking only work under Apache.

---

## 4. Demo accounts

Every seed account uses the password:

```text
Password123!
```

| User id | Username | Email | Notes |
|--------:|----------|-------|-------|
| 1 | `alex_morgan` | `alex@connectsphere.test` | Creator/admin of Web Dev & Databases; has incoming friend requests; visible feed: 13 posts |
| 2 | `priya_sharma` | `priya@connectsphere.test` | Friends with Alex, Sofia, Hana; visible feed: 13 |
| 3 | `marcus_chen` | `marcus@connectsphere.test` | Creator/admin of Campus Photography Club; deleting this user is blocked by **RESTRICT**; visible feed: 13 |
| 4 | `sofia_ramirez` | `sofia@connectsphere.test` | Creator/admin of Study Sprint Society; visible feed: 12 |
| 5 | `david_okafor` | `david@connectsphere.test` | Creator/admin of Intramural Football; visible feed: 11 |
| 6 | `hana_sato` | `hana@connectsphere.test` | Creator/admin of Campus Garden Collective; visible feed: 14 |
| 7 | `liam_patel` | `liam@connectsphere.test` | Pending requests with Hana; declined pair with Priya (can be re-opened); visible feed: 10 |
| 8 | `emma_wilson` | `emma@connectsphere.test` | Accepted friend of Hana and Priya; visible feed: 12 |

A newly registered account with no friends sees exactly **10** Public non-group posts.

Suggested demo path: log in as `alex_morgan` → browse the newsfeed → open a post and toggle
reactions / add a comment → check **Friends → Requests** → open **Groups** → preview a group
you are not in (locked feed) → join it and post inside → view a profile as a friend vs. a
non-friend.

---

## 5. Feature tour

| Area | What to try |
|------|-------------|
| **Authentication** | Register a new account; try duplicate username/email, weak password, mismatched confirmation. Log out and log back in with username or email. |
| **Newsfeed** | 8 posts per page, newest first. Alex sees Public posts, own posts, and Friends Only posts from accepted friends. Toggle reactions and watch counts/chips/active button update. |
| **Posts** | Create a Public or Friends Only post with an optional JPEG/PNG/GIF/WebP image. Edit your own post (text, visibility for non-group posts, image replace/remove) or delete it. Edit/delete icons appear only on your own posts. |
| **Comments** | Open a post, add a comment, delete your own comment. Trying to delete someone else's comment returns 403. |
| **Profiles** | Compare `profile.php?user_id=3` as Marcus (self), as Alex (accepted friend) vs. as Liam (non-friend): post counts and visible posts differ according to privacy. Edit bio and profile photo. |
| **Friends** | As Alex, open **Friends → Requests** (incoming from David and Emma), accept/decline; send a request to someone new; try sending again or sending a crossed request; re-open a declined pair as Priya with Liam. Search in **Find people** using `%` or `_` to see literal matching. |
| **Groups** | Browse all groups and My groups; open a group you are not a member of (e.g. Intramural Football as Alex) to see the preview + locked feed; join, post, react, comment; as an admin promote a member; verify the sole admin cannot leave until another admin is promoted; create a new group (duplicate names are rejected case-insensitively). |
| **Images & privacy** | View a Friends Only image post in the feed; copy its `post_image.php?id=…` URL and request it as a guest (403) or as a non-friend who cannot see the post (403). Direct `uploads/seed/…` or `uploads/posts/…` URLs return 403 under Apache. |
| **Errors & security** | Visit `nope.php` (404), submit a form with a missing CSRF token via dev tools/HTTP client (403 "Session expired"), or send a GET to a POST-only action (405). |

---

## 6. Screenshot checklist

Capture these screens for the submission/report. Save them under `docs/screenshots/` (create
the folder; the app does not require it to run). Each item lists the page, a suggested
filename, and what must be visible.

| # | Screenshot | Suggested file | Must show |
|---|------------|----------------|-----------|
| 1 | Login page | `01-login.png` | Split auth layout, ConnectSphere brand, login form, demo-account quick-fill box, "Create an account" link |
| 2 | Registration validation | `02-register-validation.png` | At least one inline validation error (e.g. password too short or duplicate username) proving server-side validation |
| 3 | Newsfeed (Alex) | `03-newsfeed.png` | Top bar with pending-request badge, left profile/shortcuts, composer with visibility selector, post cards with live reaction/comment counts, right sidebar suggestions/groups, "13 posts visible to you" |
| 4 | Second feed page | `04-newsfeed-page2.png` | Pagination controls and older posts (5 cards on page 2 for Alex) |
| 5 | Post detail + reactions | `05-post-detail.png` | Full post, image, reaction buttons with one active state, reaction breakdown chips, comments oldest-first, comment form |
| 6 | Post with Friends Only badge | `06-friends-only-post.png` | A Friends Only post card with the lock badge, visible to a friend; optionally side-by-side with the same profile as a non-friend where it is absent |
| 7 | Create post with image | `07-create-post-image.png` | Composer filled in with an attached image filename/preview and visibility selected |
| 8 | Post after publishing | `08-post-published.png` | New post at the top of the feed with the image rendered via `post_image.php?id=…` and live metrics |
| 9 | Edit post | `09-edit-post.png` | Author's edit form with current text, current photo preview, replace/remove controls, Save button |
| 10 | Own vs. others' controls | `10-owner-controls.png` | Post card showing edit/delete icons only on the viewer's own post (and absent on another author's post) |
| 11 | Profile (self) | `11-profile-self.png` | Profile header, bio, join date, stats (posts/friends/groups), "Edit profile" button, all own non-group posts including Friends Only |
| 12 | Profile (friend) | `12-profile-friend.png` | Another user's profile with "Friends" badge and both Public and Friends Only posts |
| 13 | Profile (non-friend) | `13-profile-nonfriend.png` | Another user's profile with "Add friend" button and only Public posts |
| 14 | Edit profile | `14-edit-profile.png` | Bio textarea, profile photo upload/preview, read-only username/email/join date, photo safety notes |
| 15 | Friends hub | `15-friends-hub.png` | Tabs with counts (My friends, Requests, Sent, Find people), friend list with profile links |
| 16 | Incoming requests | `16-friend-requests.png` | Accept/Decline forms on incoming pending requests |
| 17 | Find people search | `17-find-people.png` | Search results for a username query with Add friend / Request sent / Accept / Friends status badges |
| 18 | Groups list | `18-groups.png` | All groups with member counts, creator, "Joined" or "Join" button, "Create a group" button |
| 19 | Group preview (non-member) | `19-group-locked.png` | Group hero + member list, Join button, and the locked feed message (no composer, no posts) |
| 20 | Group feed (member) | `20-group-feed.png` | Group composer ("Post to group", no visibility selector), group posts with "Group only" badge and group chip |
| 21 | Group admin controls | `21-group-admin.png` | Admin badge, Promote to admin buttons on member rows, member list, sole-admin hint if applicable |
| 22 | Create group | `22-create-group.png` | Create group form with name/description and the "How groups work" sidebar |
| 23 | Database schema (ERD) | `23-erd.png` | Rendered `docs/erd.mmd` or `docs/erd.dot` showing the 7 tables and relationships |
| 24 | phpMyAdmin structure | `24-phpmyadmin-structure.png` | `connectsphere` tables and row counts, or the `posts` table structure showing constraints/ENUM |
| 25 | SQL constraint proof | `25-sql-restrict.png` | Optional: phpMyAdmin/CLI showing `DELETE FROM users WHERE user_id = 3` failing with error 1451 (RESTRICT) or a CHECK violation |
| 26 | 403 error page | `26-error-403.png` | Styled "Not allowed"/"Session expired" error page |
| 27 | 404 error page | `27-error-404.png` | Styled "Page not found" error page |
| 28 | Mobile / responsive view | `28-mobile-feed.png` | Newsfeed at a narrow width (~390 px) showing the responsive single-column layout |

**Suggested order for the live demo:** login → feed → post detail/reactions/comments → create
post with image → profile privacy comparison → friends request flow → group preview, join,
post, promote, leave rule → ERD/SQL proof → security checks (guest redirect, private image
403, direct uploads 403).

---

## 7. Verification and test evidence

An automated end-to-end harness (PHP CLI HTTP client, no curl extension, manual multipart
uploads and session cookies) exercised the running application and direct SQL assertions
inside rolled-back transactions:

| Run | Base URL | Result |
|-----|----------|--------|
| PHP built-in server | `http://127.0.0.1:8000/` | **607 passed, 0 failed**, no PHP warnings/notices/fatal errors |
| Apache 2.4 (XAMPP) | `http://127.0.0.1/connectsphere/` | **621 passed, 0 failed**, no PHP warnings/notices/fatal errors |

The Apache run includes real `.htaccess` enforcement checks (403 on `config/`, `src/`,
`templates/`, `database/`, `docs/`, `uploads/posts/`, `uploads/seed/`, dotfiles, and directory
listing; correct MIME types for CSS/SVG). Database constraints were verified directly in SQL:
CHECK (4025), duplicate key (1062), invalid ENUM under strict mode (1265), missing parent FK
(1452), and `ON DELETE RESTRICT` blocking deletion of group creator user 3 (1451), plus
CASCADE behavior on posts and users.

Full test coverage, bug-fix history, and defense notes are in
[`docs/technical_report.md`](docs/technical_report.md). Rule-to-test traceability is in
[`docs/business_rules.md`](docs/business_rules.md) §13.

To verify schema constraints yourself in MySQL CLI:

```powershell
# Should fail with ERROR 1451 (cannot delete parent row): user 3 created group 1
& 'D:\xampp\mysql\bin\mysql.exe' -h 127.0.0.1 -u root connectsphere -e "DELETE FROM users WHERE user_id = 3;"

# Should fail with ERROR 4025 (CHECK constraint): reversed/self friendship
& 'D:\xampp\mysql\bin\mysql.exe' -h 127.0.0.1 -u root connectsphere -e "INSERT INTO friendships (user_low_id, user_high_id, requester_id) VALUES (6, 6, 6);"

# After either test, simply re-import if needed; both statements fail atomically.
```

---

## 8. Documentation map

| Document | Contents |
|----------|----------|
| [`docs/business_rules.md`](docs/business_rules.md) | All business rules (accounts, friendships, posts/privacy, reactions, comments, groups, media, security) with enforcement locus (DB / APP / BOTH) and state machines |
| [`docs/erd_spec.md`](docs/erd_spec.md) | Entity/attribute tables, relationships and cardinalities, canonical recursive friendship explanation, relational schema, index rationale, deletion map, seed profile |
| [`docs/erd.mmd`](docs/erd.mmd) | Mermaid `erDiagram` source — paste into <https://mermaid.live> or render with Mermaid CLI |
| [`docs/erd.dot`](docs/erd.dot) | Graphviz DOT source with crow's-foot tables — `dot -Tsvg docs/erd.dot -o docs/erd.svg` |
| [`docs/schema_3nf.md`](docs/schema_3nf.md) | 1NF/2NF/3NF/BCNF proofs for all 7 relations, candidate keys, FDs, rejected denormalized designs, constraints and transaction dependencies |
| [`docs/technical_report.md`](docs/technical_report.md) | Architecture, SQL implementation, transactions, security, uploads, UI, testing results, known limitations, defense Q&A |
| [`database/connectsphere.sql`](database/connectsphere.sql) | Complete DDL + seed data; source of truth for the schema |

---

## 9. Troubleshooting

| Symptom | Cause / fix |
|---------|-------------|
| "Database connection failed" page | MySQL/MariaDB is not running, or credentials differ. Start MySQL in XAMPP, confirm `127.0.0.1:3306`, and check `config/db.php` / `CONNECTSPHERE_DB_*` environment variables. Import `database/connectsphere.sql` first. |
| `Unknown database 'connectsphere'` | The SQL file has not been imported yet. Run the import command in §3.3. |
| Tables are missing or half-empty | Re-import `database/connectsphere.sql`; it drops and recreates all tables and seed rows in one transaction. |
| Styling is broken / CSS looks like plain text | You are opening a `.php` file directly from disk (`file://`) instead of through Apache. Use `http://localhost/connectsphere/login.php`. |
| 403 on every page under Apache | Apache's `AllowOverride` may be `None` for `htdocs`. In `D:\xampp\apache\conf\httpd.conf`, the `<Directory "D:/xampp/htdocs">` block must have `AllowOverride All` (XAMPP default), then restart Apache. |
| `uploads/` not writable / "image could not be saved" | Make sure `uploads/posts/` and `uploads/profiles/` exist and are writable by Apache; the app creates them if missing, but permissions may block creation. Never delete the `.htaccess` files. |
| Upload rejected even though the file is a JPG/PNG | Limits: posts ≤ 3 MB, profiles ≤ 2 MB, dimensions ≤ 8000 × 8000 px, raster formats only (JPEG/PNG/GIF/WebP). SVG and script files are rejected by design. PHP's `upload_max_filesize` (40 MB in XAMPP) must also allow the file. |
| Refreshing the SQL seed did not remove uploaded test images | Import resets the database only; delete files in `uploads/posts/` and `uploads/profiles/` manually (keep `.htaccess`). |
| `post_image.php` returns 403 for a guest | Expected: post images require login and visibility permission. 403 plain text `Authentication required.` is the designed guest response. |
| Private folders/images are reachable by direct URL | You are probably using PHP's built-in server, which ignores `.htaccess`. Use Apache for the real security demonstration. |
| CSRF failure shows 403 "Session expired" rather than 419 | Intentional: Apache mod_php maps non-standard status codes such as 419 to 500, so the app consistently uses 403 for CSRF failures. |
| Timestamps look shifted | All stored/compared timestamps are UTC by design (`date_default_timezone_set('UTC')` + `SET time_zone = '+00:00'`). The UI shows both relative time and an absolute UTC tooltip. |
| `php -l` says something about `never` return type | You are on an old PHP version. PHP 8.1+ is required (verified on 8.3.36). |

---

## 10. Design notes worth knowing for the defense

- **Canonical friendship pair:** `friendships(user_low_id, user_high_id)` with
  `user_low_id < user_high_id` as PK and `requester_id` as a participant. One row per pair;
  addressee derived.
- **Group post scope:** `posts.group_id NOT NULL` forces `visibility = NULL` by CHECK
  `chk_posts_audience_scope`; non-group posts have `group_id IS NULL` and non-null
  `visibility` (`Public` default or `Friends Only`).
- **Referential actions:** every FK is `ON DELETE CASCADE` except
  `interest_groups.created_by → users` which is `ON DELETE RESTRICT` (tested against user 3).
- **Transactions and locks:** `SELECT … FOR UPDATE` for reaction toggling, friendship
  transitions, group creation, admin promotion, and sole-admin leave prevention.
- **Aggregates:** live counts via pre-aggregated derived tables + LEFT JOIN, avoiding the
  comments × reactions fan-out; no stored counters.
- **Privacy of images:** all post images (seed and uploaded) are blocked by `.htaccess` and
  streamed by `post_image.php?id=…`, which authorizes `can_view_post()` before revealing
  whether an image exists; guests get 403 plain text. Profile photos are static public
  content with script execution disabled in `uploads/profiles/.htaccess`.
- **Strict mode + UTC:** forced per DB session/import; timestamps stored and formatted in UTC.
