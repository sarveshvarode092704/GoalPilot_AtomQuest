<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role(['employee', 'manager', 'admin']);

require_once __DIR__ . '/header.php';

$u = current_user();
$userRole = (string)($u['role'] ?? 'employee');

page_start('User Guide & Documentation', 'user_guide');

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
  <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div>
      <h2 class="text-lg font-bold text-slate-900">GoalPilot System Guide</h2>
      <p class="text-sm text-slate-500 mt-1">Select a tab below to explore system workflows, guidelines, and capabilities tailored to each user role.</p>
    </div>
    <div class="flex items-center gap-2 bg-slate-900/50 p-1.5 rounded-xl border border-slate-800 shrink-0">
      <button onclick="switchTab('employee')" id="btn-tab-employee" class="px-4 py-2 rounded-lg text-xs font-semibold uppercase tracking-wider transition-all duration-150">
        Employee
      </button>
      <button onclick="switchTab('manager')" id="btn-tab-manager" class="px-4 py-2 rounded-lg text-xs font-semibold uppercase tracking-wider transition-all duration-150">
        Manager
      </button>
      <button onclick="switchTab('admin')" id="btn-tab-admin" class="px-4 py-2 rounded-lg text-xs font-semibold uppercase tracking-wider transition-all duration-150">
        Administrator
      </button>
    </div>
  </div>
</div>

<!-- ==================== EMPLOYEE GUIDE ==================== -->
<div id="guide-employee" class="tab-content hidden space-y-6">
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">
      <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <h3 class="text-md font-bold text-slate-900 flex items-center gap-2 mb-3">
          <span class="text-amber-500 text-lg">📝</span> 1. Managing Your Goal Sheet
        </h3>
        <p class="text-sm text-slate-600 leading-relaxed">
          As an employee, your cycle starts with planning. In <strong>My Goal Sheet</strong>, you can configure your individual priorities for the active appraisal cycle.
        </p>
        <ul class="mt-4 space-y-3 text-sm text-slate-700 list-disc pl-5">
          <li><strong>Add Goals</strong>: Click the "Add Goal" button to insert a new objective. Link each goal to a corporate <span class="text-amber-500 font-semibold">Thrust Area</span> to ensure alignment with organization objectives.</li>
          <li><strong>Capacity limit</strong>: A maximum of <strong><?= h((string)MAX_GOALS_PER_SHEET) ?> goals</strong> can be added to your active sheet.</li>
          <li><strong>Shared Goals</strong>: Goals pushed by administrators or shared by managers will automatically appear locked. You cannot delete shared goals, but they are fully synced to keep ownership aligned.</li>
        </ul>
      </div>

      <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <h3 class="text-md font-bold text-slate-900 flex items-center gap-2 mb-3">
          <span class="text-amber-500 text-lg">⚖️</span> 2. Strict Weightage Allocation
        </h3>
        <div class="p-3 bg-amber-500/10 border border-amber-500/20 text-amber-800 rounded-lg text-xs mb-3">
          <strong>CRITICAL RULE:</strong> The total cumulative weightage of all goals combined must sum up to exactly <strong><?= h((string)TOTAL_WEIGHTAGE_REQUIRED) ?>%</strong> to submit your sheet.
        </div>
        <p class="text-sm text-slate-600 leading-relaxed">
          Ensure individual weightage parameters meet institutional constraints:
        </p>
        <ul class="mt-2 space-y-2 text-sm text-slate-700 list-decimal pl-5">
          <li>Each goal must have a weightage between <strong><?= h((string)MIN_GOAL_WEIGHTAGE) ?>%</strong> and <strong><?= h((string)MAX_GOAL_WEIGHTAGE) ?>%</strong>.</li>
          <li>The projected weight total indicator updates dynamically as you fill out form parameters.</li>
          <li>Once exactly 100.0% is allocated, the "Submit Goal Sheet" button activates.</li>
        </ul>
      </div>

      <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <h3 class="text-md font-bold text-slate-900 flex items-center gap-2 mb-3">
          <span class="text-amber-500 text-lg">📊</span> 3. Quarterly Check-Ins & Score Calculation
        </h3>
        <p class="text-sm text-slate-600 leading-relaxed">
          Once your manager approves and locks your goal sheet, you can enter achievements during open quarterly check-in windows.
        </p>
        <div class="mt-4 overflow-x-auto">
          <table class="min-w-full text-xs border border-slate-800 rounded-lg">
            <thead class="bg-slate-900">
              <tr>
                <th class="px-3 py-2 text-left text-amber-500 font-semibold">UoM Type</th>
                <th class="px-3 py-2 text-left text-amber-500 font-semibold">Performance Metric Calculation Formula</th>
                <th class="px-3 py-2 text-left text-amber-500 font-semibold">Example</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800">
              <tr>
                <td class="px-3 py-2 font-semibold text-slate-900">MIN (Higher is better)</td>
                <td class="px-3 py-2 text-slate-700"><code>(Actual / Target) * 100%</code></td>
                <td class="px-3 py-2 text-slate-500">Target 10 Sales, Actual 12 Sales &rarr; Score: 100% (Capped)</td>
              </tr>
              <tr>
                <td class="px-3 py-2 font-semibold text-slate-900">MAX (Lower is better)</td>
                <td class="px-3 py-2 text-slate-700"><code>(Target / Actual) * 100%</code></td>
                <td class="px-3 py-2 text-slate-500">Target 5 Bugs, Actual 4 Bugs &rarr; Score: 100%</td>
              </tr>
              <tr>
                <td class="px-3 py-2 font-semibold text-slate-900">Timeline (Date-based)</td>
                <td class="px-3 py-2 text-slate-700"><code>100% on-time</code>, linear penalty if late (based on 30-day window)</td>
                <td class="px-3 py-2 text-slate-500">Target 10 May, Actual 15 May &rarr; Penalty applied</td>
              </tr>
              <tr>
                <td class="px-3 py-2 font-semibold text-slate-900">Zero = Success</td>
                <td class="px-3 py-2 text-slate-700"><code>100%</code> if exactly 0, else <code>0%</code></td>
                <td class="px-3 py-2 text-slate-500">Target 0 Incidents, Actual 1 Incident &rarr; Score: 0%</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Right Sidebar Info Box -->
    <div class="space-y-6">
      <div class="bg-gradient-to-br from-amber-500/10 to-amber-500/0 rounded-xl border border-amber-500/20 p-6">
        <h4 class="font-bold text-amber-500 uppercase tracking-wider text-xs">🔔 System Notifications</h4>
        <p class="text-xs text-slate-400 mt-2 leading-relaxed">
          Check the notifications icon in the top header bar for real-time status updates:
        </p>
        <ul class="mt-3 space-y-2 text-xs text-slate-300">
          <li>&bull; When your manager approves/locks your sheet.</li>
          <li>&bull; When your sheet is returned for rework with feedback comments.</li>
          <li>&bull; Automatic system escalation alerts for pending check-ins.</li>
        </ul>
      </div>

      <div class="bg-white rounded-xl border border-slate-200 p-6">
        <h4 class="font-bold text-slate-900 text-xs uppercase tracking-wider">💡 Helpful Tips</h4>
        <ul class="mt-3 space-y-3 text-xs text-slate-500 leading-relaxed">
          <li><strong>Draft Mode</strong>: Save goals at any time. Changes are only visible to your manager after clicking <strong>Submit Goal Sheet</strong>.</li>
          <li><strong>Notes</strong>: Always document achievements in the Notes section during check-ins to make reviews smoother for your manager.</li>
        </ul>
      </div>
    </div>
  </div>
