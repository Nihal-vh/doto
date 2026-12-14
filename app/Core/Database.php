<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) define('APP_ROOT', dirname(__DIR__, 2));
require_once APP_ROOT . '/config.php';

/**
 * PDO Database Singleton supporting MySQL and zero-config SQLite
 */
class Database
{
    private static ?PDO $instance = null;
    private static string $activeDriver = 'mysql';

    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $driverPref = strtolower((string)DB_DRIVER);

            if ($driverPref === 'sqlite') {
                self::$instance = self::connectSqlite();
            } elseif ($driverPref === 'mysql') {
                self::$instance = self::connectMysql();
            } else {
                // 'auto': try MySQL first, fall back cleanly to local SQLite
                try {
                    self::$instance = self::connectMysql(2);
                } catch (PDOException $e) {
                    self::$instance = self::connectSqlite();
                }
            }
        }

        return self::$instance;
    }

    private static function connectMysql(int $timeoutSeconds = 5): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            DB_HOST,
            DB_PORT,
            DB_NAME
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => $timeoutSeconds,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ];

        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET SESSION innodb_lock_wait_timeout = 10");
        self::$activeDriver = 'mysql';
        self::ensureMysqlSchema($pdo);
        return $pdo;
    }

    private static function ensureMysqlSchema(PDO $pdo): void
    {
        try {
            $hasProjects = (bool)$pdo->query("SHOW TABLES LIKE 'projects'")->fetchColumn();
            if (!$hasProjects) {
                return;
            }
            $hasIdeas = (bool)$pdo->query("SHOW TABLES LIKE 'ideas'")->fetchColumn();
            $hasOAuth = (bool)$pdo->query("SHOW TABLES LIKE 'oauth_codes'")->fetchColumn();
            $hasHabits = (bool)$pdo->query("SHOW TABLES LIKE 'habit_logs'")->fetchColumn();
            $hasSleep = (bool)$pdo->query("SHOW TABLES LIKE 'sleep_logs'")->fetchColumn();
            $hasWakeTime = $hasSleep && (bool)$pdo->query("SHOW COLUMNS FROM `sleep_logs` LIKE 'wake_time'")->fetchColumn();
            $hasProjectType = (bool)$pdo->query("SHOW COLUMNS FROM `projects` LIKE 'project_type'")->fetchColumn();
            $hasProjectScope = (bool)$pdo->query("SHOW COLUMNS FROM `projects` LIKE 'project_scope'")->fetchColumn();
            $hasTopicPhase = (bool)$pdo->query("SHOW COLUMNS FROM `learning_topics` LIKE 'phase'")->fetchColumn();
            $hasPushSubs = (bool)$pdo->query("SHOW TABLES LIKE 'push_subscriptions'")->fetchColumn();
            $hasDomainModules = (bool)$pdo->query("SHOW TABLES LIKE 'maintenance_logs'")->fetchColumn();
            $hasFinanceAccounts = (bool)$pdo->query("SHOW TABLES LIKE 'finance_accounts'")->fetchColumn();
            $hasLedgerAccountCol = false;
            if ((bool)$pdo->query("SHOW TABLES LIKE 'ledger_entries'")->fetchColumn()) {
                $hasLedgerAccountCol = (bool)$pdo->query("SHOW COLUMNS FROM `ledger_entries` LIKE 'account_id'")->fetchColumn();
            }
            if ($hasIdeas && $hasOAuth && $hasHabits && $hasSleep && $hasWakeTime && $hasProjectType && $hasProjectScope && $hasTopicPhase && $hasPushSubs && $hasDomainModules && $hasFinanceAccounts && $hasLedgerAccountCol) {
                return;
            }
            if (!$hasTopicPhase) {
                $pdo->exec("ALTER TABLE `learning_topics` ADD COLUMN `phase` VARCHAR(100) DEFAULT NULL AFTER `learning_id`");
                $pdo->exec("ALTER TABLE `learning_topics` ADD COLUMN `key_concepts` TEXT DEFAULT NULL AFTER `description`");
                $pdo->exec("ALTER TABLE `learning_topics` ADD COLUMN `estimated_time` VARCHAR(40) DEFAULT NULL AFTER `key_concepts`");
                $pdo->exec("ALTER TABLE `learning_topics` ADD COLUMN `is_milestone` TINYINT(1) NOT NULL DEFAULT 0 AFTER `estimated_time`");
            }
            if (!$hasProjectType) {
                $pdo->exec("ALTER TABLE `projects` ADD COLUMN `project_type` VARCHAR(50) NOT NULL DEFAULT 'software' AFTER `category`");
            }
            if (!$hasProjectScope) {
                $pdo->exec("ALTER TABLE `projects` ADD COLUMN `project_scope` VARCHAR(30) NOT NULL DEFAULT 'personal' AFTER `project_type`");
                $pdo->exec("ALTER TABLE `projects` ADD COLUMN `client_name` VARCHAR(191) DEFAULT NULL AFTER `project_scope`");
            }
            $pdo->exec("CREATE TABLE IF NOT EXISTS `project_parts` (
              `id` VARCHAR(36) NOT NULL,
              `project_id` VARCHAR(36) NOT NULL,
              `name` VARCHAR(191) NOT NULL,
              `quantity` INT NOT NULL DEFAULT 1,
              `status` VARCHAR(30) NOT NULL DEFAULT 'needed',
              `price` VARCHAR(50) DEFAULT NULL,
              `url` VARCHAR(500) DEFAULT NULL,
              `notes` TEXT DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_parts_project` (`project_id`),
              CONSTRAINT `fk_parts_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `goals` (
              `id` VARCHAR(36) NOT NULL,
              `user_id` VARCHAR(36) NOT NULL,
              `project_id` VARCHAR(36) DEFAULT NULL,
              `title` VARCHAR(191) NOT NULL,
              `description` TEXT DEFAULT NULL,
              `horizon` VARCHAR(20) NOT NULL DEFAULT 'short',
              `category` VARCHAR(50) NOT NULL DEFAULT 'general',
              `status` VARCHAR(30) NOT NULL DEFAULT 'active',
              `start_value` DOUBLE DEFAULT NULL,
              `current_value` DOUBLE DEFAULT NULL,
              `target_value` DOUBLE DEFAULT NULL,
              `unit` VARCHAR(30) DEFAULT NULL,
              `target_date` DATE DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_goals_user` (`user_id`, `horizon`, `status`),
              CONSTRAINT `fk_goals_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_goals_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `goal_items` (
              `id` VARCHAR(36) NOT NULL,
              `goal_id` VARCHAR(36) NOT NULL,
              `title` VARCHAR(255) NOT NULL,
              `item_type` VARCHAR(30) NOT NULL DEFAULT 'step',
              `quantity` INT NOT NULL DEFAULT 1,
              `completed` TINYINT(1) NOT NULL DEFAULT 0,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_goal_items_goal` (`goal_id`),
              CONSTRAINT `fk_goal_items_goal` FOREIGN KEY (`goal_id`) REFERENCES `goals` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `ideas` (
              `id` VARCHAR(36) NOT NULL,
              `user_id` VARCHAR(36) NOT NULL,
              `title` VARCHAR(191) NOT NULL,
              `content` TEXT DEFAULT NULL,
              `category` VARCHAR(50) NOT NULL DEFAULT 'general',
              `stage` VARCHAR(30) NOT NULL DEFAULT 'spark',
              `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_ideas_user` (`user_id`, `is_pinned`, `updated_at`),
              CONSTRAINT `fk_ideas_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `oauth_clients` (
              `id` VARCHAR(36) NOT NULL,
              `user_id` VARCHAR(36) DEFAULT NULL,
              `client_id` VARCHAR(128) NOT NULL,
              `client_secret_hash` VARCHAR(255) DEFAULT NULL,
              `client_name` VARCHAR(191) NOT NULL DEFAULT 'Gemini MCP Client',
              `redirect_uris` TEXT NOT NULL,
              `is_dynamic` TINYINT(1) NOT NULL DEFAULT 0,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_oauth_client_id` (`client_id`),
              CONSTRAINT `fk_oauth_clients_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `oauth_codes` (
              `id` VARCHAR(36) NOT NULL,
              `code_hash` VARCHAR(128) NOT NULL,
              `client_id` VARCHAR(128) NOT NULL,
              `user_id` VARCHAR(36) NOT NULL,
              `redirect_uri` TEXT NOT NULL,
              `scope` VARCHAR(255) NOT NULL DEFAULT 'doto:read doto:write',
              `code_challenge` VARCHAR(255) DEFAULT NULL,
              `code_challenge_method` VARCHAR(20) DEFAULT NULL,
              `expires_at` DATETIME NOT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_oauth_code_hash` (`code_hash`),
              CONSTRAINT `fk_oauth_codes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `habits` (
              `id` VARCHAR(36) NOT NULL,
              `user_id` VARCHAR(36) NOT NULL,
              `title` VARCHAR(191) NOT NULL,
              `target_time` VARCHAR(40) DEFAULT NULL,
              `category` VARCHAR(50) NOT NULL DEFAULT 'routine',
              `is_active` TINYINT(1) NOT NULL DEFAULT 1,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_habits_user` (`user_id`, `is_active`),
              CONSTRAINT `fk_habits_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `habit_logs` (
              `id` VARCHAR(36) NOT NULL,
              `habit_id` VARCHAR(36) NOT NULL,
              `user_id` VARCHAR(36) NOT NULL,
              `log_date` DATE NOT NULL,
              `status` VARCHAR(20) NOT NULL DEFAULT 'done',
              `miss_reason` TEXT DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_habit_log_date` (`habit_id`, `log_date`),
              KEY `idx_habit_logs_user_date` (`user_id`, `log_date`),
              CONSTRAINT `fk_habit_logs_habit` FOREIGN KEY (`habit_id`) REFERENCES `habits` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_habit_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `sleep_logs` (
              `id` VARCHAR(36) NOT NULL,
              `user_id` VARCHAR(36) NOT NULL,
              `sleep_date` DATE NOT NULL,
              `bedtime` VARCHAR(10) NOT NULL,
              `wake_time` VARCHAR(10) DEFAULT NULL,
              `note` TEXT DEFAULT NULL,
              `logged_at` DATETIME NOT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_sleep_user_date` (`user_id`, `sleep_date`),
              KEY `idx_sleep_user_date` (`user_id`, `sleep_date`),
              CONSTRAINT `fk_sleep_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if ($hasSleep && !$hasWakeTime) {
                $pdo->exec("ALTER TABLE `sleep_logs` ADD COLUMN `wake_time` VARCHAR(10) DEFAULT NULL AFTER `bedtime`");
            }
            $pdo->exec("CREATE TABLE IF NOT EXISTS `push_subscriptions` (
              `id` VARCHAR(36) NOT NULL,
              `user_id` VARCHAR(36) NOT NULL,
              `endpoint` TEXT NOT NULL,
              `endpoint_hash` VARCHAR(64) NOT NULL,
              `p256dh` TEXT NOT NULL,
              `auth_token` TEXT NOT NULL,
              `device_label` VARCHAR(120) DEFAULT NULL,
              `device_type` VARCHAR(20) NOT NULL DEFAULT 'desktop',
              `user_agent` VARCHAR(255) DEFAULT NULL,
              `last_sent_at` DATETIME DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_push_endpoint_hash` (`endpoint_hash`),
              KEY `idx_push_user` (`user_id`),
              CONSTRAINT `fk_push_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if (!$hasDomainModules) {
                $migPath = APP_ROOT . '/migrations/002_add_domain_modules.sql';
                if (is_file($migPath)) {
                    $migSql = file_get_contents($migPath);
                    if ($migSql) {
                        $pdo->exec($migSql);
                    }
                }
            }
            if (!$hasFinanceAccounts) {
                $finMigPath = APP_ROOT . '/migrations/003_personal_finance.sql';
                if (is_file($finMigPath)) {
                    $finMigSql = file_get_contents($finMigPath);
                    if ($finMigSql) {
                        $pdo->exec($finMigSql);
                    }
                }
            }
            if (!$hasLedgerAccountCol && (bool)$pdo->query("SHOW TABLES LIKE 'ledger_entries'")->fetchColumn()) {
                $pdo->exec("ALTER TABLE `ledger_entries` ADD COLUMN `account_id` VARCHAR(36) DEFAULT NULL AFTER `project_id`, ADD COLUMN `payment_method` VARCHAR(40) DEFAULT 'upi' AFTER `account_id`, ADD KEY `idx_ledger_account` (`account_id`), ADD CONSTRAINT `fk_ledger_account` FOREIGN KEY (`account_id`) REFERENCES `finance_accounts` (`id`) ON DELETE SET NULL");
            }
        } catch (Throwable $e) {
            error_log('MySQL schema auto-migration warning: ' . $e->getMessage());
        }
    }

    private static function connectSqlite(): PDO
    {
        $dbPath = DB_SQLITE_PATH;
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');

        // Auto-initialize SQLite schema or apply incremental migrations safely
        $schemaPath = APP_ROOT . '/schema_sqlite.sql';
        $hasSleep = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='sleep_logs'")->fetchColumn();
        if (!$hasSleep && is_file($schemaPath)) {
            $sql = file_get_contents($schemaPath);
            if ($sql) {
                $pdo->exec($sql);
            }
        }
        $projCols = $pdo->query("PRAGMA table_info(projects)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('project_type', $projCols, true)) {
            $pdo->exec("ALTER TABLE projects ADD COLUMN project_type TEXT NOT NULL DEFAULT 'software'");
        }
        if (!in_array('project_scope', $projCols, true)) {
            $pdo->exec("ALTER TABLE projects ADD COLUMN project_scope TEXT NOT NULL DEFAULT 'personal'");
            $pdo->exec("ALTER TABLE projects ADD COLUMN client_name TEXT DEFAULT NULL");
        }
        $sleepCols = $pdo->query("PRAGMA table_info(sleep_logs)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!empty($sleepCols) && !in_array('wake_time', $sleepCols, true)) {
            $pdo->exec("ALTER TABLE sleep_logs ADD COLUMN wake_time TEXT DEFAULT NULL");
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS push_subscriptions (
          id TEXT PRIMARY KEY NOT NULL,
          user_id TEXT NOT NULL,
          endpoint TEXT NOT NULL,
          endpoint_hash TEXT NOT NULL,
          p256dh TEXT NOT NULL,
          auth_token TEXT NOT NULL,
          device_label TEXT DEFAULT NULL,
          device_type TEXT NOT NULL DEFAULT 'desktop',
          user_agent TEXT DEFAULT NULL,
          last_sent_at DATETIME DEFAULT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE (endpoint_hash),
          FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        )");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_push_user ON push_subscriptions (user_id)");
        $hasMaintenanceSqlite = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='maintenance_logs'")->fetchColumn();
        if (!$hasMaintenanceSqlite && is_file($schemaPath)) {
            $sql = file_get_contents($schemaPath);
            if ($sql) {
                $pdo->exec($sql);
            }
        }
        $hasFinAccSqlite = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='finance_accounts'")->fetchColumn();
        if (!$hasFinAccSqlite && is_file($schemaPath)) {
            $sql = file_get_contents($schemaPath);
            if ($sql) {
                $pdo->exec($sql);
            }
        }
        $ledgerCols = $pdo->query("PRAGMA table_info(ledger_entries)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!empty($ledgerCols)) {
            if (!in_array('account_id', $ledgerCols, true)) {
                $pdo->exec("ALTER TABLE ledger_entries ADD COLUMN account_id TEXT DEFAULT NULL");
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ledger_account ON ledger_entries (account_id)");
            }
            if (!in_array('payment_method', $ledgerCols, true)) {
                $pdo->exec("ALTER TABLE ledger_entries ADD COLUMN payment_method TEXT DEFAULT 'upi'");
            }
        }
        $topicCols = $pdo->query("PRAGMA table_info(learning_topics)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!empty($topicCols)) {
            if (!in_array('phase', $topicCols, true)) {
                $pdo->exec("ALTER TABLE learning_topics ADD COLUMN phase TEXT DEFAULT NULL");
            }
            if (!in_array('key_concepts', $topicCols, true)) {
                $pdo->exec("ALTER TABLE learning_topics ADD COLUMN key_concepts TEXT DEFAULT NULL");
            }
            if (!in_array('estimated_time', $topicCols, true)) {
                $pdo->exec("ALTER TABLE learning_topics ADD COLUMN estimated_time TEXT DEFAULT NULL");
            }
            if (!in_array('is_milestone', $topicCols, true)) {
                $pdo->exec("ALTER TABLE learning_topics ADD COLUMN is_milestone INTEGER NOT NULL DEFAULT 0");
            }
            if (!in_array('order_index', $topicCols, true)) {
                $pdo->exec("ALTER TABLE learning_topics ADD COLUMN order_index INTEGER NOT NULL DEFAULT 0");
                if (in_array('sort_order', $topicCols, true)) {
                    $pdo->exec("UPDATE learning_topics SET order_index = sort_order");
                }
            }
            if (!in_array('updated_at', $topicCols, true)) {
                $pdo->exec("ALTER TABLE learning_topics ADD COLUMN updated_at DATETIME DEFAULT NULL");
            }
        }
        $resCols = $pdo->query("PRAGMA table_info(learning_resources)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!empty($resCols)) {
            if (!in_array('order_index', $resCols, true)) {
                $pdo->exec("ALTER TABLE learning_resources ADD COLUMN order_index INTEGER NOT NULL DEFAULT 0");
            }
            if (!in_array('updated_at', $resCols, true)) {
                $pdo->exec("ALTER TABLE learning_resources ADD COLUMN updated_at DATETIME DEFAULT NULL");
            }
        }

        self::$activeDriver = 'sqlite';
        return $pdo;
    }

    public static function getDriver(): string
    {
        self::getInstance();
        return self::$activeDriver;
    }

    public static function getConnection(): PDO
    {
        return self::getInstance();
    }

    /**
     * Generate standard UUID v4
     */
    public static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40); // set version to 0100
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80); // set bits 6-7 to 10
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function generateUuid(): string
    {
        return self::uuid();
    }
}

// Backward compatibility alias for DB class name
class_alias('Database', 'DB');
