# GoalPilot: Feature & Implementation Overview

This document provides a highly detailed breakdown of all features, workflows, and rules implemented in the **GoalPilot** system for the AtomQuest 1.0 Hackathon. 

---

## 1. System Architecture & Tech Stack
- **Frontend**: HTML5, Vanilla JavaScript, Tailwind CSS (via CDN) for rapid, responsive UI development. Chart.js for data visualization.
- **Backend**: PHP 8.x
- **Database**: MySQL 8.x (using PDO prepared statements for security).
- **Security**: 
  - CSRF tokens on all state-mutating POST requests.
  - XSS prevention via strict HTML escaping (`htmlspecialchars`).
  - SQL Injection prevention via parameterized queries.
  - Bcrypt password hashing.

---

## 2. User Roles & Access Control

The portal strictly enforces Role-Based Access Control (RBAC) across three primary personas:

### 👤 Employee
- **Capabilities**: Draft new goals, submit goal sheets, and enter quarterly achievements (actuals).
- **Restrictions**: Can only view their own goal sheet. Cannot edit goals once approved by a manager (locked). Cannot change targets for "Shared Goals".

### 👥 Manager (L1)
- **Capabilities**: Access the "Team Goals" dashboard to review, edit (inline), return, or approve direct reports' goal sheets. Conduct quarterly check-ins and add structured feedback comments. 
- **Restrictions**: Can only view and approve goal sheets for employees where `manager_id` matches their user ID.

### 🛡️ Admin / HR
- **Capabilities**: Full system oversight. Can manage Goal Cycles (open/close windows), manage Users and Departments, push Shared Goals to departments, and unlock locked goals for exception handling. Has access to global audit logs and escalation rules.

---

## 3. Phase 1: Goal Creation & Approval (Core Module)

### Goal Sheet Generation
- Goal sheets are tied to specific **Goal Cycles** (e.g., FY 2025-26).
- Employees select a predefined **Thrust Area** (e.g., Revenue Growth, Compliance).

### Unit of Measurement (UoM) Engine
Goals are tracked using four distinct types of measurements, each with its own UI behavior and auto-scoring formula:
1. **Min (Numeric/%)**: Higher is better. (e.g., *Target: 50 Sales*). 
2. **Max (Numeric/%)**: Lower is better. (e.g., *Target: < 5 Bugs*).
3. **Timeline**: Date-based completion. (e.g., *Target Date: 31-Dec-2025*).
4. **Zero**: Zero incidents equals success. (e.g., *Target: 0 Safety Incidents*).

### Strict Validation Rules (Enforced Client & Server-Side)
- **Weightage Total**: The sum of all goal weightages on a sheet **must equal exactly 100%** before submission is allowed.
- **Minimum Weightage**: No single goal can have a weightage of less than **10%**.
- **Maximum Goals**: An employee cannot have more than **8 goals** per sheet.

### Approval Workflow
1. **Draft**: Employee is building the sheet.
2. **Submitted**: Locked for employee editing, sent to Manager queue.
3. **Returned**: Manager sends the sheet back with a mandatory "Reason for Return" comment.
4. **Approved (Locked)**: Manager approves the sheet. The goals become read-only and achievement tracking is unlocked.

### Shared Goals (Departmental KPIs)
- Admins/Managers can push a "Shared Goal" to multiple employees simultaneously.
- The Title, Thrust Area, and Target are locked for the employee. The employee can only adjust the *Weightage*.
- When the primary owner updates the actual achievement for this goal, the progress automatically syncs to all other employees who share this goal.

---

## 4. Phase 2: Achievement Tracking & Quarterly Check-ins

### Window Guards
- Achievement entry is strictly gated by the **Active Cycle Windows** (Q1, Q2, Q3, Q4). 
- If a window is not open (based on the current date vs. the Admin-configured dates), the check-in inputs are disabled.

### Automated Progress Scoring
When an employee enters an actual value, the system auto-computes a score (0-100) based on the UoM:
- **Min**: `(Actual ÷ Target) × 100`
- **Max**: `(Target ÷ Actual) × 100`
- **Timeline**: 100 if completed by target date, prorated reduction if late.
- **Zero**: 100 if 0 incidents, 0 if > 0 incidents.

### Manager Check-ins
- Managers have a dedicated dashboard to view their team's quarterly progress.
- Managers add structured **Check-in Comments** for each employee per quarter to document performance discussions.

---

## 5. Phase 3: Reporting & Governance

### Achievement Report & CSV Export
- A comprehensive data table combining employee details, goal details, and Q1-Q4 actuals and scores.
- Includes a **Weighted Overall Score** calculation `(Sum of [Goal Score × (Weightage ÷ 100)])`.
- Includes a one-click **Export to CSV** feature for HR processing.

### Real-Time Completion Dashboard
- Displays a grid of all employees and their check-in statuses (Done / Pending / Not Open) across all 4 quarters based on whether the Manager has saved a check-in comment.

### Comprehensive Audit Trail
- Every critical action is logged in an `audit_logs` table (Goal submission, approval, unlocking, achievement updates, escalation triggers).
- Captures Timestamp, Entity Type, Action, Changed By User, Old/New states, and IP address.

---

## 6. Bonus Features Implemented

### 🚀 Escalation Engine (Rule-Based)
A fully functional, configurable rules engine that monitors compliance.
- **Triggers**: "Goal Not Submitted", "Goal Not Approved", "Check-in Not Done".
- **Thresholds**: Admin defines how many days past a deadline the escalation should trigger.
- **Execution**: Can be run via a scheduled cron job CLI script (`cron/run_escalations.php`) or manually triggered via the Admin UI.
- Logs all triggered escalations directly into the Audit Trail.

### 📊 Analytics Dashboard
Visualizes organizational data using Chart.js.
- **Status Distribution**: Doughnut chart showing the ratio of Draft vs Submitted vs Locked goal sheets.
- **Department Approval %**: Bar chart showing how many employees in each department have finalized goals.
- **Check-in Tracking**: Pie chart showing Q1/Q2/Q3/Q4 completion rates across the company.

---

## 7. Future Roadmap (To Be Implemented)
While GoalPilot fulfills all core BRD requirements and multiple bonus objectives, the following features are slated for future releases:
- **Microsoft Entra ID (Azure AD)**: For organizational SSO, hierarchy syncing, and automated role provisioning.
- **MS Teams & Email Bot**: Webhook integration to push adaptive cards to Microsoft Teams when a goal sheet is submitted or a check-in is due.
