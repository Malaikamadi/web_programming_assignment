# Production Deployment Guide — Django Girls Sierra Leone

This guide covers deploying the verified PHP 8 / PDO / MySQL (or MariaDB) platform onto an HTTPS-enabled host with demo seeding disabled and non-public avatar storage.

---

## 1. Hosting Requirements

- **PHP:** 8.3 (tested) with `pdo_mysql`, `gd`, `mysqli`, `mbstring`, `zip`, `exif`, `fileinfo` extensions.
- **Database:** MariaDB 10.6+ (or MySQL 8.0+).
- **Web Server:** Apache (Render provides `php:8.3-apache` base image) with `.htaccess` support.
- **Container Port:** Apache listens on `0.0.0.0:10000`.
- **Persistent Storage:** Avatar uploads stored in a directory mounted as a Persistent Disk (e.g., `/app/storage/avatars`).
- **PHP:** 8.1+ (tested on PHP 8.3) with `pdo_mysql` and `fileinfo` extensions enabled.
- **Database:** MySQL 8.0+ or MariaDB 10.6+ (InnoDB engine, `utf8mb4_unicode_ci`).
- **Web Server & HTTPS:** Apache with `.htaccess` (`AllowOverride All`) or Nginx with explicit deny rules for private directories, served over HTTPS.
- **Suitable PHP/MySQL hosts:** Alwaysdata (free HTTPS + PHP 8.3 + MariaDB + SSH), cPanel/Apache shared PHP hosts with SSL, or containerized PHP+MySQL hosts (Railway / Render / Fly.io with managed MySQL).

---

## 2. Production Environment Configuration

Set the following environment variables in your hosting control panel (or Apache VirtualHost `SetEnv`):

```ini
DG_APP_URL=https://your-live-domain.example
DG_DB_HOST=your-mysql-host
DG_DB_PORT=3306
DG_DB_NAME=your-mysql-database
DG_DB_USER=your-mysql-user
DG_DB_PASS=your-strong-mysql-password
DG_SEED_DEMO_DATA=0
DG_AVATAR_DIR=/path/outside/public_html/avatars
```

> **Shared hosts without environment variable controls:** Copy `config/local.php.example` to `config/local.php` directly on the server and fill in your host credentials. `config/local.php` is listed in `.gitignore` and must never be committed to Git.

> **Important:** Always keep `DG_SEED_DEMO_DATA=0` (or `SEED_DEMO_DATA = false`) in production so no default demo user or sample credentials are ever seeded.

---

## 3. Private Directory & Upload Storage Protection

1. **Apache hosts:** Verify `AllowOverride All` is active so the included `.htaccess` files block direct web access to:
   - `storage/.htaccess` (blocks direct HTTP access to `storage/avatars/*` and disables PHP execution)
   - `config/.htaccess`
   - `database/.htaccess`
   - `includes/.htaccess`
   - `tests/.htaccess`
2. **Outside webroot (recommended when host allows):** Set `DG_AVATAR_DIR` to a writable directory outside `public_html` (e.g. `/home/<user>/dg_private/avatars`, permissions `0750`). All profile photos are streamed exclusively through `avatar.php` with authentication and `X-Content-Type-Options: nosniff` + sandbox CSP headers.
3. **Nginx hosts:** Add explicit `location` deny rules blocking `/storage/`, `/config/`, `/database/`, `/includes/`, `/tests/`, and dotfiles (`/\.(?!well-known)`).
4. **HTTPS cookies:** `includes/auth.php` automatically sets `Secure`, `HttpOnly`, `SameSite=Lax`, and `session.use_strict_mode=1` when served directly over HTTPS or behind an HTTPS proxy setting `X-Forwarded-Proto: https`.

---

## 4. Database Setup & First Administrator

