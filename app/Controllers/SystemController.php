<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

class SystemController extends Controller
{
    public function install(): void
    {
        $message = null;
        $error = null;
        $installed = false;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $selectedDriver = ($_POST['db_driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
                $dbHost = trim($_POST['db_host'] ?? DB_HOST);
                $dbPort = trim($_POST['db_port'] ?? DB_PORT);
                $dbName = trim($_POST['db_name'] ?? DB_NAME);
                $dbUser = trim($_POST['db_user'] ?? DB_USER);
                $dbPass = (string)($_POST['db_pass'] ?? DB_PASS);

                if ($selectedDriver === 'sqlite') {
                    $dbPath = DB_SQLITE_PATH;
                    $dir = dirname($dbPath);
                    if (!is_dir($dir)) mkdir($dir, 0775, true);
                    $pdo = new \PDO('sqlite:' . $dbPath, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
                    $pdo->exec('PRAGMA foreign_keys = ON;');
                    $schemaSql = file_get_contents(APP_ROOT . '/schema_sqlite.sql');
                    if (!$schemaSql) throw new \Exception('schema_sqlite.sql not found');
                    $pdo->exec($schemaSql);
                } else {
                    if ($dbName === '' || $dbUser === '') throw new \Exception('Database name and username are required for MySQL setup.');
                    try {
                        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);
                        $pdo = new \PDO($dsn, $dbUser, $dbPass, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
                    } catch (\PDOException $e) {
                        if ((int)($e->errorInfo[1] ?? 0) === 1049) {
                            $pdo = new \PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $dbHost, $dbPort), $dbUser, $dbPass, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
                            $safeDb = str_replace('`', '', $dbName);
                            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                            $pdo->exec("USE `{$safeDb}`");
                        } else {
                            throw $e;
                        }
                    }
                    $schemaSql = file_get_contents(APP_ROOT . '/schema.sql');
                    if (!$schemaSql) throw new \Exception('schema.sql not found or is empty');
                    $pdo->exec($schemaSql);
                }

                $localConfigContent = "<?php\ndeclare(strict_types=1);\n\n" . "define('DB_DRIVER', " . var_export($selectedDriver, true) . ");\n";
                if ($selectedDriver === 'mysql') {
                    $localConfigContent .= "define('DB_HOST', " . var_export($dbHost, true) . ");\n"
                        . "define('DB_PORT', " . var_export($dbPort, true) . ");\n"
                        . "define('DB_NAME', " . var_export($dbName, true) . ");\n"
                        . "define('DB_USER', " . var_export($dbUser, true) . ");\n"
                        . "define('DB_PASS', " . var_export($dbPass, true) . ");\n";
                }
                @file_put_contents(APP_ROOT . '/config.local.php', $localConfigContent);

                $adminEmail = trim(strtolower($_POST['admin_email'] ?? ''));
                $adminPass = trim($_POST['admin_password'] ?? '');
                $adminName = trim($_POST['admin_name'] ?? '');
                if (!empty($adminEmail) && !empty($adminPass)) {
                    $uuid = \DB::generateUuid();
                    $hash = password_hash($adminPass, PASSWORD_BCRYPT);
                    $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
                    $check->execute([$adminEmail]);
                    if ($check->rowCount() === 0) {
                        $pdo->prepare('INSERT INTO users (id, email, password_hash, name) VALUES (?, ?, ?, ?)')
                            ->execute([$uuid, $adminEmail, $hash, $adminName ?: 'Workspace Owner']);
                    }
                }
                $installed = true;
                $message = 'Database initialized cleanly using ' . strtoupper($selectedDriver) . '! You can now sign in.';
            } catch (\Exception $e) {
                $error = 'Installation error: ' . $e->getMessage();
            }
        }

        $this->renderStandalone('install/index', [
            'message' => $message,
            'error' => $error,
            'installed' => $installed,
        ]);
    }

    public function notifyCron(): void
    {
        $key = trim((string)($_GET['key'] ?? ''));
        if ($key === '') {
            $auth = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
            if (stripos($auth, 'Bearer ') === 0) $key = trim(substr($auth, 7));
        }
        if ($key === '') $this->json(['success' => false, 'error' => 'Missing notification cron key.'], 401);

        $stmt = $this->db->query('SELECT id, name, email, preferences FROM users');
        $matchedUser = null;
        while ($row = $stmt->fetch()) {
            $prefs = !empty($row['preferences']) ? (json_decode((string)$row['preferences'], true) ?: []) : [];
            $storedKey = (string)($prefs['notifications']['push_cron_key'] ?? '');
            if ($storedKey !== '' && hash_equals($storedKey, $key)) {
                $matchedUser = $row;
                break;
            }
        }
        if (!$matchedUser) $this->json(['success' => false, 'error' => 'Invalid notification cron key.'], 403);

        $summary = \dispatchAllDayNotificationsForUser($this->db, $matchedUser, !empty($_GET['force']));
        $this->json(['success' => true, 'user_id' => $matchedUser['id'], 'timestamp' => date('c'), 'result' => $summary]);
    }

    public function downloadApk(): void
    {
        $apkPath = APP_ROOT . '/assets/downloads/doto-v2.2.0.apk';
        if (!is_file($apkPath)) {
            $candidates = glob(APP_ROOT . '/assets/downloads/*.apk') ?: [];
            if (!empty($candidates)) {
                usort($candidates, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
                $apkPath = $candidates[0];
            }
        }
        if (!is_file($apkPath)) {
            http_response_code(404);
            exit('Android APK package not found.');
        }
        $filename = basename($apkPath);
        $size = filesize($apkPath);
        header('Content-Type: application/vnd.android.package-archive');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        if ($size !== false) {
            header('Content-Length: ' . $size);
        }
        readfile($apkPath);
        exit;
    }
}
