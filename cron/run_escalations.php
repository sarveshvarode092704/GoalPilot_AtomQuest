<?php
declare(strict_types=1);

// This script can be called via cron job to run escalations daily.
// Example: php c:\xampp\htdocs\GoalPilot_AtomQuest\cron\run_escalations.php

require_once dirname(__DIR__) . '/functions.php';

// Include escalation.php to use the run_escalations logic
// but we just redefine the function here or we can require it.
// Since escalation.php has UI logic and require_role('admin'), 
// we will just recreate the run logic for CLI.

if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.");
}

$pdo = get_db();

function run_cli_escalations(PDO $pdo, array $cycle): array
{
    $cycleId = (int)$cycle['id'];
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $currentQuarter = get_current_window($cycle);

    $rules = $pdo->query('SELECT * FROM escalation_rules WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    $results = [];

    // System User ID for logging (Admin user, ID = 1)
    $systemUserId = 1;

    foreach ($rules as $rule) {
        $event = (string)$rule['trigger_event'];
        $days = (int)$rule['trigger_days'];
        $count = 0;

        if ($event === 'goal_not_submitted') {
            $triggerDate = (new DateTimeImmutable((string)$cycle['goal_setting_open']))->modify('+' . $days . ' days')->format('Y-m-d');
            if ($today < $triggerDate) {
                $results[] = ['rule' => (string)$rule['rule_name'], 'event' => $event, 'triggered' => 0, 'skipped' => true];
                continue;
            }
            $stmt = $pdo->prepare(
                "SELECT emp.id AS employee_id
                 FROM users emp
                 LEFT JOIN goal_sheets gs ON gs.employee_id = emp.id AND gs.cycle_id = ?
                 WHERE emp.role='employee' AND emp.is_active=1
                   AND (gs.id IS NULL OR gs.status IN ('draft','returned'))"
            );
            $stmt->execute([$cycleId]);
            $targets = $stmt->fetchAll();
            foreach ($targets as $t) {
                audit_log($pdo, 'user', (int)$t['employee_id'], 'escalation_triggered', $systemUserId, null, [
                    'rule_id' => (int)$rule['id'],
                    'trigger_event' => $event,
                    'trigger_days' => $days,
                ], 'CLI Escalation triggered: goal not submitted');
                $count++;
            }
        } elseif ($event === 'goal_not_approved') {
            $stmt = $pdo->prepare(
                "SELECT gs.id AS sheet_id
                 FROM goal_sheets gs
                 WHERE gs.cycle_id = ? AND gs.status='submitted' AND gs.submitted_at IS NOT NULL
                   AND DATE_ADD(DATE(gs.submitted_at), INTERVAL ? DAY) <= ?"
            );
            $stmt->execute([$cycleId, $days, $today]);
            $targets = $stmt->fetchAll();
            foreach ($targets as $t) {
                audit_log($pdo, 'goal_sheet', (int)$t['sheet_id'], 'escalation_triggered', $systemUserId, null, [
                    'rule_id' => (int)$rule['id'],
                    'trigger_event' => $event,
                    'trigger_days' => $days,
                ], 'CLI Escalation triggered: goal not approved');
                $count++;
            }
        } elseif ($event === 'checkin_not_done') {
            if (!$currentQuarter || !in_array($currentQuarter, QUARTERS, true)) {
                $results[] = ['rule' => (string)$rule['rule_name'], 'event' => $event, 'triggered' => 0, 'skipped' => true];
                continue;
            }
            $open = match ($currentQuarter) {
                'Q1' => (string)$cycle['q1_open'],
                'Q2' => (string)$cycle['q2_open'],
                'Q3' => (string)$cycle['q3_open'],
                'Q4' => (string)$cycle['q4_open'],
                default => '9999-12-31',
            };
            $triggerDate = (new DateTimeImmutable($open))->modify('+' . $days . ' days')->format('Y-m-d');
            if ($today < $triggerDate) {
                $results[] = ['rule' => (string)$rule['rule_name'], 'event' => $event, 'triggered' => 0, 'skipped' => true];
                continue;
            }
            $stmt = $pdo->prepare(
                "SELECT gs.id AS sheet_id
                 FROM goal_sheets gs
                 LEFT JOIN checkin_comments c ON c.goal_sheet_id = gs.id AND c.quarter = ?
                 WHERE gs.cycle_id = ? AND gs.status='locked' AND c.id IS NULL"
            );
            $stmt->execute([$currentQuarter, $cycleId]);
            $targets = $stmt->fetchAll();
            foreach ($targets as $t) {
                audit_log($pdo, 'goal_sheet', (int)$t['sheet_id'], 'escalation_triggered', $systemUserId, null, [
                    'rule_id' => (int)$rule['id'],
                    'trigger_event' => $event,
                    'trigger_days' => $days,
                    'quarter' => $currentQuarter,
                ], 'CLI Escalation triggered: check-in not done');
                $count++;
            }
        }

        $results[] = ['rule' => (string)$rule['rule_name'], 'event' => $event, 'triggered' => $count, 'skipped' => false];
    }

    return $results;
}

echo "[GoalPilot CLI] Starting escalation job...\n";
$cycle = get_active_cycle($pdo);
if (!$cycle) {
    echo "[GoalPilot CLI] Error: No active cycle found.\n";
    exit(1);
}

$results = run_cli_escalations($pdo, $cycle);
$total = 0;
foreach ($results as $r) {
    if ($r['skipped']) {
        echo " - [SKIPPED] {$r['rule']} (Conditions not met)\n";
    } else {
        echo " - [RUN] {$r['rule']} - Triggered {$r['triggered']} events.\n";
        $total += $r['triggered'];
    }
}

echo "[GoalPilot CLI] Escalation job completed successfully. Total triggers logged: {$total}.\n";
