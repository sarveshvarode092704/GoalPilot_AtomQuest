<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role(['employee', 'manager', 'admin']);
require_once __DIR__ . '/header.php';

$pdo = get_db();
$u = current_user();

// Get active cycle
$activeCycle = $pdo->query("SELECT id FROM goal_cycles WHERE is_active=1 LIMIT 1")->fetch();
if (!$activeCycle) {
    set_flash('error', 'No active goal cycle found.');
    redirect('emp_dashboard.php');
}
$cycleId = (int)$activeCycle['id'];

$view = (string)($_GET['view'] ?? 'user');
if (!in_array($view, ['user', 'department'], true)) {
    $view = 'user';
}

page_start('Goal Completion Leaderboard', 'leaderboard');

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 mb-6">
  <div class="flex items-center gap-2">
    <?php
      $tabs = [
        'user' => ['label' => 'User Leaderboard', 'href' => 'leaderboard.php?view=user'],
        'department' => ['label' => 'Department Leaderboard', 'href' => 'leaderboard.php?view=department'],
      ];
    ?>
    <?php foreach ($tabs as $k => $t): ?>
      <?php
        $isSelected = ($view === $k);
        $cls = 'px-4 py-2 rounded-lg text-sm font-semibold border-2 transition-all duration-200 ';
        if ($isSelected) {
          $cls .= 'bg-indigo-600 text-white border-indigo-600 shadow-lg shadow-indigo-500/50';
        } else {
          $cls .= 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-slate-100 hover:border-indigo-400';
        }
      ?>
      <a class="<?= h($cls) ?>" href="<?= h(url($t['href'])) ?>"><?= h($t['label']) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($view === 'user'): ?>

  <!-- USER LEADERBOARD -->
  <div class="mb-6">
    <h2 class="text-2xl font-bold text-slate-800 mb-4">User Goal Completion Ranking</h2>
    
    <?php
      // Get user rankings with goal completion stats
      $sql = "
        SELECT 
          u.id,
          u.full_name,
          u.employee_code,
          d.name AS department_name,
          COUNT(DISTINCT g.id) AS total_goals,
          COUNT(DISTINCT CASE WHEN qa.quarter IS NOT NULL THEN g.id END) AS completed_goals,
          ROUND(
            CASE 
              WHEN COUNT(DISTINCT g.id) = 0 THEN 0
              ELSE (COUNT(DISTINCT CASE WHEN qa.quarter IS NOT NULL THEN g.id END) / COUNT(DISTINCT g.id)) * 100
            END,
            2
          ) AS completion_percentage,
          ROUND(AVG(qa.progress_score), 2) AS avg_score
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN goal_sheets gs ON u.id = gs.employee_id AND gs.cycle_id = ?
        LEFT JOIN goals g ON gs.id = g.goal_sheet_id
        LEFT JOIN quarterly_achievements qa ON g.id = qa.goal_id
        WHERE u.role = 'employee' AND u.is_active = 1
        GROUP BY u.id, u.full_name, u.employee_code, d.name
        ORDER BY completion_percentage DESC, avg_score DESC
      ";
      
      $stmt = $pdo->prepare($sql);
      $stmt->execute([$cycleId]);
      $users = $stmt->fetchAll();
    ?>

    <div class="grid grid-cols-1 gap-4">
      <?php if (!$users): ?>
        <div class="bg-slate-50 rounded-lg p-6 text-center text-slate-600">
          No user data available for the current cycle.
        </div>
      <?php else: ?>
        <?php foreach ($users as $idx => $row): ?>
          <?php
            $rank = $idx + 1;
            $completion = (float)$row['completion_percentage'];
            $avgScore = (float)($row['avg_score'] ?? 0);
            // Use theme-mapped surfaces (style.css remaps bg-white/text-* for dark mode).
            // Avoid light Tailwind highlight backgrounds (bg-indigo-50) which hurt contrast.
            $bgClass = 'bg-white border-slate-200';
            $rankDisplay = (string)$rank;
            if ($rank === 1) {
              $rankDisplay = '🥇';
            } elseif ($rank === 2) {
              $rankDisplay = '🥈';
            } elseif ($rank === 3) {
              $rankDisplay = '🥉';
            }
            $rankBadgeClass = ($rank <= 3)
              ? 'bg-indigo-600 text-white'
              : 'bg-slate-200 text-gray-900';
          ?>
          <div class="<?= h($bgClass) ?> rounded-lg border-2 p-4 shadow-sm hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-4">
                <div class="flex-shrink-0">
                  <div class="flex items-center justify-center w-10 h-10 rounded-full font-bold border border-slate-300 <?= h($rankBadgeClass) ?>">
                    <?= h($rankDisplay) ?>
                  </div>
                </div>
                <div>
                  <div class="text-lg font-semibold text-slate-800"><?= h($row['full_name']) ?></div>
                  <div class="text-sm text-slate-600"><?= h($row['employee_code']) ?> • <?= h($row['department_name'] ?? 'No Department') ?></div>
                </div>
              </div>

              <div class="text-right">
                <div class="text-2xl font-bold text-indigo-600"><?= (float)$completion ?>%</div>
                <div class="text-sm text-slate-600">Completion Rate</div>
              </div>

              <div class="text-right ml-6">
                <div class="text-xl font-bold text-green-600"><?= (float)$avgScore ?></div>
                <div class="text-sm text-slate-600">Avg Score</div>
              </div>

              <div class="text-right ml-6">
                <div class="text-lg font-bold text-slate-700"><?= (int)$row['completed_goals'] ?>/<?= (int)$row['total_goals'] ?></div>
                <div class="text-sm text-slate-600">Goals Done</div>
              </div>
            </div>

            <!-- Progress Bar -->
            <div class="mt-3 bg-slate-200 rounded-full h-2 overflow-hidden">
              <div class="bg-gradient-to-r from-indigo-500 to-indigo-600 h-full transition-all duration-500" style="width: <?= (float)$completion ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

