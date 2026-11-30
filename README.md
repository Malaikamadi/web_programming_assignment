# Django Girls Sierra Leone — Community & Workshop Platform
**Course:** Web Programming (DCOMP207 / DTECH 206) — Final Group Project  
**Group:** Bsem1202 Group 1  
**Program:** BSC(Hons) Software Engineering with Multimedia &bull; Semester 5

---

## 1. Overview (Milestones 1–6)
Built directly on the Assignment 1 foundation, this platform uses PHP 8, PDO, and MySQL/MariaDB:

- **Role-based access control & CSRF protection:** Shared server-side guards (`includes/auth.php`) protect member pages (`requireMember()`) and admin pages/actions (`requireAdmin()` returns HTTP 403 for signed-in non-admins and redirects guests to `login.php`). State-changing POST forms validate a session CSRF token. The unauthenticated `?preview=1` bypass and hard-coded login demo credentials were removed.
- **Versioned schema migrations:** `database/migrations.php` is the single source of truth used by both `config/db.php` auto-provisioning and the CLI runner `database/migrate.php` (`001_base_schema`, `002_workshop_registrations`, `003_member_profiles`, `004_resource_library`, `005_community_and_mentorship`, `006_user_account_status`, `007_curriculum_progress`). Existing data is preserved on upgrade.
- **Workshop publishing, lifecycle management, registration & attendance (Milestones 1 & 5):** Administrators publish upcoming workshops, edit details and structured start dates, repair missing legacy start dates, and close registration, reopen, or cancel workshops (`admin_workshops.php`) while preserving all registrations and attendance records. Administrators record attendance (`registered`, `attended`, `absent`) from each workshop's roster (`admin_attendance.php`). Signed-in members browse open workshops (`index.php`, `dashboard.php#workshops`), register via `workshop_register.php` (closed/cancelled/past workshops are rejected consistently), and see live attendance counts and workshop state pills in their history.
- **Member profiles, learning interests & safe avatar uploads (Milestone 2):** Signed-in members view and edit their own display name, phone, bio, and normalized learning interests (`interests` / `user_interests`) via `profile_update.php`. Members can upload, replace, and remove a JPEG, PNG, or WebP profile photo (up to 2 MB) via `profile_avatar.php`, validated by file bytes (`finfo` + `getimagesize`), saved under `storage/avatars/` with server-generated filenames, blocked from direct HTTP access by `storage/.htaccess` (Apache/XAMPP) and `router.php` (PHP built-in server), and streamed only through `avatar.php`.
- **Resource library & personalised recommendations (Milestone 3):** Administrators create, edit, publish, and unpublish external HTTP(S) tutorials and guides tagged with learning interests (`admin_resources.php`). Members browse and filter published resources by interest or category on `dashboard.php#resources`, and see a deduplicated **Recommended for You** section on their dashboard matched to saved interests (falling back to recent published resources when no interests or matches exist).
- **Community discussions & mentorship requests (Milestone 4):** Signed-in members browse visible discussion threads, start new threads, and post replies (`dashboard.php#community`, `community_thread.php`, `community_action.php`) with plain-text escaping and admin soft-hide/restore moderation (`admin_community.php`). Admins manage mentor eligibility independently of admin roles. Members can send private mentorship requests to active mentors (`mentorship_action.php`), enforced against self-requests and duplicate pending requests via `UNIQUE (member_id, mentor_id, pending_lock)`; only the assigned mentor can accept or decline a pending request from their private Mentor Inbox.
- **Admin member management & engagement reporting (Milestone 5):** Administrators search and filter member accounts by role and account status (`admin_users.php`), promote/demote roles while keeping mentor eligibility independent, and suspend or reactivate accounts without deleting history. Atomic database locking prevents concurrent changes from leaving the site without an active administrator. Suspended accounts lose access immediately on their next request (even with an active session) and regain access when reactivated. Administrators review database-backed engagement metrics (member sign-ins, visible forum threads/replies excluding hidden items, mentorship request counts by status) alongside per-workshop participation reports over an explicitly labeled activity window (`admin_reports.php`) and download an admin-only CSV export (`admin_reports_export.php`) matching on-screen filters and aggregates while excluding private mentorship messages and unnecessary personal data.
- **Trackable bootcamp curriculum progress (Milestone 6):** The four bootcamp syllabus modules are stored in `curriculum_modules` (seeded idempotently via migration `007_curriculum_progress`), with per-member completion persisted in `member_module_progress` (`UNIQUE (user_id, module_id)`). Signed-in members mark modules complete or incomplete via explicit CSRF-protected POST actions (`curriculum_progress.php`), and live curriculum progress (completed count and percentage, with safe zero-module handling) is displayed on both the Overview and Bootcamp Curriculum tabs separately from workshop attendance.

