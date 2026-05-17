USE goalpilot;

-- Seed for Admin (id: 1)
INSERT INTO notifications (user_id, email, event_type, subject, body, is_read, created_at) VALUES 
(1, 'admin@goalpilot.com', 'system_alert', 'GoalPilot: Welcome to the new Notification Hub!', 'Hi Admin,\n\nWelcome to the newly implemented notification system. You will receive important alerts here.', 0, DATE_SUB(NOW(), INTERVAL 1 HOUR)),
(1, 'admin@goalpilot.com', 'goal_approved', 'GoalPilot: New goal sheet submitted for approval', 'Hi,\n\nA new goal sheet has been submitted by an employee in your department. Please review it at your earliest convenience.', 0, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(1, 'admin@goalpilot.com', 'general', 'GoalPilot: Weekly system maintenance scheduled', 'Hi,\n\nPlease be advised that the system will undergo routine maintenance this weekend. Expect 5 minutes of downtime.', 1, DATE_SUB(NOW(), INTERVAL 2 DAY));

-- Seed for Manager (id: 2)
INSERT INTO notifications (user_id, email, event_type, subject, body, is_read, created_at) VALUES 
(2, 'manager@goalpilot.com', 'checkin_updated', 'GoalPilot: Employee updated Q1 check-in', 'Hi,\n\nAn employee has updated their Q1 check-in for the goal:\n\n"Increase customer retention by 15%"\n\nPlease log in to GoalPilot to review and leave comments.', 0, DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(2, 'manager@goalpilot.com', 'goal_submitted', 'GoalPilot: Employee has submitted their goal sheet', 'Hi,\n\nAn employee has submitted their goal sheet for your review.\n\nPlease log in to GoalPilot to review and approve the goals.', 0, DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(2, 'manager@goalpilot.com', 'system_alert', 'GoalPilot: Welcome to the new Notification Hub!', 'Hi Manager,\n\nWelcome to the newly implemented notification system. You will receive important alerts here.', 1, DATE_SUB(NOW(), INTERVAL 3 DAY));

-- Seed for Employee (id: 4)
INSERT INTO notifications (user_id, email, event_type, subject, body, is_read, created_at) VALUES 
(4, 'employee@goalpilot.com', 'shared_goal_assigned', 'GoalPilot: New Shared Goal Assigned - Q3 Cost Reduction...', 'Hi,\n\nA new shared goal has been assigned to your goal sheet by Admin:\n\n"Q3 Cost Reduction Initiative"\n\nPlease log in to GoalPilot to review your updated goal sheet.', 0, DATE_SUB(NOW(), INTERVAL 15 MINUTE)),
(4, 'employee@goalpilot.com', 'manager_commented', 'GoalPilot: Manager commented on your Q1 check-in', 'Hi,\n\nYour manager has left a new comment on your Q1 check-in.\n\nPlease log in to GoalPilot to review the feedback.', 0, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(4, 'employee@goalpilot.com', 'goal_approved', 'GoalPilot: Your goals have been approved by Manager', 'Hi,\n\nYour goal sheet has been approved. Your goals are now locked and achievement tracking is active.\n\nLog in to GoalPilot to start logging your quarterly progress.', 1, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(4, 'employee@goalpilot.com', 'checkin_reminder', 'GoalPilot: Q1 Check-in Window is Now Open', 'Hi,\n\nThe Q1 check-in window is now open. Please log in to GoalPilot and enter your actual achievements for each goal.', 1, DATE_SUB(NOW(), INTERVAL 14 DAY));