<?php else: ?>

  <!-- DEPARTMENT LEADERBOARD -->
  <div class="mb-6">
    <h2 class="text-2xl font-bold text-slate-800 mb-4">Department Goal Completion Ranking</h2>
    
    <?php
      // Get department rankings
      $sql = "
        SELECT 
          d.id,
          d.name AS department_name,
          COUNT(DISTINCT u.id) AS total_employees,
          COUNT(DISTINCT CASE WHEN gs.id IS NOT NULL THEN u.id END) AS employees_with_goals,
          COUNT(DISTINCT g.id) AS total_goals,
          COUNT(DISTINCT CASE WHEN qa.quarter IS NOT NULL THEN g.id END) AS completed_goals,
          ROUND(
            CASE 
              WHEN COUNT(DISTINCT g.id) = 0 THEN 0
              ELSE (COUNT(DISTINCT CASE WHEN qa.quarter IS NOT NULL THEN g.id END) / COUNT(DISTINCT g.id)) * 100
            END,
            2
          ) AS completion_percentage,
          ROUND(AVG(qa.progress_score), 2) AS avg_score
        FROM departments d
        LEFT JOIN users u ON d.id = u.department_id AND u.is_active = 1 AND u.role = 'employee'
        LEFT JOIN goal_sheets gs ON u.id = gs.employee_id AND gs.cycle_id = ?
        LEFT JOIN goals g ON gs.id = g.goal_sheet_id
        LEFT JOIN quarterly_achievements qa ON g.id = qa.goal_id
        GROUP BY d.id, d.name
        ORDER BY completion_percentage DESC, avg_score DESC
      ";
      
      $stmt = $pdo->prepare($sql);
      $stmt->execute([$cycleId]);
      $departments = $stmt->fetchAll();
    ?>

    <div class="grid grid-cols-1 gap-4">
      <?php if (!$departments): ?>
        <div class="bg-slate-50 rounded-lg p-6 text-center text-slate-600">
          No department data available for the current cycle.
        </div>
      <?php else: ?>
        <?php foreach ($departments as $idx => $row): ?>
          <?php
            $rank = $idx + 1;
            $completion = (float)$row['completion_percentage'];
            $avgScore = (float)($row['avg_score'] ?? 0);
            // Use theme-mapped surfaces for consistent dark-mode contrast.
            $bgClass = 'bg-white border-slate-200';
            $rankDisplay = (string)$rank;
            if ($rank === 1) {
              $rankDisplay = '🥇';
            } elseif ($rank === 2) {
              $rankDisplay = '🥈';
            } elseif ($rank === 3) {
              $rankDisplay = '🥉';
            }
            $rankBadgeClass = ($rank <= 3)
              ? 'bg-indigo-600 text-white'
              : 'bg-slate-200 text-gray-900';
          ?>
          <div class="<?= h($bgClass) ?> rounded-lg border-2 p-4 shadow-sm hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-4">
                <div class="flex-shrink-0">
                  <div class="flex items-center justify-center w-10 h-10 rounded-full font-bold border border-slate-300 <?= h($rankBadgeClass) ?>">
                    <?= h($rankDisplay) ?>
                  </div>
                </div>
                <div>
                  <div class="text-lg font-semibold text-slate-800"><?= h($row['department_name']) ?></div>
                  <div class="text-sm text-slate-600"><?= (int)$row['total_employees'] ?> employees • <?= (int)$row['employees_with_goals'] ?> with goals</div>
                </div>
              </div>

              <div class="text-right">
                <div class="text-2xl font-bold text-green-600"><?= (float)$completion ?>%</div>
                <div class="text-sm text-slate-600">Completion Rate</div>
              </div>

              <div class="text-right ml-6">
                <div class="text-xl font-bold text-blue-600"><?= (float)$avgScore ?></div>
                <div class="text-sm text-slate-600">Avg Score</div>
              </div>

              <div class="text-right ml-6">
                <div class="text-lg font-bold text-slate-700"><?= (int)$row['completed_goals'] ?>/<?= (int)$row['total_goals'] ?></div>
                <div class="text-sm text-slate-600">Goals Done</div>
              </div>
            </div>

            <!-- Progress Bar -->
            <div class="mt-3 bg-slate-200 rounded-full h-2 overflow-hidden">
              <div class="bg-gradient-to-r from-green-500 to-green-600 h-full transition-all duration-500" style="width: <?= (float)$completion ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

<?php endif; ?>

<?php page_end(); ?>
