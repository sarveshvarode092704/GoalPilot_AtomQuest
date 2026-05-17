# GoalPilot - AtomQuest Hackathon 1.0 Submission

**GoalPilot** is a comprehensive, digital Goal Setting & Tracking Portal built to eliminate the fragmentation of manual goal-tracking. It supports the full lifecycle of employee goals—from creation and manager alignment to quarterly check-ins and performance analytics.

---

## 1. System Architecture & Tech Stack

- **Frontend Interface:** HTML5, Vanilla JavaScript, Tailwind CSS (via CDN)
  - Designed for a highly responsive, modern, and accessible user experience across all devices.
  - Interactive components include modals, dynamic progress bars, flash messages, and dropdowns.
  - Data visualizations powered by **Chart.js**.
- **Backend Application Layer:** PHP 8.x
  - Clean, modular architecture separating layout (`header.php`), routing, and business logic (`functions.php`, `ajax.php`).
- **Database:** MySQL 8.x
  - Robust relational database using PDO prepared statements to prevent SQL injection.
- **Security Protocols:**
  - **CSRF Tokens:** Required for all state-mutating requests (POST).
  - **XSS Prevention:** Strict HTML escaping on all data outputs (`htmlspecialchars`).
  - **Authentication:** Password hashing using Bcrypt (`password_hash`).
  - **RBAC:** Strict Role-Based Access Control enforced at the controller level for all pages.

---

## 2. Core Functional Modules (Phase 1 & Phase 2)

GoalPilot achieves 100% adherence to all mandatory BRD requirements.

### 2.1 Goal Creation & Logic Engine
- **Thrust Areas:** Goals are aligned to predefined organizational thrust areas (e.g., Revenue, Safety).
- **Unit of Measurement (UoM) Engine:** 
  GoalPilot dynamically adjusts inputs and progress scoring based on the type of goal:
  1. `Min`: Higher is better (e.g., Revenue targets). Score = `(Actual ÷ Target) × 100`.
  2. `Max`: Lower is better (e.g., Defect rate). Score = `(Target ÷ Actual) × 100`.
  3. `Timeline`: Date-based completion. Score drops if the completion date exceeds the target date.
  4. `Zero`: Zero incidents is the only success criteria. Score is either 100% (if 0) or 0%.
- **Validation Rules:**
  - Hard limit of **8 goals** per employee.
  - Hard minimum weightage of **10%** per goal.
  - Hard constraint: The sum of all goal weightages **must exactly equal 100%** before submission.

### 2.2 Manager Approval Workflows
- **Review & Inline Editing:** Managers review submitted goals. They can edit targets and weightages inline using AJAX, minimizing friction.
- **Return for Rework:** Managers can return a goal sheet to the employee, requiring a mandatory "Reason for Return" comment.
- **Locking:** Once approved, the goal sheet is strictly **Locked**. No further edits can be made to the goals or targets without Admin intervention.

### 2.3 Shared Goals (Departmental KPIs)
- Admins or Managers can push a "Shared Goal" (e.g., "Company Revenue Target") to multiple employees simultaneously.
- The Title, Thrust Area, and Target are locked for the employee; they can only adjust the *Weightage*.
- When the primary owner updates the actual achievement for this goal, the progress automatically **syncs to all other employees** who share this goal.

### 2.4 Quarterly Achievement Tracking
- **Window Guards:** Achievements can only be entered when the Admin-configured quarterly window (Q1, Q2, Q3, Q4) is currently open.
- **Status Logging:** Employees log actual numbers/dates and select a status (On Track, Completed, Not Started).
- **Manager Check-ins:** Managers have a dedicated interface to view Q1-Q4 progress, see the system-calculated progress scores, and write structured, permanent Check-in Comments.

---

## 3. Reporting & Governance (Phase 3)

- **Comprehensive Achievement Report:** A highly filterable data grid showing Employee, Goal, Targets, and Q1-Q4 actuals alongside a calculated **Weighted Overall Score**.
- **CSV Export:** One-click export to CSV directly from PHP for external HR processing.
- **Real-Time Completion Dashboard:** Tracks which employees have finalized their goals, and which managers have completed their quarterly check-in comments.
- **Immutable Audit Trail:** Every single critical action (goal submission, manager approval, admin unlocking, escalation triggering) is permanently logged in the `audit_logs` table with Timestamp, User ID, Action, and IP Address.

---

## 4. Bonus Features Implemented (Phase 5)

GoalPilot goes above and beyond by implementing complex bonus features required for enterprise governance.

### 🚀 4.1 Rule-Based Escalation Engine
A fully configurable rules engine designed to prevent bottlenecks in the performance cycle.
- **Triggers:** Detects "Goal Not Submitted", "Goal Not Approved", and "Check-in Not Done".
- **Thresholds:** Admins define how many days past a deadline the escalation should trigger (e.g., *7 days after Q1 closes*).
- **Execution:** Runs via a scheduled CLI script (`cron/run_escalations.php`).
- **Logging:** Triggers are logged directly to the Audit Trail.

### 📊 4.2 Analytics Dashboard
A visual reporting interface built with Chart.js.
- **Status Distribution:** Doughnut chart of the current cycle's goal sheet statuses (Draft vs Submitted vs Locked).
- **Department Approval Rates:** Bar chart showing the percentage of employees in each department who have approved goals.
- **Quarterly Check-in Tracking:** Pie chart displaying the completion rate of Manager Check-ins for the active quarter.

---

## 5. User Roles & Demo Credentials

GoalPilot supports three distinct roles. The login page features a **Quick Login** section to easily swap between these personas during demonstrations.

- **Admin** (`admin@goalpilot.com` / `Admin@123`): Has global oversight. Can configure Goal Cycles, manage Thrust Areas, view all Audit Logs, manage Users, push Shared Goals, and configure Escalation Rules.
- **Manager** (`manager@goalpilot.com` / `Manager@123`): Approves team goals, writes check-in comments, and views the Team Analytics dashboard.
- **Employee** (`employee@goalpilot.com` / `Employee@123`): Drafts goals, submits them for review, and enters quarterly achievements.

---

## 6. Future Integration Roadmap

While GoalPilot currently operates flawlessly as a standalone application, its architecture is designed to integrate seamlessly into corporate Microsoft environments.

1. **Microsoft Entra ID (Azure AD)**
   - **SSO:** Implementation of OAuth 2.0 / OIDC for secure employee login.
   - **Hierarchy Sync:** A nightly background job connecting to the Microsoft Graph API to automatically sync reporting lines and role groups into the local MySQL database.
2. **Microsoft Teams & Notifications**
   - **Adaptive Cards:** Utilizing Incoming Webhooks to send interactive summary cards to Managers in MS Teams when an employee submits a goal sheet.
   - **Deep Linking:** Embedding action buttons inside Teams notifications to link users directly to specific GoalPilot approval screens.
   - **Graph Mail API:** Automated event-driven email notifications for check-in reminders and escalation warnings.