---

## 2. File Structure

```text
web_programming_assignment/
├── app/
│   ├── .htaccess                      # Blocks direct web access on Apache
│   ├── bootstrap.php                  # Path constants & central config loader
│   └── services/
│       ├── auth.php                   # Session, suspension enforcement, requireMember/requireAdmin, CSRF & flash helpers
│       ├── admin_users.php            # Member search/filters & atomic last-active-admin role/status updates
│       ├── profile.php                # Profile validation, learning interests & avatar helpers
│       ├── resources.php              # Resource validation, library filters & recommendations
│       ├── community.php              # Forum threads/replies, mentor directory & private mentorship helpers
│       ├── curriculum.php             # Trackable bootcamp curriculum modules & per-member progress helpers
│       ├── workshops.php              # Shared workshop, lifecycle state, registration & participation queries
│       ├── reports.php                # Shared engagement window queries, per-workshop aggregates & CSV safety
│       └── portraits.php              # Homepage 3D portrait panorama data registry
├── templates/
│   ├── .htaccess                      # Blocks direct web access on Apache
│   ├── layout/                        # header.php, footer.php, admin_nav.php, flash.php, icons.php
│   ├── home/                          # 7 modular homepage section partials
│   └── dashboard/                     # 6 modular member dashboard tab partials
├── assets/
│   ├── css/                           # 12 modular stylesheets loaded in cascade order
│   ├── js/                            # main.js, dashboard.js, portrait-gallery.js
│   └── images/                        # Brand logo & AVIF/WebP portrait gallery assets
├── config/
│   ├── constants.php                  # App metadata, DB defaults (with DG_DB_* / MYSQL_* env overrides) & timezone
│   └── db.php                         # PDO connection, migration runner hook & optional demo seeding
├── database/
│   ├── .htaccess                      # Blocks direct web access on Apache/XAMPP
│   ├── migrations.php                 # Versioned migrations (001 through 007)
│   ├── migrate.php                    # CLI migration runner & legacy date report
│   ├── make_admin.php                 # CLI tool to grant/revoke the admin role
│   └── schema.sql                     # Fresh-install reference schema snapshot
├── docker/
│   ├── .htaccess                      # Blocks direct web access on Apache
│   └── apache/                        # apache-override.conf & apache-protect.conf
├── storage/
│   ├── .htaccess                      # Blocks direct HTTP access & PHP execution on Apache/XAMPP
│   └── avatars/                       # Server-generated profile photos (ignored by git)
├── tests/
│   ├── .htaccess                      # Blocks direct web access on Apache/XAMPP
│   ├── verify_milestone1.php          # Automated CLI verification for Milestone 1
│   ├── verify_milestone2.php          # Automated CLI verification for Milestone 2 (+ storage access regression)
│   ├── verify_milestone3.php          # Automated CLI verification for Milestone 3
│   ├── verify_milestone4.php          # Automated CLI verification for Milestone 4
│   ├── verify_milestone5.php          # Automated CLI verification for Milestone 5
│   └── verify_milestone6.php          # Automated CLI verification for Milestone 6
├── Dockerfile                         # Production PHP 8.3 Apache container (0.0.0.0:10000)
├── router.php                         # Local PHP built-in server router enforcing storage/ & private dir blocks
├── index.php                          # Public homepage & live open-workshop catalogue
├── register.php                       # Member registration (CSRF + bcrypt)
├── login.php                          # Login with role-based redirect & suspended-account check
├── logout.php                         # Session destruction & cookie clearing
├── dashboard.php                      # Protected member dashboard (workshops, curriculum, library, profile, community)
├── workshop_register.php              # POST + CSRF handler for member workshop registration
├── curriculum_progress.php            # POST + CSRF handler for marking curriculum modules complete/incomplete
├── profile_update.php                 # POST + CSRF handler for display name, phone, bio & interests
├── profile_avatar.php                 # POST + CSRF handler for avatar upload, replace & remove
├── avatar.php                         # Safe authenticated avatar image streamer
├── community_thread.php               # Protected single-thread view & reply page
├── community_action.php               # POST + CSRF handler for creating threads & posting replies
├── mentorship_action.php              # POST + CSRF handler for sending & responding to mentorship requests
├── admin_users.php                    # Admin member search, role changes, suspend & reactivate
├── admin_workshops.php                # Admin workshop publish, edit, legacy date repair, close, reopen & cancel
├── admin_attendance.php               # Admin per-workshop roster & attendance recording
├── admin_resources.php                # Admin resource CRUD, publish & unpublish
├── admin_community.php                # Admin forum moderation & independent mentor directory management
├── admin_reports.php                  # Admin engagement metrics & per-workshop participation report
└── admin_reports_export.php           # Admin-only CSV export matching on-screen report filters & aggregates
```

