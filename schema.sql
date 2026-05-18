-- ============================================================
-- GOALPILOT DATABASE SCHEMA (Unified Production Version)
-- ============================================================

CREATE DATABASE IF NOT EXISTS goalpilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE goalpilot;

-- 1. DEPARTMENTS
CREATE TABLE IF NOT EXISTS departments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. USERS
CREATE TABLE IF NOT EXISTS users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    employee_code   VARCHAR(50) UNIQUE NOT NULL,
    full_name       VARCHAR(150) NOT NULL,
    email           VARCHAR(200) UNIQUE NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('employee','manager','admin') NOT NULL DEFAULT 'employee',
    department_id   INT,
    manager_id      INT NULL,
    is_active       TINYINT(1) DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES departments(id),
    CONSTRAINT fk_users_manager FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2B. PASSWORD RESET TOKENS (Welcome email / Set Password)
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    token       VARCHAR(100) NOT NULL UNIQUE,
    expires_at  DATETIME NOT NULL,
    used        TINYINT(1) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_prt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_prt_user (user_id),
    INDEX idx_prt_expires (expires_at),
    INDEX idx_prt_used (used)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. GOAL CYCLES
CREATE TABLE IF NOT EXISTS goal_cycles (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    cycle_name          VARCHAR(100) NOT NULL,
    year                INT NOT NULL,
    goal_setting_open   DATE NOT NULL,
    goal_setting_close  DATE NOT NULL,
    q1_open             DATE NOT NULL,
    q1_close            DATE NOT NULL,
    q2_open             DATE NOT NULL,
    q2_close            DATE NOT NULL,
    q3_open             DATE NOT NULL,
    q3_close            DATE NOT NULL,
    q4_open             DATE NOT NULL,
    q4_close            DATE NOT NULL,
    is_active           TINYINT(1) DEFAULT 1,
    created_by          INT,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_goal_cycles_created_by FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. THRUST AREAS
CREATE TABLE IF NOT EXISTS thrust_areas (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    description TEXT,
    is_active   TINYINT(1) DEFAULT 1,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. GOAL SHEETS
CREATE TABLE IF NOT EXISTS goal_sheets (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    employee_id     INT NOT NULL,
    cycle_id        INT NOT NULL,
    status          ENUM('draft','submitted','approved','returned','locked') DEFAULT 'draft',
    submitted_at    TIMESTAMP NULL,
    approved_at     TIMESTAMP NULL,
    approved_by     INT NULL,
    returned_at     TIMESTAMP NULL,
    return_reason   TEXT NULL,
    total_weightage DECIMAL(5,2) DEFAULT 0,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_emp_cycle (employee_id, cycle_id),
    CONSTRAINT fk_goal_sheets_employee FOREIGN KEY (employee_id) REFERENCES users(id),
    CONSTRAINT fk_goal_sheets_cycle FOREIGN KEY (cycle_id) REFERENCES goal_cycles(id),
    CONSTRAINT fk_goal_sheets_approved_by FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. GOALS
CREATE TABLE IF NOT EXISTS goals (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    goal_sheet_id       INT NOT NULL,
    thrust_area_id      INT NOT NULL,
    title               VARCHAR(255) NOT NULL,
    description         TEXT,
    uom_type            ENUM('min','max','timeline','zero') NOT NULL,
    target_value        DECIMAL(15,4) NULL,
    target_date         DATE NULL,
    weightage           DECIMAL(5,2) NOT NULL,
    is_shared           TINYINT(1) DEFAULT 0,
    parent_goal_id      INT NULL,
    primary_owner_id    INT NULL,
    weightage_locked    TINYINT(1) DEFAULT 0,
    sort_order          INT DEFAULT 0,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_goals_sheet FOREIGN KEY (goal_sheet_id) REFERENCES goal_sheets(id) ON DELETE CASCADE,
    CONSTRAINT fk_goals_thrust FOREIGN KEY (thrust_area_id) REFERENCES thrust_areas(id),
    CONSTRAINT fk_goals_parent FOREIGN KEY (parent_goal_id) REFERENCES goals(id) ON DELETE SET NULL,
    CONSTRAINT fk_goals_primary_owner FOREIGN KEY (primary_owner_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. QUARTERLY ACHIEVEMENTS
CREATE TABLE IF NOT EXISTS quarterly_achievements (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    goal_id         INT NOT NULL,
    quarter         ENUM('Q1','Q2','Q3','Q4') NOT NULL,
    actual_value    DECIMAL(15,4) NULL,
    actual_date     DATE NULL,
    status          ENUM('not_started','on_track','completed') DEFAULT 'not_started',
    progress_score  DECIMAL(5,2) NULL,
    employee_notes  TEXT NULL,
    submitted_at    TIMESTAMP NULL,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_goal_quarter (goal_id, quarter),
    CONSTRAINT fk_qa_goal FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. MANAGER CHECK-IN COMMENTS
CREATE TABLE IF NOT EXISTS checkin_comments (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    goal_sheet_id   INT NOT NULL,
    quarter         ENUM('Q1','Q2','Q3','Q4') NOT NULL,
    manager_id      INT NOT NULL,
    comment         TEXT NOT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_checkin_comments_sheet FOREIGN KEY (goal_sheet_id) REFERENCES goal_sheets(id),
    CONSTRAINT fk_checkin_comments_manager FOREIGN KEY (manager_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. AUDIT TRAIL
CREATE TABLE IF NOT EXISTS audit_logs (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    entity_type     ENUM('goal','goal_sheet','quarterly_achievement','user') NOT NULL,
    entity_id       INT NOT NULL,
    action          VARCHAR(100) NOT NULL,
    changed_by      INT NOT NULL,
    old_value       JSON NULL,
    new_value       JSON NULL,
    ip_address      VARCHAR(45) NULL,
    notes           TEXT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_changed_by FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. ESCALATION RULES
CREATE TABLE IF NOT EXISTS escalation_rules (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    rule_name       VARCHAR(150) NOT NULL,
    trigger_event   ENUM('goal_not_submitted','goal_not_approved','checkin_not_done') NOT NULL,
    trigger_days    INT NOT NULL,
    notify_employee TINYINT(1) DEFAULT 1,
    notify_manager  TINYINT(1) DEFAULT 1,
    notify_hr       TINYINT(1) DEFAULT 0,
    is_active       TINYINT(1) DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. SYSTEM NOTIFICATIONS
CREATE TABLE IF NOT EXISTS notifications (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    email       VARCHAR(255) NOT NULL,
    event_type  VARCHAR(50) NOT NULL DEFAULT 'general',
    subject     VARCHAR(500) NOT NULL,
    body        TEXT NOT NULL,
    sent        TINYINT(1) NOT NULL DEFAULT 0,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id),
    INDEX idx_event (event_type),
    INDEX idx_created (created_at),
    INDEX idx_is_read (is_read),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. PERFORMANCE SERVER & API REQUEST LOGS
CREATE TABLE IF NOT EXISTS request_logs (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    url               VARCHAR(255) NOT NULL,
    method            VARCHAR(10) NOT NULL,
    user_id           INT NULL,
    ip_address        VARCHAR(45) NULL,
    response_time_ms  INT NOT NULL,
    cost_usd          DECIMAL(12,8) NOT NULL DEFAULT 0.00000000,
    created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id),
    INDEX idx_created (created_at),
    CONSTRAINT fk_request_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
