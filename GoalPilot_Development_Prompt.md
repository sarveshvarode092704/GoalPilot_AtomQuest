# GoalPilot — Complete Development Prompt
## AtomQuest Hackathon 1.0 | In-House Goal Setting & Tracking Portal

---

> **Software Name: GoalPilot**
> *Tagline: "Set. Track. Achieve."*
>
> Alternative names considered:
> - **OKRNest** — OKR-focused, nest = home base
> - **PulseGoal** — Real-time tracking connotation
> - **ApexTrack** — Performance-oriented
>
> **Recommended: GoalPilot** — Professional, memorable, implies guidance and navigation toward goals. Works well as a logo (compass/pilot motif).

---

## Software Architecture Overview — Folder Structure

```
GoalPilot/
│
├── db.php                     # MySQL PDO connection + all app constants
├── functions.php              # ALL helpers: auth, session, scoring, utilities
├── header.php                 # Shared top bar + role-aware sidebar layout
│
├── index.php                  # Entry: redirects to login or role dashboard
├── login.php                  # Login page (all 3 roles)
├── logout.php                 # Session destroy + redirect to login
│
├── emp_dashboard.php          # Employee: home dashboard
├── emp_goals.php              # Employee: goal sheet — create / edit / submit
├── emp_checkin.php            # Employee: quarterly achievement entry
│
├── mgr_dashboard.php          # Manager: home dashboard
├── mgr_review.php             # Manager: approve / return goal sheets
├── mgr_checkin.php            # Manager: check-in review & comments
│
├── admin_dashboard.php        # Admin: home dashboard
├── admin_users.php            # Admin: manage users
├── admin_cycles.php           # Admin: manage goal cycles & windows
├── admin_thrust.php           # Admin: manage thrust areas
├── admin_shared.php           # Admin: push shared / departmental goals
├── admin_unlock.php           # Admin: unlock goals post-approval
│
├── reports.php                # Achievement report + CSV export
├── completion.php             # Check-in completion dashboard
├── audit.php                  # Audit trail log (admin only)
├── analytics.php              # [BONUS] Charts & analytics dashboard
├── escalation.php             # [BONUS] Escalation rules & log
│
├── ajax.php                   # Single AJAX handler — all async calls via ?action=
│
├── schema.sql                 # Full MySQL database schema
└── seed.sql                   # Demo seed data (3 role logins pre-loaded)
```

**Total: 27 files. Zero subfolders. No build step.**
All Tailwind CSS via CDN. All JavaScript inline per page.

---

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.x (procedural/OOP mixed, PDO for DB) |
| Frontend | HTML5 + Tailwind CSS v3 (CDN) |
| Database | MySQL 8.x |
| Charts (bonus) | Chart.js (CDN) |
| Export | PHP CSV generation (fputcsv) |
| Auth | PHP Sessions (custom role-based) |

---

# DATABASE SCHEMA (schema.sql)
## Build this FIRST before any PHP code.

