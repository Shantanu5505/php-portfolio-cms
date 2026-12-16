# Multi-User PHP Portfolio Maker & CMS (`portfolio_cms`)

A multi-user PHP + MySQL portfolio publishing platform with an interactive Day/Night theme portfolio template (`modern-folio`), clean per-user public URLs (`/p/{slug}`), streamlined Admin CRUD modules, drag-and-drop sorting, automatic PDF resume extraction, bulk skill auto-categorization, QR code generation for projects, and automatic portrait background removal / signature vectorization.

---

## Core Features

- **Multi-User Publishing (`/p/{slug}`):** Every registered account gets a unique public URL (e.g., `/p/shantanu-dhatrak`, `/p/rahul`) routed via `.htaccess`, with automatic slug collision handling (`-2`).
- **Draft, Preview & Publish Workflow:** Save portfolios as private Drafts (public URLs return HTTP `404`), inspect privately via `/p/{slug}?preview=1`, publish/unpublish in one click, copy the public URL, or delete a portfolio cleanly.
- **Portfolio-Isolated Uploads:** Media assets (portraits, project thumbnails, resumes, certificates, QR SVGs) are stored cleanly per portfolio under `uploads/p_<portfolio_id>/`.
- **Streamlined Admin Dashboard (`/admin/`):**
  - **Hero:** Full name, headline subtitle, typing roles, intro, resume PDF upload, portrait upload with Auto Background Removal.
  - **My Biography:** Clean narrative paragraphs, subtitle, My Goal banner, motto badge, optional portrait.
  - **Experience:** Role, company, duration, description, bottom-to-top chronological ordering on the public timeline.
  - **Skills:** Manual skill CRUD, drag-and-drop ordering, plus **Bulk Auto-Categorize Skills by Proficiency** (appends without replacing existing skills).
  - **Projects:** Ticket showcase cards with automatic backend QR SVG generation from live/GitHub URLs.
  - **Education, Certifications, Social Links, Messages Inbox & Settings** (Day/Night mode, signature SVG studio, account management).
- **Resume PDF Import (`/admin/resume_import.php`):** Extracts multi-line text using browser `PDF.js` + pure-PHP PDF (`/ToUnicode` + stream decoding) / DOCX / TXT fallback and spreads extracted data across Hero, Biography, Skills, Experience, Projects, Education, and Certifications.

---

## Project Package Contents (`v1/`)

1. **`portfolio_platform_v1.zip`** — Complete source code, `.htaccess`, `uploads/` assets, shared-hosting `config/database.php`, `config/db_config.sample.php`, and exported `database.sql`.
2. **`portfolio_cms_xampp.sql`** — Full MySQL/MariaDB database dump exported from XAMPP (schema + portfolio data, compatible with MySQL & MariaDB phpMyAdmin).
3. **`README.md`** — This setup and deployment guide.

---

## 1. Local Setup Guide (XAMPP — Windows / macOS / Linux)

1. Start **Apache** (with `mod_rewrite` enabled) and **MySQL** in the **XAMPP Control Panel**.
2. Extract `portfolio_platform_v1.zip` into `C:\xampp\htdocs\portfolio\`.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`):
   - Create a database named **`portfolio_cms`**.
   - Select `portfolio_cms` → click **Import** → choose **`portfolio_cms_xampp.sql`** (or `database.sql`) → click **Import**.
4. Verify DB configuration in `config/database.php` (defaults to `127.0.0.1`, port `3306`, DB `portfolio_cms`, user `root`, empty password `""`).
5. Open in your browser:
   - **Public Showcase / Platform Home:** `http://localhost/portfolio/`
   - **Sample Portfolio Route:** `http://localhost/portfolio/p/admin-folio`
   - **Admin Login:** `http://localhost/portfolio/admin/login.php`
   - **Create New User Account:** `http://localhost/portfolio/admin/register.php`

---

## 2. Live Deployment Guide (cPanel / Hostinger / `.in` Custom Domain / Shared Hosting)

### Requirements
- **PHP 8.1+** with extensions: `pdo_mysql`, `gd`, `mbstring`, `fileinfo`, `zip`
- **MySQL 5.7+ / 8.0+ / MariaDB 10.3+**
- **Apache** with `mod_rewrite` enabled (`.htaccess` support)

### Step-by-Step Deployment
1. **Create MySQL Database on Hosting:**
   - In cPanel / hPanel → **MySQL Databases**, create a new database, a database user with a strong password, and grant **All Privileges**.
2. **Import XAMPP Database:**
   - Open hosting **phpMyAdmin**, select your newly created database, go to **Import**, upload **`portfolio_cms_xampp.sql`**, and run **Import**.
3. **Upload & Extract Project ZIP:**
   - Open hosting **File Manager** → go to the domain's web root (`public_html/` or `yourdomain.in/htdocs/`).
   - Upload **`portfolio_platform_v1.zip`** and extract it directly into that root folder.
   - Verify **`.htaccess`** is present inside the root folder (enable "Show Hidden Files" in File Manager if hidden).
   - Confirm `uploads/` has writable permissions (`0755`).
4. **Configure Live Database Credentials:**
   - Open `config/` inside your web root.
   - Copy or rename `config/db_config.sample.php` to **`config/db_config.php`** and enter your hosting MySQL credentials:
     ```php
     <?php
     define('DB_HOST', 'localhost'); // or hosting MySQL host
     define('DB_PORT', '3306');
     define('DB_NAME', 'your_database_name');
     define('DB_USER', 'your_database_user');
     define('DB_PASS', 'your_database_password');
     ```
   - *(Note: Do not leave `config/db_config.php` or `.env` committed to public repositories.)*
5. **Enable HTTPS (SSL) & Verify:**
   - Enable Free SSL (Let's Encrypt / AutoSSL) for `https://yourdomain.in`.
   - Open `https://yourdomain.in/` and `https://yourdomain.in/admin/login.php` to verify everything works cleanly on desktop and mobile.

---

## Default Seed Admin Credentials (XAMPP Export)

- **Admin Login URL:** `/admin/login.php`
- **Username:** `admin` (`admin@portfolio.local`)
- **Password:** Change immediately after first login via **Website Settings → Change Password**.

---

## Security Notes

- Prepared PDO statements, CSRF tokens on all admin & contact forms, `password_hash()`/`password_verify()`, login rate limiting, `uploads/.htaccess` disabling script execution, and `config/.htaccess` blocking direct config access.
- Never commit `config/db_config.php` or `.env` secrets to version control.
