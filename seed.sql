-- ============================================================
-- GOALPILOT DATABASE SEED DATA (Unified Production Seeds)
-- ============================================================

USE goalpilot;

SET FOREIGN_KEY_CHECKS = 0;

DELETE FROM request_logs;
DELETE FROM notifications;
DELETE FROM audit_logs;
DELETE FROM checkin_comments;
DELETE FROM quarterly_achievements;
DELETE FROM goals;
DELETE FROM goal_sheets;
DELETE FROM escalation_rules;
DELETE FROM goal_cycles;
DELETE FROM users;
DELETE FROM thrust_areas;
DELETE FROM departments;

SET FOREIGN_KEY_CHECKS = 1;

ALTER TABLE departments AUTO_INCREMENT = 1;
ALTER TABLE thrust_areas AUTO_INCREMENT = 1;
ALTER TABLE users AUTO_INCREMENT = 1;
ALTER TABLE goal_cycles AUTO_INCREMENT = 1;
ALTER TABLE goal_sheets AUTO_INCREMENT = 1;
ALTER TABLE goals AUTO_INCREMENT = 1;
ALTER TABLE quarterly_achievements AUTO_INCREMENT = 1;
ALTER TABLE checkin_comments AUTO_INCREMENT = 1;
ALTER TABLE audit_logs AUTO_INCREMENT = 1;
ALTER TABLE escalation_rules AUTO_INCREMENT = 1;
ALTER TABLE notifications AUTO_INCREMENT = 1;
ALTER TABLE request_logs AUTO_INCREMENT = 1;

-- 1. DEPARTMENTS
INSERT INTO departments (id, name) VALUES
(1, 'Human Resources'),
(2, 'Engineering'),
(3, 'Finance'),
(4, 'Sales'),
(5, 'Operations');

-- 2. THRUST AREAS
INSERT INTO thrust_areas (id, name, description, is_active) VALUES
(1, 'Revenue Growth', 'Sales and revenue targets', 1),
(2, 'Customer Excellence', 'Customer satisfaction and NPS goals', 1),
(3, 'Operational Efficiency', 'Process improvement and TAT reduction', 1),
(4, 'People Development', 'Team building and learning goals', 1),
(5, 'Compliance & Safety', 'Zero-incident and compliance targets', 1),
(6, 'Innovation', 'New product or process innovations', 1);

-- 3. USERS
-- Demo credentials shown on login page:
--   Admin:    admin@goalpilot.com    / Admin@123
--   Manager:  manager@goalpilot.com  / Manager@123
--   Employee: employee@goalpilot.com / Employee@123
-- Other users use Password@123
INSERT INTO users (id, employee_code, full_name, email, password_hash, role, department_id, manager_id, is_active) VALUES
(1, 'EMP001', 'Admin User', 'admin@goalpilot.com', '$2y$10$lymkEdw0BOBp9OqKfhJNW.FFV5JVSFZ4G4HvNuGRznunqpshoqx5.', 'admin', 1, NULL, 1),
(2, 'EMP002', 'Rajesh Kumar', 'manager@goalpilot.com', '$2y$10$o.miv5gFP84G1tR8zVBWneBBhFcn5X8ES1jIdIIHUfSyvmoBosZSG', 'manager', 2, NULL, 1),
(3, 'EMP010', 'Anita Singh', 'manager2@goalpilot.com', '$2y$10$OIDDEXbu/TpyFoCh23duEu5JrV2NLdAVWGCeo5QG8vMQ48RWM78xe', 'manager', 4, NULL, 1),
(4, 'EMP003', 'Priya Sharma', 'employee@goalpilot.com', '$2y$10$8igAxfiH5Y/2NC1Bn24jy.3lzWlNWLIuEm3ebaA81hCEqulakDqtW', 'employee', 2, 2, 1),
(5, 'EMP004', 'Arjun Mehta', 'arjun@goalpilot.com', '$2y$10$OIDDEXbu/TpyFoCh23duEu5JrV2NLdAVWGCeo5QG8vMQ48RWM78xe', 'employee', 2, 2, 1),
(6, 'EMP005', 'Neha Verma', 'neha@goalpilot.com', '$2y$10$OIDDEXbu/TpyFoCh23duEu5JrV2NLdAVWGCeo5QG8vMQ48RWM78xe', 'employee', 2, 2, 1),
(7, 'EMP011', 'Vikram Patel', 'vikram@goalpilot.com', '$2y$10$OIDDEXbu/TpyFoCh23duEu5JrV2NLdAVWGCeo5QG8vMQ48RWM78xe', 'employee', 4, 3, 1),
(8, 'EMP012', 'Sneha Iyer', 'sneha@goalpilot.com', '$2y$10$OIDDEXbu/TpyFoCh23duEu5JrV2NLdAVWGCeo5QG8vMQ48RWM78xe', 'employee', 4, 3, 1),
(9, 'EMP013', 'Rohit Jain', 'rohit@goalpilot.com', '$2y$10$OIDDEXbu/TpyFoCh23duEu5JrV2NLdAVWGCeo5QG8vMQ48RWM78xe', 'employee', 4, 3, 1);