```sql
-- ============================================================
-- GOALPILOT DATABASE SCHEMA
-- ============================================================

CREATE DATABASE IF NOT EXISTS goalpilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE goalpilot;

-- ------------------------------------------------------------
-- 1. DEPARTMENTS
-- ------------------------------------------------------------
CREATE TABLE departments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ------------------------------------------------------------
-- 2. USERS
-- ------------------------------------------------------------
CREATE TABLE users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    employee_code   VARCHAR(50) UNIQUE NOT NULL,
    full_name       VARCHAR(150) NOT NULL,
    email           VARCHAR(200) UNIQUE NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('employee','manager','admin') NOT NULL DEFAULT 'employee',
    department_id   INT,
    manager_id      INT NULL,                        -- FK to users.id (L1 manager)
    is_active       TINYINT(1) DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id),
    FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ------------------------------------------------------------
-- 3. GOAL CYCLES
-- Managed by Admin. Defines the active appraisal year.
-- ------------------------------------------------------------
CREATE TABLE goal_cycles (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    cycle_name      VARCHAR(100) NOT NULL,           -- e.g., "FY 2025-26"
    year            INT NOT NULL,
    goal_setting_open   DATE NOT NULL,               -- Goal creation window opens
    goal_setting_close  DATE NOT NULL,
    q1_open         DATE NOT NULL,                   -- July window
    q1_close        DATE NOT NULL,
    q2_open         DATE NOT NULL,                   -- October window
    q2_close        DATE NOT NULL,
    q3_open         DATE NOT NULL,                   -- January window
    q3_close        DATE NOT NULL,
    q4_open         DATE NOT NULL,                   -- March/April window
    q4_close        DATE NOT NULL,
    is_active       TINYINT(1) DEFAULT 1,
    created_by      INT,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id)
);

-- ------------------------------------------------------------
-- 4. THRUST AREAS
-- Configurable by Admin (departmental KPI categories)
-- ------------------------------------------------------------
CREATE TABLE thrust_areas (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    description TEXT,
    is_active   TINYINT(1) DEFAULT 1,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ------------------------------------------------------------
-- 5. GOAL SHEETS
-- One goal sheet per employee per cycle.
-- ------------------------------------------------------------
CREATE TABLE goal_sheets (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    employee_id     INT NOT NULL,
    cycle_id        INT NOT NULL,
    status          ENUM('draft','submitted','approved','returned','locked') DEFAULT 'draft',
    submitted_at    TIMESTAMP NULL,
    approved_at     TIMESTAMP NULL,
    approved_by     INT NULL,
    returned_at     TIMESTAMP NULL,
    return_reason   TEXT NULL,
    total_weightage DECIMAL(5,2) DEFAULT 0,          -- Must equal 100 on submission
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_emp_cycle (employee_id, cycle_id),
    FOREIGN KEY (employee_id) REFERENCES users(id),
    FOREIGN KEY (cycle_id) REFERENCES goal_cycles(id),
    FOREIGN KEY (approved_by) REFERENCES users(id)
);

-- ------------------------------------------------------------
-- 6. GOALS
-- Individual goals inside a goal sheet.
-- ------------------------------------------------------------
CREATE TABLE goals (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    goal_sheet_id       INT NOT NULL,
    thrust_area_id      INT NOT NULL,
    title               VARCHAR(255) NOT NULL,
    description         TEXT,
    uom_type            ENUM('min','max','timeline','zero') NOT NULL,
    -- min = Higher is better (e.g., Sales Revenue) → Achievement ÷ Target
    -- max = Lower is better (e.g., TAT, Cost)       → Target ÷ Achievement
    -- timeline = Date-based                          → Completion date vs Deadline
    -- zero = Zero = Success (e.g., Safety incidents) → If 0 → 100%, else 0%
    target_value        DECIMAL(15,4) NULL,          -- Numeric/% targets
    target_date         DATE NULL,                   -- For timeline UoM
    weightage           DECIMAL(5,2) NOT NULL,       -- 10–100, total across sheet = 100
    is_shared           TINYINT(1) DEFAULT 0,        -- Is this a shared/pushed goal?
    parent_goal_id      INT NULL,                    -- FK to original shared goal
    primary_owner_id    INT NULL,                    -- Original goal owner for shared goals
    weightage_locked    TINYINT(1) DEFAULT 0,        -- Shared goals: only weightage editable
    sort_order          INT DEFAULT 0,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (goal_sheet_id) REFERENCES goal_sheets(id) ON DELETE CASCADE,
    FOREIGN KEY (thrust_area_id) REFERENCES thrust_areas(id),
    FOREIGN KEY (parent_goal_id) REFERENCES goals(id) ON DELETE SET NULL,
    FOREIGN KEY (primary_owner_id) REFERENCES users(id)
);

-- ------------------------------------------------------------
-- 7. QUARTERLY ACHIEVEMENTS
-- One row per goal per quarter per employee
-- ------------------------------------------------------------
CREATE TABLE quarterly_achievements (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    goal_id             INT NOT NULL,
    quarter             ENUM('Q1','Q2','Q3','Q4') NOT NULL,
    actual_value        DECIMAL(15,4) NULL,          -- Actual numeric/% achieved
    actual_date         DATE NULL,                   -- For timeline goals
    status              ENUM('not_started','on_track','completed') DEFAULT 'not_started',
    progress_score      DECIMAL(5,2) NULL,           -- System-computed (0–100)
    employee_notes      TEXT NULL,
    submitted_at        TIMESTAMP NULL,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_goal_quarter (goal_id, quarter),
    FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE
);

-- ------------------------------------------------------------
-- 8. MANAGER CHECK-IN COMMENTS
-- Manager's structured feedback per employee per quarter
-- ------------------------------------------------------------
CREATE TABLE checkin_comments (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    goal_sheet_id   INT NOT NULL,
    quarter         ENUM('Q1','Q2','Q3','Q4') NOT NULL,
    manager_id      INT NOT NULL,
    comment         TEXT NOT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (goal_sheet_id) REFERENCES goal_sheets(id),
    FOREIGN KEY (manager_id) REFERENCES users(id)
);

-- ------------------------------------------------------------
-- 9. AUDIT TRAIL
-- Every significant change after goal lock is logged here.
-- ------------------------------------------------------------
CREATE TABLE audit_logs (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    entity_type     ENUM('goal','goal_sheet','quarterly_achievement','user') NOT NULL,
    entity_id       INT NOT NULL,
    action          VARCHAR(100) NOT NULL,           -- e.g., 'goal_unlocked', 'weightage_changed'
    changed_by      INT NOT NULL,
    old_value       JSON NULL,
    new_value       JSON NULL,
    ip_address      VARCHAR(45) NULL,
    notes           TEXT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (changed_by) REFERENCES users(id)
);

-- ------------------------------------------------------------
-- 10. ESCALATION RULES (Bonus Phase)
-- ------------------------------------------------------------
CREATE TABLE escalation_rules (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    rule_name       VARCHAR(150) NOT NULL,
    trigger_event   ENUM('goal_not_submitted','goal_not_approved','checkin_not_done') NOT NULL,
    trigger_days    INT NOT NULL,                    -- Days after window opens
    notify_employee TINYINT(1) DEFAULT 1,
    notify_manager  TINYINT(1) DEFAULT 1,
    notify_hr       TINYINT(1) DEFAULT 0,
    is_active       TINYINT(1) DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ------------------------------------------------------------
-- SEED DATA
-- ------------------------------------------------------------
INSERT INTO departments (name) VALUES
('Human Resources'),('Engineering'),('Finance'),('Sales'),('Operations');

INSERT INTO thrust_areas (name, description) VALUES
('Revenue Growth', 'Sales and revenue targets'),
('Customer Excellence', 'Customer satisfaction and NPS goals'),
('Operational Efficiency', 'Process improvement and TAT reduction'),
('People Development', 'Team building and learning goals'),
('Compliance & Safety', 'Zero-incident and compliance targets'),
('Innovation', 'New product or process innovations');

-- Admin user (password: Admin@123)
INSERT INTO users (employee_code, full_name, email, password_hash, role, department_id)
VALUES ('EMP001','Admin User','admin@goalpilot.com', '$2y$10$...hash...', 'admin', 1);

-- Manager user (password: Manager@123)
INSERT INTO users (employee_code, full_name, email, password_hash, role, department_id)
VALUES ('EMP002','Rajesh Kumar','manager@goalpilot.com', '$2y$10$...hash...', 'manager', 2);

-- Employee user (password: Employee@123)
INSERT INTO users (employee_code, full_name, email, password_hash, role, department_id, manager_id)
VALUES ('EMP003','Priya Sharma','employee@goalpilot.com', '$2y$10$...hash...', 'employee', 2, 2);

-- Active cycle
INSERT INTO goal_cycles (cycle_name, year, goal_setting_open, goal_setting_close,
  q1_open, q1_close, q2_open, q2_close, q3_open, q3_close, q4_open, q4_close, created_by)
VALUES ('FY 2025-26', 2025, '2025-05-01','2025-06-30',
  '2025-07-01','2025-07-31','2025-10-01','2025-10-31',
  '2026-01-01','2026-01-31','2026-03-01','2026-04-30', 1);
```