</div>

<!-- ==================== MANAGER GUIDE ==================== -->
<div id="guide-manager" class="tab-content hidden space-y-6">
  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <h3 class="text-md font-bold text-slate-900 flex items-center gap-2 mb-3">
      <span class="text-amber-500 text-lg">👥</span> 1. Managing Your Direct Reports
    </h3>
    <p class="text-sm text-slate-600 leading-relaxed">
      As a manager, you oversee your team's goal plans and check-in performance. Use the <strong>Team Goals</strong> screen to review submitted goal sheets:
    </p>
    <ul class="mt-4 space-y-3 text-sm text-slate-700 list-disc pl-5">
      <li><strong>Goal Review</strong>: Review employee goal sheets for thrust alignment, realistic targets, and appropriate weightage distributions.</li>
      <li><strong>Approval (Locking)</strong>: Click "Approve" to lock their sheet. This automatically locks the weightages and authorizes the employee to begin submitting quarterly achievements.</li>
      <li><strong>Return for Rework</strong>: If weightages are misaligned or objectives need adjustment, enter specific constructive comments and click "Return for Rework". The employee will receive a notification immediately to edit and re-submit.</li>
    </ul>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <h3 class="text-md font-bold text-slate-900 flex items-center gap-2 mb-3">
      <span class="text-amber-500 text-lg">🛡️</span> 2. Approving Quarterly Achievements & Feedback
    </h3>
    <p class="text-sm text-slate-600 leading-relaxed">
      In <strong>Team Check-ins</strong>, track your direct reports' quarterly log records:
    </p>
    <ul class="mt-2 space-y-3 text-sm text-slate-700 list-decimal pl-5">
      <li>See employee notes and performance scores for the selected quarter.</li>
      <li>Add manager feedback comments to support employee development and note exceptions.</li>
      <li>View the aggregated completion dashboard showing who has successfully completed their check-in updates.</li>
    </ul>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <h3 class="text-md font-bold text-slate-900 flex items-center gap-2 mb-3">
      <span class="text-amber-500 text-lg">📈</span> 3. Reports & Analytics
    </h3>
    <p class="text-sm text-slate-600 leading-relaxed">
      Utilize standard manager analytics links in your navigation drawer:
    </p>
    <div class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
      <div class="p-4 rounded-lg bg-slate-900 border border-slate-800">
        <strong class="text-amber-500 block mb-1">Reports Dashboard</strong>
        Department stats, cycle completion distributions, and average progress tracking.
      </div>
      <div class="p-4 rounded-lg bg-slate-900 border border-slate-800">
        <strong class="text-amber-500 block mb-1">Completion Matrix</strong>
        A color-coded visual check grid showing who is in Draft, Submitted, or Locked stages.
      </div>
      <div class="p-4 rounded-lg bg-slate-900 border border-slate-800">
        <strong class="text-amber-500 block mb-1">Leaderboard</strong>
        Friendly organizational ranking based on achievements and progress scores.
      </div>
    </div>
  </div>
