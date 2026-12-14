# Dynamic PHP Portfolio CMS (Figma Portfolio Template)

A dynamic, database-driven PHP + MySQL Portfolio CMS built directly from the [Figma Portfolio](https://github.com/ibrahimmemonn/Figma-Portfolio) design (`#110720` dark purple aesthetic, Poppins typography, typing animation, Work Experience cards, About showcase, alternating Featured Projects, and Contact Footer), paired with a secure Admin Dashboard featuring drag-and-drop reordering and drag-and-drop image/PDF uploads.

## Folder Structure

```
portfolio/
├── admin/
│   ├── ajax/reorder.php         # AJAX SortableJS drag-and-drop persistence
│   ├── includes/
│   │   ├── auth.php             # Session auth & password_verify guard
│   │   ├── layout_start.php     # Admin sidebar & topbar
│   │   └── layout_end.php
│   ├── about.php                # About section editor
│   ├── certificates.php         # Certifications CRUD (Image/PDF + drag-drop)
│   ├── dashboard.php            # Stats overview, recent updates & messages
│   ├── education.php            # Education CRUD + drag-drop
│   ├── experience.php           # Experience CRUD + logo upload + drag-drop
│   ├── hero.php                 # Hero, typing roles, avatar & resume PDF upload
│   ├── index.php
│   ├── login.php
│   ├── logout.php
│   ├── messages.php             # Contact form inbox
│   ├── projects.php             # Projects CRUD + multi-image gallery + drag-drop
│   ├── settings.php             # Branding, contact info, toggles & password reset
│   ├── skills.php               # Skills CRUD + icon upload + drag-drop
│   └── social.php               # Social links CRUD + drag-drop
├── assets/
│   ├── cards/                   # Original experience card icons
│   ├── css/
│   │   ├── admin.css
│   │   └── portfolio.css        # Faithful Figma Portfolio styles
│   ├── images/                  # Original hero, arrow, circle & illustration assets
│   ├── js/
│   │   ├── admin.js             # Dropzone previews & SortableJS AJAX
│   │   ├── portfolio.js         # Typing effect, project modal & contact AJAX
│   │   └── sortable.min.js      # Local SortableJS bundle
│   ├── logo/logo.svg
│   └── projects/                # Original featured project thumbnails
├── config/
│   ├── .htaccess                # Blocks direct web access
│   └── database.php             # PDO connection & dynamic base URL
├── includes/
│   ├── footer.php
│   ├── functions.php            # Escaping, CSRF, secure uploads & queries
│   └── header.php
├── uploads/
│   ├── .htaccess                # Disables PHP execution in uploads/
│   ├── branding/
│   ├── certificates/
│   ├── experience/
│   ├── profile/
│   ├── projects/
│   ├── resume/
│   └── skills/
├── ajax_contact.php             # Public contact form AJAX handler
├── database.sql                 # Complete schema + Figma seed data
├── index.php                    # Dynamic public portfolio
└── README.md
```

## XAMPP Setup Instructions

1. Ensure **Apache** and **MySQL** are running in the XAMPP Control Panel.
2. Place or link the `portfolio` folder inside `C:\xampp\htdocs\portfolio`.
3. Import `database.sql` via **phpMyAdmin** (`http://localhost/phpmyadmin`) or MySQL CLI.
   - Database name: `portfolio_cms`
   - Default credentials in `config/database.php`: host `127.0.0.1`, user `root`, password `""`.
4. Open the live portfolio:
   - **Public Portfolio**: `http://localhost/portfolio/`
   - **Admin Dashboard**: `http://localhost/portfolio/admin/login.php`

## Default Admin Login

- **Username**: `admin` (or email `admin@portfolio.local`)
- **Password**: `Admin@123`

> Change the default password immediately from **Website Settings -> Change Admin Password** after logging in.

## Security Features

- PDO prepared statements across all SQL queries
- `password_hash()` / `password_verify()` authentication with `session_regenerate_id(true)`
- CSRF token verification on all admin forms, AJAX reorder endpoints, and the public contact form
- Strict `finfo` MIME-type + extension + size validation on uploads, random filenames, SVG `<script>` sanitization, and `.htaccess` blocking PHP execution inside `uploads/`
- Output escaping via `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`