---

# PHASE 1 — GOAL CREATION & APPROVAL

## Build Order for Phase 1:
1. Config files (db.php, session.php, constants.php)
2. Auth module (login/logout)
3. Layout (header, footer, sidebar per role)
4. Employee: Create Goal Sheet + Add Goals
5. Manager: Review & Approve Goals
6. Admin: Manage Users, Cycles, Thrust Areas
7. Shared Goals module

---

## PROMPT FOR PHASE 1 IMPLEMENTATION

### config/db.php

```
Build config/db.php that:
- Creates a PDO connection to MySQL with host, dbname, user, password as configurable constants
- Uses charset=utf8mb4
- Sets PDO error mode to EXCEPTION
- Sets default fetch mode to ASSOC
- Returns the $pdo connection object via a function get_db() or as a global
- Wraps connection in try/catch and dies with a clean error message if connection fails
```

### config/session.php

```
Build config/session.php that:
- Starts a PHP session securely (session_start with cookie_httponly and cookie_samesite=Lax)
- Defines helper functions:
  - is_logged_in(): bool — checks $_SESSION['user_id'] exists
  - current_user(): array — returns full user row from session or DB
  - require_role(string|array $roles): void — redirects to login if role doesn't match
  - is_role(string $role): bool — returns true if current user has that role
  - set_flash(string $type, string $message): void — stores one-time message
  - get_flash(): ?array — retrieves and clears flash message
```

### config/constants.php

```
Define:
- APP_NAME = 'GoalPilot'
- BASE_URL = 'http://localhost/goalpilot' (or auto-detected)
- MAX_GOALS_PER_SHEET = 8
- MIN_GOAL_WEIGHTAGE = 10
- MAX_GOAL_WEIGHTAGE = 100
- TOTAL_WEIGHTAGE_REQUIRED = 100
- UOM_TYPES = ['min' => 'Min (Higher is Better)', 'max' => 'Max (Lower is Better)', 'timeline' => 'Timeline (Date-based)', 'zero' => 'Zero = Success']
- QUARTERS = ['Q1','Q2','Q3','Q4']
- GOAL_STATUSES = ['draft','submitted','approved','returned','locked']
- ACHIEVEMENT_STATUSES = ['not_started' => 'Not Started', 'on_track' => 'On Track', 'completed' => 'Completed']
```

---

### modules/auth/login.php

```
Build a login page for GoalPilot with the following requirements:

UI:
- Full-screen centered card layout using Tailwind CSS
- GoalPilot logo/brand name at the top (stylized text is fine)
- Fields: Email (type=email), Password (type=password), Login button
- "Demo Credentials" section at the bottom showing all 3 role logins for hackathon judges
- Show flash messages (error/success) above the form
- Responsive design (works on mobile too)
- Color scheme: Indigo/Blue primary (#4F46E5), white cards, clean modern look

Backend logic (PHP):
- On POST: validate email and password are not empty
- Query users table WHERE email = ? AND is_active = 1
- Verify password with password_verify()
- On success: store in session: user_id, full_name, email, role, department_id, manager_id
- Log last login in audit_logs if desired
- Redirect based on role:
  - admin → /modules/admin/dashboard.php
  - manager → /modules/manager/dashboard.php
  - employee → /modules/employee/dashboard.php
- On failure: set flash error "Invalid credentials" and redirect back

Logout (logout.php):
- session_destroy()
- Redirect to login with flash "Logged out successfully"
```

---

### includes/header.php + sidebar navigation

```
Build a shared header.php and sidebar layout using Tailwind CSS that:

HEADER (top bar):
- GoalPilot brand name (left)
- User's full name + role badge (right)
- Logout button (right)
- Active cycle name shown prominently

SIDEBAR (left navigation — role-specific):
For EMPLOYEE:
  - My Goal Sheet
  - Quarterly Check-In (enabled only during check-in windows)
  - My Progress

For MANAGER:
  - My Dashboard
  - Team Goals (approval queue)
  - Team Check-ins
  - Shared Goals

For ADMIN:
  - Dashboard
  - Manage Users
  - Manage Departments
  - Thrust Areas
  - Goal Cycles
  - Reports
  - Audit Logs
  - Escalation Rules (Phase 5 bonus)

LAYOUT:
- Fixed sidebar (w-64) on desktop
- Main content area to the right with padding
- Top header bar spanning full width
- Collapsible sidebar on mobile (hamburger menu)
- Tailwind classes: bg-indigo-800 sidebar, white content area
- Active menu item highlighted with bg-indigo-900 text-white
- Icons: use Heroicons SVGs inline (or text labels with emoji as fallback)
```

---

### modules/employee/goal_sheet.php