---

## 3. Database Setup & Migrations

### Upgrading an existing database (Assignment 1 or Milestones 1–4)
Run the CLI migration runner (preserves existing `users`, `workshops`, registrations, profiles, resources, discussions, and mentorship records):
```bash
php database/migrate.php
```
*(Loading any page in the browser also invokes the same migration code through `config/db.php`.)*

### Fresh installation
Either load the application directly (auto-provisioned via `config/db.php` + `database/migrations.php`), or import `database/schema.sql` in phpMyAdmin / MySQL:
```bash
mysql -u root < database/schema.sql
```

### Creating an administrator account
Register a normal account via `register.php`, then promote it from the command line:
```bash
php database/make_admin.php <username-or-email>
```
To revoke admin privileges:
```bash
php database/make_admin.php <username-or-email> --revoke
```

---

## 4. Running Locally

### Option A: XAMPP (Windows / macOS)
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Place or link this folder in `htdocs/djangogirls`.
3. Open `http://localhost/djangogirls/index.php`.

### Option B: PHP Built-in Server
Always pass `router.php` so private directories (`storage/`, `config/`, `database/`, `includes/`, `tests/`) and dotfiles return HTTP 403 just as under Apache `.htaccess`:
```bash
php -S localhost:8000 router.php
```
Then open `http://localhost:8000/index.php`.

*(Optional environment variable overrides for disposable databases/uploads: `DG_APP_URL`, `DG_DB_HOST`, `DG_DB_PORT`, `DG_DB_USER`, `DG_DB_PASS`, `DG_DB_NAME`, `DG_SEED_DEMO_DATA=0`, `DG_AVATAR_DIR`. For production HTTPS hosting setup and smoke-testing, see [DEPLOYMENT.md](DEPLOYMENT.md).)*

---

## 5. Automated Verification
With PHP 8+ (with `pdo_mysql` and `fileinfo`) and MySQL/MariaDB running locally, run all verification suites (each creates and drops its own disposable databases/temp folders):
```bash
php tests/verify_milestone1.php
php tests/verify_milestone2.php
php tests/verify_milestone3.php
php tests/verify_milestone4.php
php tests/verify_milestone5.php
php tests/verify_milestone6.php
```