-- 4. GOAL CYCLES
-- Active cycle configured for appraisal
INSERT INTO goal_cycles (id, cycle_name, year, goal_setting_open, goal_setting_close,
  q1_open, q1_close, q2_open, q2_close, q3_open, q3_close, q4_open, q4_close, is_active, created_by)
VALUES
(1, 'FY 2025-26', 2025, '2025-05-01', '2025-06-30',
 '2025-07-01', '2025-07-31',
 '2025-10-01', '2025-10-31',
 '2026-01-01', '2026-01-31',
 '2026-05-01', '2026-05-31',
 1, 1);

-- 5. GOAL SHEETS
INSERT INTO goal_sheets (id, employee_id, cycle_id, status, submitted_at, approved_at, approved_by, returned_at, return_reason, total_weightage)
VALUES
(1, 4, 1, 'locked', '2025-06-15 10:00:00', '2025-06-18 15:00:00', 2, NULL, NULL, 100.00),
(2, 5, 1, 'submitted', '2025-06-20 12:30:00', NULL, NULL, NULL, NULL, 100.00),
(3, 6, 1, 'draft', NULL, NULL, NULL, NULL, NULL, 70.00),
(4, 7, 1, 'returned', '2025-06-22 11:00:00', NULL, NULL, '2025-06-24 09:10:00', 'Please refine targets and align weightage to priorities.', 100.00),
(5, 8, 1, 'locked', '2025-06-10 09:00:00', '2025-06-12 17:45:00', 3, NULL, NULL, 100.00),
(6, 9, 1, 'draft', NULL, NULL, NULL, NULL, NULL, 60.00);

-- 6. GOALS
INSERT INTO goals (id, goal_sheet_id, thrust_area_id, title, description, uom_type, target_value, target_date, weightage, is_shared, parent_goal_id, primary_owner_id, weightage_locked, sort_order)
VALUES
-- Priya (locked)
(1, 1, 6, 'Deliver 4 major product features', 'Ship key features as per roadmap', 'min', 4, NULL, 40, 0, NULL, NULL, 0, 1),
(2, 1, 3, 'Reduce bug turnaround time', 'Lower average TAT for P1/P2 bugs', 'max', 5, NULL, 30, 0, NULL, NULL, 0, 2),
(3, 1, 5, 'Complete security compliance remediation', 'Close all compliance gaps by deadline', 'timeline', NULL, '2026-05-20', 30, 0, NULL, NULL, 0, 3),