```
Build the Employee Goal Sheet page — the core of Phase 1.

PAGE LAYOUT:
- Page title: "My Goal Sheet — FY 2025-26"
- Status banner at top showing current goal sheet status (Draft / Submitted / Approved / Returned)
- If returned: show manager's return reason in a red alert box
- If approved/locked: show a green "Goals Locked" banner; all fields become read-only
- Goal count indicator: "3 of 8 goals added | Total Weightage: 75% (needs 100%)"

GOAL SHEET OPERATIONS:

1. ADD GOAL BUTTON:
   - Opens a modal or inline form (same page, no page reload preferred)
   - Form fields:
     a. Thrust Area (dropdown from thrust_areas table)
     b. Goal Title (text input, required, max 255 chars)
     c. Goal Description (textarea, optional)
     d. UoM Type (radio buttons: Min / Max / Timeline / Zero)
     e. Target Value (number input — shown if UoM = min or max)
     f. Target Date (date input — shown if UoM = timeline)
        (For UoM = zero, no target input needed — target is implicitly 0)
     g. Weightage % (number input, min=10, max=100 — JS validates total won't exceed 100)
   - On submit: POST to add_goal.php handler
   - Client-side: JS must update the running total weightage counter in real time

2. GOAL TABLE:
   Columns: #, Thrust Area, Goal Title, UoM, Target, Weightage %, Actions
   - Edit button (pencil icon) — opens edit modal (same fields as add)
   - Delete button (trash icon) — confirm before delete
   - If goal is shared (is_shared=1): show a "Shared" badge; Title and Target are read-only; only Weightage is editable
   - Drag-to-reorder is optional bonus

3. SUBMIT GOAL SHEET BUTTON:
   - Disabled until: total_weightage === 100 AND goals >= 1 AND goals <= 8
   - On submit: validate server-side (same rules), change status to 'submitted', record submitted_at
   - Show success flash and reload

VALIDATION RULES (enforce BOTH client-side JS and server-side PHP):
   - Maximum 8 goals per sheet → show error if trying to add 9th
   - Minimum weightage per goal: 10%
   - Total weightage must equal exactly 100% on submission
   - Each goal title must not be empty
   - UoM-appropriate target must be provided (numeric target for min/max, date for timeline, nothing for zero)
   - Only the active cycle's goal sheet is accessible

PHP BACKEND HANDLERS:
   - add_goal.php: INSERT into goals, recalculate total_weightage on goal_sheets
   - edit_goal.php: UPDATE goals WHERE id=? AND goal_sheet_id=? AND sheet status is draft/returned
   - delete_goal.php: DELETE goal, recalculate weightage
   - submit_sheet.php: Final validation + UPDATE goal_sheets SET status='submitted'
   All handlers: require_role('employee'), validate ownership, return JSON response for AJAX or redirect with flash
```

---

### modules/manager/team_goals.php — Approval Module

```
Build the Manager's Team Goal Approval page.

APPROVAL QUEUE:
- List all goal sheets submitted by the manager's direct reports (WHERE users.manager_id = current manager's id)
- Filter tabs: All | Pending Approval | Approved | Returned
- Each row shows: Employee Name, Department, Goals Count, Total Weightage, Submitted Date, Status badge, Action button

GOAL SHEET REVIEW PAGE (manager/review_sheet.php?sheet_id=X):

HEADER:
- Employee name, department, submission date
- Action buttons: [Approve] [Return for Rework] [Edit & Approve]

GOAL TABLE (same structure as employee view but manager can edit):
- Inline editing: manager can click on Target Value or Weightage and edit in-place
- Inline edit saves via AJAX to manager_edit_goal.php
- Validation: same weightage rules apply when manager edits

RETURN FOR REWORK:
- Shows a modal asking manager to enter reason
- On confirm: UPDATE goal_sheets SET status='returned', return_reason=?, returned_at=NOW()
- Log in audit_logs

APPROVE:
- Server-side: final validation (weightage=100, max 8 goals, all required fields present)
- UPDATE goal_sheets SET status='approved', approved_at=NOW(), approved_by=manager_id
- THEN UPDATE goal_sheets SET status='locked' (goals are now locked)
- UPDATE goals — mark as locked (no further employee edits)
- Log in audit_logs: action='goal_sheet_approved'

MANAGER DASHBOARD (manager/dashboard.php):
- Summary cards:
  - Total direct reports
  - Pending approvals (badge with count)
  - Approved this cycle
  - Check-ins pending this quarter
- Quick links to pending approval sheets
- Team completion % progress bar
```

---

### modules/admin/ — Admin Panel

```
Build the Admin panel with the following sub-pages:

1. admin/dashboard.php:
   - KPI cards: Total Employees, Total Managers, Active Cycle, Goal Sheets Submitted %, Goal Sheets Approved %
   - Table: Department-wise completion rates (how many submitted / approved in each dept)
   - Quick action buttons: Unlock Goal, Push Shared Goal, Manage Cycle

2. admin/users.php:
   - Paginated table of all users with columns: Emp Code, Name, Email, Role, Department, Manager, Status
   - Add User button → modal form
   - Edit User → inline or modal
   - Deactivate/Activate toggle
   - Filter by role, department

3. admin/departments.php:
   - CRUD for departments table

4. admin/thrust_areas.php:
   - CRUD for thrust_areas table
   - Toggle active/inactive

5. admin/cycles.php:
   - View all goal cycles
   - Create new cycle (form with all date fields)
   - Set active cycle (only one active at a time)
   - Show current cycle window status (which window is currently open: Goal Setting / Q1 / Q2 / Q3 / Q4)

6. admin/unlock_goal.php:
   - Search for an employee's goal sheet
   - Show locked goals
   - Admin can click "Unlock for Edit" on any goal
   - This sets status back to 'draft' or allows a temporary edit window
   - MUST log in audit_logs: who unlocked, what goal, when

7. admin/shared_goals.php:
   - Admin/Manager can create a shared/departmental goal
   - Select Department or multiple individual employees as recipients
   - Enter: Thrust Area, Title, Description, UoM, Target (all locked for recipients)
   - Each recipient gets this goal pushed to their sheet with is_shared=1, weightage_locked=0
   - Recipients can only change weightage
   - Achievement entered by primary owner syncs to all linked goal rows
   - Implementation: when primary owner saves quarterly achievement, trigger an UPDATE on all goals WHERE parent_goal_id = primary_goal_id
```

