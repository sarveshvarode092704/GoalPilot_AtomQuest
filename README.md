# GoalPilot

GoalPilot is a goal setting and quarterly performance tracking portal built to replace manual spreadsheets with a structured, role-based workflow. It supports goal creation, manager alignm  ent, quarterly check-ins, analytics dashboards, escalations, and governance logs.

This repository is an AtomQuest Hackathon submission.

## Live demo

- Login page: https://darkseagreen-narwhal-118108.hostingersite.com/login.php
- Use the demo accounts listed below.

## What users can do

- **Employees**: create a goal sheet (max 8 goals), submit it, and log quarterly achievements (Q1–Q4).
- **Managers**: review/approve/return employee goal sheets and add check-in comments.
- **Admins**: configure cycles/windows, manage users/departments, maintain thrust areas, view audit logs, and run escalations.

## Key features

- **Goal rules engine**
  - Max **8 goals** per sheet
  - Min **10%** weightage per goal
  - Total weightage must be **100%** before submission
- **UoM-based scoring** (`min`, `max`, `timeline`, `zero`) with automatic progress score calculation
- **Goal sheet workflow**: `draft → submitted → approved/returned → locked`
- **Quarterly windows**: check-ins are allowed only when the current quarter window is open
- **Shared goals**: admins/managers can push a shared goal to many employees; recipients can typically adjust only weightage
- **Reports + CSV export** and **Analytics dashboards** (Chart.js)
- **Governance**
  - `audit_logs`: immutable trail of critical actions
  - `notifications`: in-app notification feed + email delivery logging
  - `request_logs`: request profiling (response time + simulated cost)
- **Escalation engine**: scheduled CLI runner evaluates rules and sends reminders/escalations

## Tech stack

- **Backend**: PHP 8.x (server-rendered pages + JSON AJAX endpoint)
- **Database**: MySQL 8.x (PDO prepared statements)
- **Frontend**: HTML + Vanilla JS + Tailwind CSS (CDN)
- **Charts**: Chart.js
- **Email (optional)**: PHPMailer via Composer (SMTP) + a fallback notifier using `mail()`

## Architecture diagram

- See `ARCHITECTURE_DIAGRAM.puml` (PlantUML).

## Local setup (XAMPP on Windows)

### Prerequisites

- XAMPP (Apache + PHP 8.x + MySQL)
- Composer (only needed for PHPMailer SMTP support)

### 1) Place the project

Copy this folder into your XAMPP htdocs directory:

`C:\xampp\htdocs\GoalPilot_AtomQuest`

### 2) Create and seed the database

Option A (recommended): **phpMyAdmin**

1. Open `http://localhost/phpmyadmin`
2. Create database: `goalpilot`
3. Import `schema.sql`
4. Import `seed.sql`

Option B: **MySQL CLI**

```bash
mysql -u root < schema.sql
mysql -u root goalpilot < seed.sql
```

### 3) Configure DB connection (if needed)

Edit `db.php`:

- `DB_HOST` (default `127.0.0.1`)
- `DB_NAME` (default `goalpilot`)
- `DB_USER` (default `root`)
- `DB_PASS` (default empty for local XAMPP)

### 4) Install PHP dependencies (optional)

PHPMailer is already included via Composer. If you vendor dependencies yourself, run:

```bash
composer install
```

### 5) Run the app

1. Start **Apache** and **MySQL** from the XAMPP control panel
2. Open: `http://localhost/GoalPilot_AtomQuest/`

`index.php` redirects users to the correct dashboard based on role.

## Demo accounts

Seeded users are in `seed.sql`:

- **Admin**: `admin@goalpilot.com` / `Admin@123`
- **Manager**: `manager@goalpilot.com` / `Manager@123`
- **Employee**: `employee@goalpilot.com` / `Employee@123`

Other seeded users use `Password@123`.

## Email configuration

GoalPilot supports two ways to send emails:

1) **SMTP (recommended)** via `mailer.php` (PHPMailer)

Configure using environment variables:

- `GP_SMTP_HOST`
- `GP_SMTP_PORT` (default `587`)
- `GP_SMTP_USERNAME`
- `GP_SMTP_PASSWORD`
- `GP_SMTP_SECURE` (`tls` | `ssl` | `none`)
- `GP_SMTP_AUTH` (`1` or `0`)
- `GP_MAIL_FROM_EMAIL` (optional)
- `GP_MAIL_FROM_NAME` (optional)

2) **Local `mail()` fallback** via `notify.php`

- Controlled by `NOTIFICATIONS_ENABLED` in `notify.php`
- Always logs notification rows to `notifications` even if email transport is unavailable

Tip: for local testing you can use tools like MailHog / smtp4dev and point SMTP settings to them.

## Scheduled escalations (cron runner)

The CLI script `cron/run_escalations.php` evaluates rules from `escalation_rules` and sends reminder/escalation emails.

Run manually:

```bash
php C:\xampp\htdocs\GoalPilot_AtomQuest\cron\run_escalations.php
```

To schedule on Windows, create a **Task Scheduler** task that runs the same command daily.

### Base URL for CLI links (important)

When running from CLI, `db.php` can’t auto-detect the website base URL. Set:

- `GP_BASE_URL` (example: `http://localhost/GoalPilot_AtomQuest`)

This ensures URLs generated inside emails point to the correct site.

## Developer notes (important files)

- `index.php`: role router (redirects to dashboards)
- `login.php` / `logout.php`: authentication UI + session lifecycle
- `header.php`: shared layout/navigation and notification dropdown
- `ajax.php`: single JSON endpoint (`ajax.php?action=...`) for async actions
- `functions.php`: shared helpers + session bootstrap + request logging
- `db.php`: DB connection + app constants
- `reports.php`, `analytics.php`, `completion.php`, `audit.php`: reporting & governance screens
- `admin_*.php`, `mgr_*.php`, `emp_*.php`: role-specific screens
- `mailer.php`, `send_email.php`, `mail_tester.php`: SMTP email + admin testing endpoint
- `schema.sql`, `seed.sql`: database schema + demo dataset

## Security baseline

- **Authentication**: bcrypt password hashes (`password_hash` / `password_verify`)
- **Sessions**: secure cookie defaults (HttpOnly, SameSite=Lax; Secure when HTTPS)
- **CSRF**: required for state-mutating POST actions
- **RBAC**: role checks enforced before protected actions/pages
- **SQL injection defense**: PDO prepared statements
- **XSS defense**: output escaping helper (`h()`)

## Troubleshooting

- **DB connection error**: verify MySQL is running, database `goalpilot` exists, and credentials in `db.php` are correct.
- **Blank page / 500**: check Apache/PHP error log (`C:\xampp\php\logs\php_error_log`).
- **Email not sending**: set `GP_SMTP_HOST` (SMTP) or ensure local `mail()` transport works; notifications will still be recorded in the DB.