-- Arjun (submitted)
(4, 2, 6, 'Implement performance optimizations', 'Improve response times and reduce CPU', 'min', 3, NULL, 50, 0, NULL, NULL, 0, 1),
(5, 2, 4, 'Complete two upskilling certifications', 'Learning & development goals', 'min', 2, NULL, 30, 0, NULL, NULL, 0, 2),
(6, 2, 5, 'Zero security incidents', 'No security incidents for the period', 'zero', NULL, NULL, 20, 0, NULL, NULL, 0, 3),

-- Neha (draft)
(7, 3, 2, 'Improve customer satisfaction score', 'Support improvements impacting CSAT', 'min', 10, NULL, 30, 0, NULL, NULL, 0, 1),
(8, 3, 3, 'Reduce process delays', 'Decrease internal handoff time', 'max', 7, NULL, 20, 0, NULL, NULL, 0, 2),
(9, 3, 4, 'Mentor a junior engineer', 'Mentorship & people development', 'timeline', NULL, '2026-06-30', 20, 0, NULL, NULL, 0, 3),

-- Vikram (returned)
(10, 4, 1, 'Increase quarterly revenue', 'Hit quarterly pipeline targets', 'min', 50, NULL, 40, 0, NULL, NULL, 0, 1),
(11, 4, 2, 'Improve NPS score', 'Drive better customer experience', 'min', 60, NULL, 30, 0, NULL, NULL, 0, 2),
(12, 4, 3, 'Reduce discount leakage', 'Improve margin by reducing discounting', 'max', 12, NULL, 30, 0, NULL, NULL, 0, 3),

-- Sneha (locked)
(13, 5, 1, 'Achieve ₹75L pipeline', 'Build and convert qualified pipeline', 'min', 75, NULL, 35, 0, NULL, NULL, 0, 1),
(14, 5, 2, 'Increase repeat customers', 'Improve retention and repeat purchase', 'min', 15, NULL, 25, 0, NULL, NULL, 0, 2),
(15, 5, 5, 'Zero policy violations', 'No compliance violations', 'zero', NULL, NULL, 20, 0, NULL, NULL, 0, 3),
(16, 5, 6, 'Launch 1 new campaign', 'Run at least one innovative campaign', 'timeline', NULL, '2026-05-25', 20, 0, NULL, NULL, 0, 4),

-- Rohit (draft)
(17, 6, 1, 'Increase lead conversion rate', 'Improve conversion rate from leads', 'min', 8, NULL, 30, 0, NULL, NULL, 0, 1),
(18, 6, 2, 'Resolve customer complaints faster', 'Reduce average complaint resolution time', 'max', 3, NULL, 20, 0, NULL, NULL, 0, 2),
(19, 6, 4, 'Complete product training', 'Finish training module by deadline', 'timeline', NULL, '2026-06-15', 10, 0, NULL, NULL, 0, 3);

-- 7. QUARTERLY ACHIEVEMENTS
INSERT INTO quarterly_achievements (goal_id, quarter, actual_value, actual_date, status, progress_score, employee_notes, submitted_at)
VALUES
-- Priya Q1/Q2
(1, 'Q1', 1, NULL, 'on_track', 25.00, 'Initial feature delivered', '2025-07-20 12:00:00'),
(1, 'Q2', 2, NULL, 'on_track', 50.00, 'Two features delivered', '2025-10-20 12:00:00'),
(2, 'Q1', 7, NULL, 'on_track', 71.43, 'TAT improving but above target', '2025-07-20 12:00:00'),
(2, 'Q2', 6, NULL, 'on_track', 83.33, 'TAT reduced further', '2025-10-20 12:00:00'),
(3, 'Q1', NULL, NULL, 'not_started', 0.00, 'Planning remediation', '2025-07-20 12:00:00'),
(3, 'Q2', NULL, '2026-05-10', 'completed', 100.00, 'Completed ahead of deadline', '2026-05-11 09:00:00'),