---

# PHASE 2 — ACHIEVEMENT TRACKING & QUARTERLY CHECK-INS

## Build Order for Phase 2:
1. Quarter window detection logic (utility function)
2. Employee: Quarterly achievement entry
3. Progress score computation engine
4. Manager: Check-in module
5. Check-in schedule enforcement

---

## PROMPT FOR PHASE 2 IMPLEMENTATION

### includes/functions.php — Quarter & Window Detection

```
Build a utility function library in includes/functions.php:

1. get_active_cycle(): array|null
   - Query goal_cycles WHERE is_active=1 LIMIT 1
   - Returns full cycle row or null

2. get_current_window(array $cycle): string|null
   - Accepts a cycle row
   - Compares today's date (date('Y-m-d')) against each window's open/close dates
   - Returns one of: 'goal_setting' | 'Q1' | 'Q2' | 'Q3' | 'Q4' | null (outside all windows)

3. is_window_open(string $quarter, array $cycle): bool
   - Returns true if current date is within the specified quarter's window

4. compute_progress_score(array $goal, array $achievement): float
   - Accepts goal row and quarterly_achievement row
   - Computes score (0–100) based on UoM type:
     - min: (actual_value / target_value) * 100 — capped at 100
     - max: (target_value / actual_value) * 100 — if actual=0, return 0; capped at 100
     - timeline: 
         if actual_date <= target_date: 100
         else: compute days late / total days; reduce score proportionally
         if not completed: 0
     - zero:
         if actual_value == 0: 100
         else: 0
   - Returns float (0–100), rounded to 2 decimal places
   - Edge cases: division by zero → return 0; null actuals → return 0

5. format_uom_display(string $uom_type, $target_value, $target_date): string
   - Returns human-readable target: e.g., "₹50,00,000 (Min)", "15 days (Max)", "31 Dec 2025 (Timeline)", "0 Incidents (Zero)"

6. calculate_overall_progress(int $goal_sheet_id, string $quarter): float
   - Gets all goals for the sheet
   - For each goal, gets achievement for that quarter
   - Computes weighted average: sum(score * weightage/100) across all goals
   - Returns weighted overall score
```

---

### modules/employee/checkin.php — Employee Achievement Entry

```
Build the Employee Quarterly Check-in page.

WINDOW GUARD:
- At page load: call get_current_window() 
- If window = null (no active window): show "No active check-in window. Next window opens on [date]." banner; disable all inputs
- If window = 'goal_setting': redirect to goal sheet
- Otherwise: show quarter heading e.g. "Q1 Check-in — July 2025"

PAGE LAYOUT:
- Quarter selector tabs (Q1 / Q2 / Q3 / Q4) — past quarters are view-only, current quarter is editable
- For each tab: show the goal table with achievement columns

GOAL ACHIEVEMENT TABLE:
Columns: Thrust Area | Goal Title | UoM | Target | Q[n] Actual | Status | Progress Score | Notes

For CURRENT quarter (editable row):
- Actual Value: number input (for min/max UoM)
- Actual Date: date input (for timeline UoM)
- For zero UoM: show "Enter actual incidents" number input
- Status dropdown: Not Started / On Track / Completed
- Notes textarea (optional)
- Individual Save button per row OR a single "Save All" at the bottom
- Progress score: computed in real-time via JS as user types actual values
  (JS function mirrors the PHP compute_progress_score logic)

For PAST quarters: all fields are read-only, show historical values

SAVE HANDLER (save_achievement.php):
- POST: goal_id, quarter, actual_value, actual_date, status, employee_notes
- Validate: goal belongs to current user's sheet; quarter window is open; sheet is locked (approved)
- UPSERT into quarterly_achievements (INSERT ... ON DUPLICATE KEY UPDATE)
- Compute and store progress_score
- If goal is_shared and is the primary owner: UPDATE all sibling goals' achievements
- Return JSON success/error

OVERALL PROGRESS CARD:
- At top: Overall Q[n] Score: XX% (weighted average)
- Visual progress bar (Tailwind width utility)
- "All goals updated ✓" vs "X goals pending"
```

---

### modules/manager/checkin_review.php — Manager Check-in Module

```
Build the Manager's quarterly check-in review page.

TEAM CHECK-IN STATUS TABLE:
- List all direct reports
- Columns: Employee Name | Goals Count | Q[n] Updated | Overall Score | Check-in Done | Action
- "Q[n] Updated" = count of goals with actual data entered this quarter
- Check-in Done = whether manager has added a check-in comment for this employee this quarter
- Action: [View & Comment] button

INDIVIDUAL EMPLOYEE CHECK-IN (manager/employee_checkin.php?sheet_id=X&quarter=Q1):

HEADER:
- Employee name, quarter, overall score

GOAL REVIEW TABLE:
Columns: Thrust Area | Goal | UoM | Target | Actual | Status | Score | Weightage
- All read-only from manager's perspective
- Color-coded rows: green if score >=75, amber if 50-74, red if <50

CHECK-IN COMMENT SECTION:
- Textarea: "Manager's Check-in Notes for Q[n]"
- Previous quarters' comments shown below (collapsible)
- Save Comment button
- On save: UPSERT into checkin_comments (goal_sheet_id, quarter, manager_id, comment)
- Manager can edit comment until end of window

COMPLETION DASHBOARD:
- manager/checkin_dashboard.php
- Table showing all employees and their Q1/Q2/Q3/Q4 check-in status
- Color cells: Green = done, Red = not done, Grey = window not yet open
```

