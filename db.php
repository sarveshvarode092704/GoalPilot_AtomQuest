<?php
declare(strict_types=1);

// ============================================================
// GoalPilot — DB + App Constants
// ============================================================

// ---- DB connection (XAMPP defaults) ----
const DB_HOST = '127.0.0.1';
const DB_NAME = 'goalpilot';
const DB_USER = 'root';
const DB_PASS = '';
const DB_CHARSET = 'utf8mb4';

// ---- App constants ----
const APP_NAME = 'GoalPilot';

const MAX_GOALS_PER_SHEET = 8;
const MIN_GOAL_WEIGHTAGE = 10;
const MAX_GOAL_WEIGHTAGE = 100;
const TOTAL_WEIGHTAGE_REQUIRED = 100;

const UOM_TYPES = [
    'min' => 'Min (Higher is Better)',
    'max' => 'Max (Lower is Better)',
    'timeline' => 'Timeline (Date-based)',
    'zero' => 'Zero = Success',
];

const QUARTERS = ['Q1', 'Q2', 'Q3', 'Q4'];
const GOAL_STATUSES = ['draft', 'submitted', 'approved', 'returned', 'locked'];

const ACHIEVEMENT_STATUSES = [
    'not_started' => 'Not Started',
    'on_track' => 'On Track',
    'completed' => 'Completed',
];

// Auto-detect base URL (e.g. http://localhost/GoalPilot_AtomQuest)
if (!defined('BASE_URL')) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');
    define('BASE_URL', $scheme . '://' . $host . $dir);
}

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        error_log('[GoalPilot] DB connection failed: ' . $e->getMessage());
        http_response_code(500);
        die('Database connection failed. Please check db.php configuration.');
    }
}