-- Sneha Q1/Q2
(13, 'Q1', 20, NULL, 'on_track', 26.67, 'Pipeline build started', '2025-07-18 10:30:00'),
(13, 'Q2', 45, NULL, 'on_track', 60.00, 'Good progress', '2025-10-18 10:30:00'),
(14, 'Q1', 4, NULL, 'on_track', 26.67, 'Early wins', '2025-07-18 10:30:00'),
(14, 'Q2', 9, NULL, 'on_track', 60.00, 'Steady retention', '2025-10-18 10:30:00'),
(15, 'Q1', 0, NULL, 'completed', 100.00, 'No violations', '2025-07-18 10:30:00'),
(15, 'Q2', 0, NULL, 'completed', 100.00, 'No violations', '2025-10-18 10:30:00'),
(16, 'Q1', NULL, NULL, 'not_started', 0.00, 'Campaign planning', '2025-07-18 10:30:00'),
(16, 'Q2', NULL, '2026-05-12', 'completed', 100.00, 'Campaign launched', '2026-05-13 10:30:00');

-- 8. MANAGER CHECK-IN COMMENTS
INSERT INTO checkin_comments (goal_sheet_id, quarter, manager_id, comment)
VALUES
(1, 'Q1', 2, 'Good start. Keep the cadence and tighten the bug TAT further.'),
(5, 'Q1', 3, 'Solid pipeline build. Focus on retention and ensure compliance remains zero.');

-- 9. AUDIT TRAIL
INSERT INTO audit_logs (entity_type, entity_id, action, changed_by, old_value, new_value, ip_address, notes)
VALUES
('goal_sheet', 1, 'submitted', 4, NULL, NULL, '127.0.0.1', 'Goal sheet submitted by employee'),
('goal_sheet', 1, 'approved', 2, NULL, NULL, '127.0.0.1', 'Goal sheet approved by manager'),
('goal_sheet', 1, 'locked', 2, NULL, NULL, '127.0.0.1', 'Sheet locked after approval'),
('goal_sheet', 4, 'returned', 3, NULL, NULL, '127.0.0.1', 'Please refine targets and align weightage to priorities.'),
('quarterly_achievement', 1, 'achievement_updated', 4, NULL, NULL, '127.0.0.1', 'Q1 achievement saved'),
('user', 2, 'login', 2, NULL, NULL, '127.0.0.1', 'User logged in');

-- 10. ESCALATION RULES
INSERT INTO escalation_rules (rule_name, trigger_event, trigger_days, notify_employee, notify_manager, notify_hr, is_active)
VALUES
('Goal Sheet Not Submitted (7d)', 'goal_not_submitted', 7, 1, 1, 0, 1);