---

# PHASE 3 — REPORTING & GOVERNANCE

## PROMPT FOR PHASE 3 IMPLEMENTATION

### modules/reports/achievement_report.php

```
Build the Achievement Report page (Admin + Manager access).

FILTERS:
- Cycle (dropdown)
- Department (dropdown, admin only)
- Quarter (Q1/Q2/Q3/Q4/Annual)
- Employee search box
- Status filter (All/Submitted/Approved)

REPORT TABLE:
Columns: Emp Code | Employee Name | Department | Manager | Goal # | Thrust Area | Goal Title | UoM | Target | Q1 Actual | Q1 Score | Q2 Actual | Q2 Score | Q3 Actual | Q3 Score | Q4 Actual | Q4 Score | Weighted Overall

EXPORT:
- "Export CSV" button at top
- PHP: use fputcsv to generate CSV with headers
- Set headers: Content-Type: text/csv; Content-Disposition: attachment; filename="GoalPilot_Achievement_Report_[date].csv"
- Stream all filtered rows to CSV

COMPLETION DASHBOARD (reports/completion_dashboard.php):
- Real-time view (no caching for hackathon)
- Admin sees: all employees and managers
- Manager sees: only their team
- Table: Employee | Goal Sheet Status | Q1 Check-in | Q2 Check-in | Q3 Check-in | Q4 Check-in
- Status badges: Done (green) / Pending (amber) / Not Open (grey)
- Summary bar: "32 of 45 employees completed Q1 check-in (71%)"
```

### modules/audit/audit_log.php

```
Build the Audit Log page (Admin only).

TABLE:
Columns: Timestamp | Entity Type | Entity ID | Action | Changed By | Old Value | New Value | IP Address | Notes

FILTERS:
- Date range picker
- Entity type dropdown
- Changed by (user search)
- Action type

WHAT GETS LOGGED (document all trigger points):
1. Goal sheet submitted → entity_type='goal_sheet', action='submitted'
2. Goal sheet approved → action='approved'
3. Goal sheet returned → action='returned', notes=return_reason
4. Goal unlocked by admin → action='unlocked'
5. Goal edited by manager during approval → action='manager_edited', old_value=JSON, new_value=JSON
6. Goal locked after approval → action='locked'
7. Shared goal pushed → action='shared_goal_pushed'
8. Admin edits user → action='user_updated'
9. Achievement updated after initial entry → action='achievement_updated'

PHP audit_log() helper function:
function audit_log(PDO $pdo, string $entity_type, int $entity_id, string $action, int $changed_by, $old = null, $new = null, string $notes = ''): void {
    // INSERT into audit_logs
    // Serialize old/new as JSON
    // Capture $_SERVER['REMOTE_ADDR'] for IP
}
```

---

# PHASE 4 — UI/UX POLISH & ROLE DASHBOARDS

## PROMPT FOR PHASE 4 IMPLEMENTATION

```
Polish all dashboards with Tailwind CSS. Follow these design guidelines:

COLOR PALETTE:
- Primary: Indigo (#4F46E5, indigo-600)
- Success: Emerald (green-500)
- Warning: Amber (amber-500)  
- Danger: Red (red-500)
- Background: Slate (slate-50)
- Sidebar: indigo-900
- Card backgrounds: white with shadow-sm

COMPONENT PATTERNS:
1. Status Badges:
   - Draft: bg-gray-100 text-gray-600
   - Submitted: bg-blue-100 text-blue-600
   - Approved/Locked: bg-green-100 text-green-700
   - Returned: bg-red-100 text-red-600

2. KPI Cards (dashboard top row):
   - White card, rounded-xl, shadow-sm, p-6
   - Large number (text-3xl font-bold), label below (text-sm text-gray-500)
   - Icon on the right (SVG, 40x40, colored background circle)

3. Progress Bars:
   - Tailwind: bg-gray-200 rounded-full; inner div: bg-indigo-500 h-2 rounded-full
   - Width set via inline style: style="width: {{ $score }}%"
   - Show score value next to bar

4. Tables:
   - overflow-x-auto wrapper for mobile
   - thead: bg-gray-50 text-xs uppercase text-gray-500
   - tbody rows: hover:bg-gray-50
   - Zebra striping: even:bg-gray-50
   - Sticky first column on wide tables

5. Modals:
   - Fixed overlay: fixed inset-0 bg-black/50 z-50
   - Modal box: bg-white rounded-2xl shadow-xl max-w-lg mx-auto mt-20 p-6
   - Close (X) button top-right
   - Footer: Cancel + primary action buttons

6. Forms:
   - Labels: text-sm font-medium text-gray-700
   - Inputs: w-full rounded-lg border border-gray-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500
   - Error state: border-red-500 + error message below in red text-xs
   - Help text: text-xs text-gray-400 mt-1

7. Flash Messages:
   - Position: top of main content area, mb-4
   - Success: bg-green-50 border-l-4 border-green-500 text-green-800 p-4 rounded
   - Error: bg-red-50 border-l-4 border-red-500 text-red-800 p-4 rounded
   - Auto-dismiss after 4 seconds (JS setTimeout)

8. Empty States:
   - Center of table/content area
   - Illustration (simple SVG), heading, subtext, CTA button
   - e.g., "No goals yet. Start by adding your first goal →"

ACCESSIBILITY:
- All form inputs must have associated <label> with for= attribute
- Buttons must have descriptive text or aria-label
- Color is never the only indicator — always pair with text or icon
- Tab order must be logical

RESPONSIVE BREAKPOINTS:
- Mobile (<768px): single column, collapsed sidebar (hamburger)
- Tablet (768–1024px): sidebar collapses to icon-only
- Desktop (>1024px): full sidebar visible
```