1. **Run schema migrations (recommended over SSH):**
   ```bash
   php database/migrate.php
   ```
   *(Or import `database/schema.sql` into your pre-created database via phpMyAdmin — omit the `CREATE DATABASE` / `USE` lines if your shared host pre-selects the database. Note: `config/db.php` connects directly to `DB_NAME` without requiring `CREATE DATABASE` privileges.)*
2. **Create the first administrator account:**
   - Open `https://your-live-domain.example/register.php` and register your administrator account.
   - Promote it over SSH:
     ```bash
     php database/make_admin.php <your-username>
     ```
     *(Or in phpMyAdmin: `UPDATE users SET role = 'admin' WHERE username = '<your-username>';`)*
3. **Remove `tests/` from production (optional hardening):** The `tests/` directory is already blocked by `tests/.htaccess`, and you may omit it from production uploads if desired.

---

## Render Deployment Settings

- **Docker Image:** `dg-app`
- **Dockerfile Location:** project root (already created).
- **Docker Command (Render):** *Leave blank* – the image’s `CMD ["apache2-foreground"]` starts Apache.
- **Port Mapping:** Render automatically maps the container’s exposed port (`10000`) to the service’s public URL.
- **Environment Variables (set in Render UI):**
  - `DG_APP_URL` – your Render service URL (e.g., `https://my-dg-app.onrender.com`).
  - `DG_DB_HOST` – hostname of the attached Render MySQL/MariaDB service.
  - `DG_DB_PORT` – usually `3306`.
  - `DG_DB_NAME` – database name.
  - `DG_DB_USER` – database username.
  - `DG_DB_PASS` – database password.
  - `DG_SEED_DEMO_DATA` – set to `0` (disable demo seeding).
  - `DG_AVATAR_DIR` – path inside the container where Render will mount a **Persistent Disk** for avatar uploads (e.g., `/app/storage/avatars`).
- **Persistent Disk:** Add a *Persistent Disk* (e.g., `1 GB`) in Render and mount it to `/app/storage/avatars`. This ensures avatar files survive redeploys.
- **Health Check:** Render health check can use `curl -f http://localhost:10000/health || exit 1`. (Create a simple `health.php` that returns `200 OK` if the app can connect to DB.)
- **Build Command (Render):** `docker build -t dg-app .`
- **Start Command (Render):** *Leave empty* (Docker CMD runs Apache).


Run these checks immediately after deploying to verify the live HTTPS URL:

1. **Guest checks (signed out):**
   - `GET /index.php` loads with HTTP 200, valid HTTPS padlock, Django Girls logo, and footer copyright.
   - `GET /dashboard.php`, `/dashboard.php?preview=1`, `/admin_users.php`, `/admin_workshops.php`, `/admin_reports_export.php` all redirect (`302`) to `login.php`.
   - Direct requests to `/storage/avatars/.gitkeep`, `/storage/.htaccess`, `/config/db.php`, `/database/schema.sql`, `/includes/auth.php` all return **HTTP 403** (or **404** if `tests/` omitted).
   - `GET /avatar.php` returns **HTTP 403**.
2. **Member workflow:**
   - Register a test member via `register.php`, sign in via `login.php`, verify redirect to `dashboard.php`.
   - Update profile & learning interests, upload a PNG/JPEG avatar (verify `avatar.php` serves it and direct `/storage/avatars/<file>` returns 403), mark a curriculum module complete and incomplete, register for an open workshop, and post in Community Discussions.
   - Verify normal member receives **HTTP 403** on `admin_users.php`, `admin_workshops.php`, and `admin_reports_export.php`.
3. **Admin workflow:**
   - Sign in as admin, publish and edit a workshop, mark attendance on `admin_attendance.php`, manage a mentor on `admin_community.php`, filter/suspend/reactivate a test member on `admin_users.php`, review `admin_reports.php`, and download the CSV from `admin_reports_export.php`.
4. **Cleanup:** Delete or deactivate any smoke-test accounts before sharing the live URL for grading.