</div>

<!-- ==================== ADMIN GUIDE ==================== -->
<div id="guide-admin" class="tab-content hidden space-y-6">
  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <h3 class="text-md font-bold text-slate-900 flex items-center gap-2 mb-3">
      <span class="text-amber-500 text-lg">⚙️</span> 1. Goal Cycles & Windows
    </h3>
    <p class="text-sm text-slate-600 leading-relaxed">
      Administrators set the timeline for the entire organization:
    </p>
    <ul class="mt-4 space-y-3 text-sm text-slate-700 list-disc pl-5">
      <li><strong>Manage Cycles</strong>: Create new appraisal years/cycles.</li>
      <li><strong>Open/Close Dates</strong>: Configure the exact timeline windows for **Goal Setting**, **Q1**, **Q2**, **Q3**, and **Q4** check-ins.</li>
      <li><strong>Window Logic</strong>: Check-in options are only interactive for employees during the open date brackets defined by the administrator.</li>
    </ul>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <h3 class="text-md font-bold text-slate-900 flex items-center gap-2 mb-3">
      <span class="text-amber-500 text-lg">📢</span> 2. Shared Goals & Thrust Areas
    </h3>
    <p class="text-sm text-slate-600 leading-relaxed">
      Drive alignment by creating key institutional objectives:
    </p>
    <ul class="mt-2 space-y-3 text-sm text-slate-700 list-decimal pl-5">
      <li><strong>Thrust Areas</strong>: Define the corporate dimensions (e.g. Innovation, Operational Excellence, Customer Support).</li>
      <li><strong>Push Shared Goal</strong>: Broadcast predefined templates directly onto employee sheets. You can push a shared goal to all employees, or filter by specific departments.</li>
    </ul>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <h3 class="text-md font-bold text-slate-900 flex items-center gap-2 mb-3">
      <span class="text-amber-500 text-lg">🖥️</span> 3. Server Request Billing & System Cost Logs
    </h3>
    <p class="text-sm text-slate-600 leading-relaxed">
      Monitor standard request logs and billing simulations on the main **Admin Dashboard**:
    </p>
    <ul class="mt-4 space-y-3 text-sm text-slate-700 list-disc pl-5">
      <li><strong>Total Server Cost</strong>: Aggregate billing based on requested file tiers (e.g. Standard page load is `$0.000150`, heavy analytics is `$0.000850`, and sheet submissions is `$0.001200`).</li>
      <li><strong>Performance Logs Table</strong>: Inspect the 10 most recent system records showing IP, request method, endpoint parameters, real script execution response times (in ms), and unit pricing details.</li>
      <li><strong>System Audits</strong>: Go to **Audit Logs** in navigation to view exact history logs detailing changes made to user profiles, goal configurations, and achievements.</li>
    </ul>
  </div>
</div>

<script>
  function switchTab(role) {
    // Hide all tab contents
    document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
    
    // Deactivate all tab buttons
    const btns = ['employee', 'manager', 'admin'];
    btns.forEach(b => {
      const btn = document.getElementById('btn-tab-' + b);
      if (btn) {
        btn.className = "px-4 py-2 rounded-lg text-xs font-semibold uppercase tracking-wider transition-all duration-150 " + 
                        "text-slate-500 hover:text-slate-300 hover:bg-slate-800/30";
      }
    });

    // Show active tab content
    const activeContent = document.getElementById('guide-' + role);
    if (activeContent) {
      activeContent.classList.remove('hidden');
    }

    // Activate active button style
    const activeBtn = document.getElementById('btn-tab-' + role);
    if (activeBtn) {
      activeBtn.className = "px-4 py-2 rounded-lg text-xs font-semibold uppercase tracking-wider transition-all duration-150 " + 
                            "bg-amber-500 text-slate-950 font-bold shadow-sm pulse-amber";
    }
  }

  // Auto initialize tab based on user role
  document.addEventListener("DOMContentLoaded", function() {
    const userRole = <?= json_encode($userRole) ?>;
    if (userRole === 'admin') {
      switchTab('admin');
    } else if (userRole === 'manager') {
      switchTab('manager');
    } else {
      switchTab('employee');
    }
  });
</script>

<?php
page_end();