---

# PHASE 5 — BONUS FEATURES

## PROMPT FOR BONUS: Escalation Module

```
Build a rule-based escalation engine in modules/admin/escalation.php

ADMIN UI:
- List all escalation rules with toggle (active/inactive)
- Form to create/edit rule:
  - Rule Name (text)
  - Trigger Event (dropdown: Goal Not Submitted / Goal Not Approved / Check-in Not Done)
  - Trigger After N Days (number input)
  - Notify: Employee ✓ | Manager ✓ | HR/Admin ✓
  - Active toggle

CRON/MANUAL TRIGGER (cron/run_escalations.php):
This file is called by a cron job or can be triggered manually by admin:
- Fetch all active escalation rules
- For rule 'goal_not_submitted':
  - Find employees WHERE goal sheet status NOT IN ('submitted','approved','locked')
  - AND cycle goal_setting_open + trigger_days <= today
  - Trigger notification for each
- For rule 'goal_not_approved':
  - Find submitted sheets where submitted_at + trigger_days <= today AND status='submitted'
- For rule 'checkin_not_done':
  - Find employees with no achievement entry for current quarter
  - AND quarter window opened + trigger_days <= today

NOTIFICATION (email simulation for hackathon):
- Log escalation to audit_logs with action='escalation_triggered'
- Optionally: create an escalation_logs table (escalation_rule_id, user_id, triggered_at, status)
- Show escalation log in admin panel (admin/escalation_log.php)

ADMIN ESCALATION LOG VIEW:
- Table: Date | Rule Triggered | Employee | Manager | Status | Notes
- Resolve button: Admin can mark as resolved with notes
```

## PROMPT FOR BONUS: Analytics Module

```
Build analytics/dashboard.php (Admin only — or shared with Manager for their team).

CHARTS (use Chart.js via CDN):
All charts are rendered in <canvas> elements, data passed from PHP as JSON_encode in JS.

1. QoQ TREND LINE CHART:
   - X-axis: Q1 / Q2 / Q3 / Q4
   - Y-axis: Average Progress Score (%)
   - One line per department (admin view) or per employee (manager view)
   - PHP query: JOIN quarterly_achievements + goals + users + departments GROUP BY quarter, department

2. COMPLETION HEATMAP:
   - Grid: Employees (rows) × Quarters (columns)
   - Cell color: green if check-in done, red if not, grey if window not open
   - Implemented as an HTML table with Tailwind background color classes (not a canvas element)

3. GOAL DISTRIBUTION PIE CHART:
   - Breakdown by Thrust Area (how many goals per thrust area)
   - Second pie: breakdown by UoM type

4. MANAGER EFFECTIVENESS TABLE:
   - Columns: Manager | Team Size | Goals Approved | Avg Approval Days | Q1 Check-in % | Q2 Check-in %
   - Sorted by check-in completion rate ascending (worst first) to highlight laggards

PHP DATA QUERIES for analytics:
- All queries must be parameterized PDO prepared statements
- Filter by cycle_id always
- Admin sees all; Manager sees only their team (WHERE manager_id = ?)
```

---

# COMPLETE FILE INDEX & WIRING MAP

## How Each Phase Connects:

```
Phase 1 → Phase 2:
  goal_sheets.status = 'locked' is the GATE for Phase 2.
  Employee CANNOT enter achievements until their sheet is locked (approved by manager).
  The checkin.php page must check: get_goal_sheet_status() === 'locked'

Phase 2 → Phase 3:
  quarterly_achievements rows feed directly into achievement_report.php.
  checkin_comments table feeds into checkin_dashboard.php completion view.
  All Phase 2 saves trigger audit_logs entries.

Phase 3 → Phase 4:
  Reports use the same Tailwind component classes defined in Phase 4.
  Build Phase 4 CSS/component standards FIRST, then apply them in Phase 3.

Phase 4 → Phase 5 (Bonus):
  Analytics queries are pure SQL additions on top of existing tables.
  Escalation module adds a new table but reads from existing cycles/users/goal_sheets.
```

## All Files to Build (complete list):

```
GoalPilot/
│
├── db.php                     # MySQL PDO connection + all app constants
├── functions.php              # ALL helpers: auth, session, scoring, utilities
├── header.php                 # Shared top bar + role-aware sidebar layout
│
├── index.php                  # Entry router — redirect to login or role dashboard
├── login.php                  # Login page
├── logout.php                 # Logout handler
│
├── emp_dashboard.php          # Employee home
├── emp_goals.php              # Employee goal sheet (create / edit / submit)
├── emp_checkin.php            # Employee quarterly achievement entry
│
├── mgr_dashboard.php          # Manager home
├── mgr_review.php             # Manager goal approval (review / approve / return)
├── mgr_checkin.php            # Manager check-in review & comments
│
├── admin_dashboard.php        # Admin home
├── admin_users.php            # Manage users
├── admin_cycles.php           # Manage goal cycles & windows
├── admin_thrust.php           # Manage thrust areas
├── admin_shared.php           # Push shared/departmental goals
├── admin_unlock.php           # Unlock goals after approval
│
├── reports.php                # Achievement report + CSV export
├── completion.php             # Check-in completion dashboard
├── audit.php                  # Audit trail log
├── analytics.php              # [BONUS] Charts & analytics
├── escalation.php             # [BONUS] Escalation rules & log
│
├── ajax.php                   # Single AJAX handler (all async calls via ?action=)
│
├── schema.sql                 # Full database schema
└── seed.sql                   # Demo seed data (3 role credentials pre-loaded)
```

