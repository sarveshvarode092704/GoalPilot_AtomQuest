-- GoalPilot: Add is_read to notifications table
USE goalpilot;

ALTER TABLE notifications
ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0 AFTER sent,
ADD INDEX idx_is_read (is_read);
