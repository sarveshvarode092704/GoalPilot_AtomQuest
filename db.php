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
    // CLI scripts don't have HTTP_HOST/SCRIPT_NAME. Allow an explicit base URL.
    if (php_sapi_name() === 'cli') {
        $envBase = (string)(getenv('GP_BASE_URL') ?: '');
        if ($envBase !== '') {
            define('BASE_URL', rtrim($envBase, '/'));
        }
    }

    if (defined('BASE_URL')) {
        // Already set (e.g. via GP_BASE_URL)
    } else {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');
    define('BASE_URL', $scheme . '://' . $host . $dir);
    }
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

        // Self-healing: automatically create request_logs table if it does not exist
        $pdo->exec("CREATE TABLE IF NOT EXISTS request_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            url VARCHAR(255) NOT NULL,
            method VARCHAR(10) NOT NULL,
            user_id INT NULL,
            ip_address VARCHAR(45) NULL,
            response_time_ms INT NOT NULL,
            cost_usd DECIMAL(12,8) NOT NULL DEFAULT 0.00000000,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user (user_id),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        return $pdo;
    } catch (PDOException $e) {
        error_log('[GoalPilot] DB connection failed: ' . $e->getMessage());
        http_response_code(500);
        die('Database connection failed. Please check db.php configuration.');
    }
}