---

# SECURITY REQUIREMENTS

```
Every PHP file must implement the following security practices:

1. SESSION SECURITY:
   - session_start() called via functions.php only (included at top of every page)
   - require_role() called at top of EVERY protected page
   - No page accessible without valid session

2. SQL INJECTION PREVENTION:
   - ALL database queries use PDO prepared statements with ? or :named placeholders
   - NEVER concatenate user input into SQL strings

3. XSS PREVENTION:
   - ALL output to HTML uses htmlspecialchars($var, ENT_QUOTES, 'UTF-8')
   - Create a helper: function h($str): string { return htmlspecialchars($str, ENT_QUOTES, 'UTF-8'); }

4. CSRF PROTECTION:
   - All POST forms include a hidden CSRF token: <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
   - Generate token on session start: if (!isset($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
   - Validate on every POST handler before processing

5. OWNERSHIP VALIDATION:
   - Employees can ONLY view/edit their own goal sheets
   - Managers can ONLY approve goals of their direct reports (WHERE users.manager_id = manager_id)
   - Verify ownership in EVERY handler, not just the UI

6. INPUT VALIDATION:
   - Weightage: must be numeric, between 10 and 100, two decimal places max
   - Dates: validate with DateTime::createFromFormat()
   - Enum fields: validate against known allowed values using in_array()
   - String fields: trim() and check length limits

7. ERROR HANDLING:
   - Wrap all DB operations in try/catch(PDOException $e)
   - Log errors to PHP error log, never display raw DB errors to users
   - Show generic "An error occurred" message to users
```

---

# DEMO SEED DATA (seed.sql)

```
Provide a complete seed.sql that creates:
- 1 Admin user
- 2 Manager users (in Engineering and Sales departments)
- 6 Employee users (3 under each manager)
- 1 active goal cycle (FY 2025-26) with all window dates filled
- 5 thrust areas
- For each employee: a complete goal sheet with 3-5 goals in various states
  - Some sheets: draft
  - Some sheets: submitted
  - Some sheets: approved/locked
- For locked sheets: quarterly achievements for Q1 and Q2
- Checkin comments for Q1
- Audit log entries showing a realistic history

All password hashes generated with PHP's password_hash('Password@123', PASSWORD_BCRYPT).
Demo credentials to show on login page:
  Admin:    admin@goalpilot.com    / Admin@123
  Manager:  manager@goalpilot.com  / Manager@123
  Employee: employee@goalpilot.com / Employee@123
```

---

# ARCHITECTURE DIAGRAM DESCRIPTION

```
For the submission architecture diagram, draw:

[Browser / Client]
     |
     | HTTP/HTTPS
     ↓
[Apache/Nginx Web Server]
     |
     | PHP-FPM
     ↓
[PHP 8.x Application Layer]
     |── config/ (db, session, constants)
     |── includes/ (auth, functions, layout)
     |── modules/ (employee, manager, admin, reports, audit)
     |── analytics/ (bonus)
     |
     | PDO (prepared statements)
     ↓
[MySQL 8.x Database]
     |── goalpilot schema
     |── Tables: users, departments, goal_cycles, thrust_areas,
     |           goal_sheets, goals, quarterly_achievements,
     |           checkin_comments, audit_logs, escalation_rules

[Optional Bonus - same server]
     |── Cron Job → run_escalations.php (daily)
     |── Chart.js (CDN) for analytics charts
     |── Tailwind CSS (CDN) for styling
```

---

# EVALUATION CHECKLIST

Before submission, verify every item:

| # | Requirement | File(s) | Status |
|---|---|---|---|
| 1 | Employee can create goal sheet with goals | modules/employee/goal_sheet.php | ☐ |
| 2 | Weightage total = 100% enforced (client + server) | add_goal.php, submit_sheet.php | ☐ |
| 3 | Max 8 goals enforced | add_goal.php | ☐ |
| 4 | Min 10% weightage enforced | add_goal.php | ☐ |
| 5 | Manager approval workflow | modules/manager/review_sheet.php | ☐ |
| 6 | Goals locked after approval | approve_sheet.php | ☐ |
| 7 | Shared goals sync achievement | save_achievement.php | ☐ |
| 8 | All 4 UoM types work correctly | goals table + checkin.php | ☐ |
| 9 | Progress score formula correct for all UoM | functions.php | ☐ |
| 10 | Quarterly windows enforced | checkin.php window guard | ☐ |
| 11 | Manager check-in comments saved | save_checkin_comment.php | ☐ |
| 12 | Achievement report with CSV export | reports/achievement_report.php | ☐ |
| 13 | Completion dashboard real-time | reports/completion_dashboard.php | ☐ |
| 14 | Audit trail logs all changes | audit/audit_log.php | ☐ |
| 15 | Admin can unlock goals | admin/unlock_goal.php | ☐ |
| 16 | All 3 roles have distinct dashboards | */dashboard.php | ☐ |
| 17 | Demo credentials visible on login | auth/login.php | ☐ |
| 18 | No raw SQL errors shown to users | All handlers | ☐ |
| 19 | CSRF protection on all forms | All POST handlers | ☐ |
| 20 | XSS protection on all output | All .php views | ☐ |

---

*GoalPilot — AtomQuest Hackathon 1.0 | Built with PHP + MySQL + Tailwind CSS*
*Document Version: 1.0 | May 2025*