-- 11. SYSTEM NOTIFICATIONS
-- Seed for Admin (id: 1)
INSERT INTO notifications (user_id, email, event_type, subject, body, is_read, created_at) VALUES 
(1, 'admin@goalpilot.com', 'system_alert', 'GoalPilot: Welcome to the new Notification Hub!', 'Hi Admin,\n\nWelcome to the newly implemented notification system. You will receive important alerts here.', 0, DATE_SUB(NOW(), INTERVAL 1 HOUR)),
(1, 'admin@goalpilot.com', 'goal_approved', 'GoalPilot: New goal sheet submitted for approval', 'Hi,\n\nA new goal sheet has been submitted by an employee in your department. Please review it at your earliest convenience.', 0, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(1, 'admin@goalpilot.com', 'general', 'GoalPilot: Weekly system maintenance scheduled', 'Hi,\n\nPlease be advised that the system will undergo routine maintenance this weekend. Expect 5 minutes of downtime.', 1, DATE_SUB(NOW(), INTERVAL 2 DAY));

-- Seed for Manager (id: 2)
INSERT INTO notifications (user_id, email, event_type, subject, body, is_read, created_at) VALUES 
(2, 'manager@goalpilot.com', 'checkin_updated', 'GoalPilot: Employee updated Q1 check-in', 'Hi,\n\nAn employee has updated their Q1 check-in for the goal:\n\n"Reduce bug turnaround time"\n\nPlease log in to GoalPilot to review and leave comments.', 0, DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(2, 'manager@goalpilot.com', 'goal_submitted', 'GoalPilot: Employee has submitted their goal sheet', 'Hi,\n\nAn employee has submitted their goal sheet for your review.\n\nPlease log in to GoalPilot to review and approve the goals.', 0, DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(2, 'manager@goalpilot.com', 'system_alert', 'GoalPilot: Welcome to the new Notification Hub!', 'Hi Manager,\n\nWelcome to the newly implemented notification system. You will receive important alerts here.', 1, DATE_SUB(NOW(), INTERVAL 3 DAY));

-- Seed for Employee (id: 4)
INSERT INTO notifications (user_id, email, event_type, subject, body, is_read, created_at) VALUES 
(4, 'employee@goalpilot.com', 'shared_goal_assigned', 'GoalPilot: New Shared Goal Assigned - Q3 Cost Reduction...', 'Hi,\n\nA new shared goal has been assigned to your goal sheet by Admin:\n\n"Q3 Cost Reduction Initiative"\n\nPlease log in to GoalPilot to review your updated goal sheet.', 0, DATE_SUB(NOW(), INTERVAL 15 MINUTE)),
(4, 'employee@goalpilot.com', 'manager_commented', 'GoalPilot: Manager commented on your Q1 check-in', 'Hi,\n\nYour manager has left a new comment on your Q1 check-in.\n\nPlease log in to GoalPilot to review the feedback.', 0, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(4, 'employee@goalpilot.com', 'goal_approved', 'GoalPilot: Your goals have been approved by Manager', 'Hi,\n\nYour goal sheet has been approved. Your goals are now locked and achievement tracking is active.\n\nLog in to GoalPilot to start logging your quarterly progress.', 1, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(4, 'employee@goalpilot.com', 'checkin_reminder', 'GoalPilot: Q1 Check-in Window is Now Open', 'Hi,\n\nThe Q1 check-in window is now open. Please log in to GoalPilot and enter your actual achievements for each goal.', 1, DATE_SUB(NOW(), INTERVAL 14 DAY));

-- 12. PERFORMANCE SERVER & API REQUEST LOGS
-- Populates the admin cost auditing dashboard with fresh mock telemetry out of the box!
INSERT INTO request_logs (url, method, user_id, ip_address, response_time_ms, cost_usd, created_at) VALUES
('login.php', 'POST', 1, '::1', 145, 0.00015000, DATE_SUB(NOW(), INTERVAL 45 MINUTE)),
('admin_dashboard.php', 'GET', 1, '::1', 320, 0.00085000, DATE_SUB(NOW(), INTERVAL 42 MINUTE)),
('ajax.php?action=get_notifications', 'GET', 1, '::1', 52, 0.00035000, DATE_SUB(NOW(), INTERVAL 40 MINUTE)),
('user_guide.php', 'GET', 1, '::1', 110, 0.00015000, DATE_SUB(NOW(), INTERVAL 35 MINUTE)),
('login.php', 'GET', NULL, '::1', 25, 0.00015000, DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
('emp_dashboard.php', 'GET', 4, '::1', 88, 0.00015000, DATE_SUB(NOW(), INTERVAL 25 MINUTE)),
('emp_goals.php', 'GET', 4, '::1', 94, 0.00015000, DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
('ajax.php?action=save_achievement', 'POST', 4, '::1', 185, 0.00120000, DATE_SUB(NOW(), INTERVAL 15 MINUTE)),
('admin_users.php', 'GET', 1, '::1', 420, 0.00085000, DATE_SUB(NOW(), INTERVAL 10 MINUTE)),
('reports.php', 'GET', 1, '::1', 510, 0.00085000, DATE_SUB(NOW(), INTERVAL 5 MINUTE));
