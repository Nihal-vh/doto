<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

class BackupsController extends Controller
{
    public function handle(): void
    {
        if (isset($_GET['cron'])) {
            $uid = trim((string)($_GET['uid'] ?? ''));
            $key = trim((string)($_GET['key'] ?? ''));
            if ($uid === '' || $key === '') {
                $this->json(['success' => false, 'message' => 'Missing uid or key parameter.'], 400);
            }
            $cfg = \getBackupSettings($this->db, $uid);
            if ($cfg['cron_key'] === '' || !hash_equals($cfg['cron_key'], $key)) {
                $this->json(['success' => false, 'message' => 'Invalid cron key.'], 403);
            }
            $payload = \exportUserWorkspace($this->db, $uid);
            $results = ['local' => \saveLocalSnapshot($uid, $payload)];
            if (!empty($cfg['gdrive_refresh_token'])) {
                try {
                    $driveFile = \uploadBackupToGoogleDrive($this->db, $uid, $payload);
                    $results['gdrive'] = $driveFile['name'] ?? 'uploaded';
                } catch (\Throwable $e) {
                    $results['gdrive_error'] = $e->getMessage();
                }
            }
            if (!empty($cfg['github_token'])) {
                try {
                    $gist = \uploadBackupToGitHubGist($this->db, $uid, $payload);
                    $results['github_gist'] = $gist['id'] ?? 'updated';
                } catch (\Throwable $e) {
                    $results['github_error'] = $e->getMessage();
                }
            }
            $this->json(['success' => true, 'exported_at' => $payload['exported_at'], 'results' => $results]);
        }

        $user = $this->requireAuth();
        $userId = (string)$user['id'];

        if (isset($_GET['download'])) {
            $payload = \exportUserWorkspace($this->db, $userId);
            $filename = 'doto-backup-' . gmdate('Y-m-d-His') . '.json';
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: no-store');
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if (!empty($_GET['download_local'])) {
            $name = basename((string)$_GET['download_local']);
            if (!preg_match('/^doto-backup-[0-9-]+\.json$/', $name)) {
                \setFlash('error', 'Invalid snapshot filename.');
                \redirect('backups.php');
            }
            $path = APP_ROOT . '/database/backups/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) . '/' . $name;
            if (!is_file($path)) {
                \setFlash('error', 'Snapshot file not found.');
                \redirect('backups.php');
            }
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Cache-Control: no-store');
            readfile($path);
            exit;
        }

        if (isset($_GET['gdrive_callback'])) {
            $this->handleGDriveCallback($userId);
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handlePost($userId);
        }

        $cfg = \getBackupSettings($this->db, $userId);
        $summary = \exportUserWorkspace($this->db, $userId)['counts'];
        $localSnapshots = \listLocalSnapshots($userId);
        $gdriveConnected = $cfg['gdrive_refresh_token'] !== '';
        $gdriveBackups = [];
        $gdriveListError = '';
        if ($gdriveConnected) {
            try {
                $gdriveBackups = \listGoogleDriveBackups($this->db, $userId);
            } catch (\Throwable $e) {
                $gdriveListError = $e->getMessage();
            }
        }
        $githubConnected = $cfg['github_token'] !== '';
        $redirectUri = \getBackupRedirectUri();

        $cronUrl = '';
        if ($cfg['cron_key'] !== '') {
            $scheme = \isRequestHttps() ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/backups.php')), '/');
            $cronUrl = $scheme . '://' . $host . ($scriptDir === '' ? '' : $scriptDir) . '/backups.php?cron=1&uid=' . urlencode($userId) . '&key=' . urlencode($cfg['cron_key']);
        }

        $this->view('backups/index', [
            'user' => $user,
            'userId' => $userId,
            'cfg' => $cfg,
            'summary' => $summary,
            'localSnapshots' => $localSnapshots,
            'gdriveConnected' => $gdriveConnected,
            'gdriveBackups' => $gdriveBackups,
            'gdriveListError' => $gdriveListError,
            'githubConnected' => $githubConnected,
            'redirectUri' => $redirectUri,
            'cronUrl' => $cronUrl,
        ], [
            'activeNav' => 'backups',
            'pageTitle' => 'Cloud & Local Backups',
        ]);
    }

    private function handleGDriveCallback(string $userId): void
    {
        if (!empty($_GET['error'])) {
            \setFlash('error', 'Google authorization cancelled: ' . (string)$_GET['error']);
            \redirect('backups.php');
        }
        $code = trim((string)($_GET['code'] ?? ''));
        $state = trim((string)($_GET['state'] ?? ''));
        $expectedState = (string)($_SESSION['gdrive_oauth_state'] ?? '');
        unset($_SESSION['gdrive_oauth_state']);
        if ($code === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
            \setFlash('error', 'Invalid Google OAuth state. Please try connecting again.');
            \redirect('backups.php');
        }
        $cfg = \getBackupSettings($this->db, $userId);
        if ($cfg['gdrive_client_id'] === '' || $cfg['gdrive_client_secret'] === '') {
            \setFlash('error', 'Google Client ID and Client Secret are missing.');
            \redirect('backups.php');
        }
        $tokenRes = \backupHttpRequest('POST', 'https://oauth2.googleapis.com/token', [
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query([
            'code' => $code,
            'client_id' => $cfg['gdrive_client_id'],
            'client_secret' => $cfg['gdrive_client_secret'],
            'redirect_uri' => \getBackupRedirectUri(),
            'grant_type' => 'authorization_code',
        ]));
        $tokenJson = json_decode($tokenRes['body'], true);
        if ($tokenRes['status'] !== 200 || empty($tokenJson['access_token'])) {
            $msg = $tokenJson['error_description'] ?? ($tokenJson['error'] ?? 'Failed to exchange authorization code');
            \setFlash('error', 'Google Drive connection failed: ' . $msg);
            \redirect('backups.php');
        }
        $updates = [];
        if (!empty($tokenJson['refresh_token'])) $updates['gdrive_refresh_token'] = (string)$tokenJson['refresh_token'];
        $aboutRes = \backupHttpRequest('GET', 'https://www.googleapis.com/drive/v3/about?fields=user(emailAddress)', ['Authorization: Bearer ' . $tokenJson['access_token']]);
        $aboutJson = json_decode($aboutRes['body'], true);
        if (!empty($aboutJson['user']['emailAddress'])) $updates['gdrive_email'] = (string)$aboutJson['user']['emailAddress'];
        if (!empty($updates)) \saveBackupSettings($this->db, $userId, $updates);
        \setFlash('success', 'Google Drive connected! You can now back up and restore directly from Drive.');
        \redirect('backups.php');
    }

    private function handlePost(string $userId): void
    {
        if (!\verifyCsrf()) {
            \setFlash('error', 'Invalid security token. Please refresh and try again.');
            \redirect('backups.php');
        }
        $op = (string)($_POST['op'] ?? '');
        try {
            switch ($op) {
                case 'upload_restore':
                    if (empty($_POST['confirm_replace'])) throw new \RuntimeException('Please tick the confirmation box before restoring.');
                    if (empty($_FILES['backup_file']['tmp_name']) || (int)($_FILES['backup_file']['error'] ?? 1) !== UPLOAD_ERR_OK) throw new \RuntimeException('Please choose a valid .json backup file.');
                    $payload = json_decode((string)file_get_contents((string)$_FILES['backup_file']['tmp_name']), true);
                    if (!is_array($payload)) throw new \RuntimeException('Uploaded file is not valid JSON.');
                    $counts = \restoreUserWorkspace($this->db, $userId, $payload);
                    \setFlash('success', "Workspace restored ({$counts['projects']} projects, {$counts['goals']} goals, {$counts['ideas']} ideas, {$counts['todos']} tasks).");
                    break;
                case 'create_local_snapshot':
                    $payload = \exportUserWorkspace($this->db, $userId);
                    $fname = \saveLocalSnapshot($userId, $payload);
                    \saveBackupSettings($this->db, $userId, ['last_backup_at' => gmdate('c'), 'last_backup_target' => 'Server Snapshot', 'last_backup_status' => 'ok']);
                    \setFlash('success', 'Saved snapshot: ' . $fname);
                    break;
                case 'restore_local_snapshot':
                    if (empty($_POST['confirm_replace'])) throw new \RuntimeException('Please confirm replacing your current workspace.');
                    $name = basename((string)($_POST['snapshot_name'] ?? ''));
                    if (!preg_match('/^doto-backup-[0-9-]+\.json$/', $name)) throw new \RuntimeException('Invalid snapshot name.');
                    $path = APP_ROOT . '/database/backups/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) . '/' . $name;
                    if (!is_file($path)) throw new \RuntimeException('Snapshot file not found.');
                    $payload = json_decode((string)file_get_contents($path), true);
                    $counts = \restoreUserWorkspace($this->db, $userId, is_array($payload) ? $payload : []);
                    \setFlash('success', "Restored from {$name} ({$counts['todos']} tasks, {$counts['goals']} goals, {$counts['ideas']} ideas).");
                    break;
                case 'save_gdrive_config':
                    $clientId = trim((string)($_POST['gdrive_client_id'] ?? ''));
                    $clientSecret = trim((string)($_POST['gdrive_client_secret'] ?? ''));
                    $updates = ['gdrive_client_id' => $clientId];
                    if ($clientSecret !== '') $updates['gdrive_client_secret'] = $clientSecret;
                    \saveBackupSettings($this->db, $userId, $updates);
                    \setFlash('success', 'Google Drive app credentials saved.');
                    break;
                case 'connect_gdrive':
                    $cfg = \getBackupSettings($this->db, $userId);
                    if ($cfg['gdrive_client_id'] === '' || $cfg['gdrive_client_secret'] === '') throw new \RuntimeException('Enter your Google OAuth Client ID and Client Secret first.');
                    $state = bin2hex(random_bytes(24));
                    $_SESSION['gdrive_oauth_state'] = $state;
                    \redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
                        'client_id' => $cfg['gdrive_client_id'], 'redirect_uri' => \getBackupRedirectUri(),
                        'response_type' => 'code', 'scope' => 'https://www.googleapis.com/auth/drive.file',
                        'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state,
                    ]));
                    break;
                case 'backup_gdrive_now':
                    $file = \uploadBackupToGoogleDrive($this->db, $userId, \exportUserWorkspace($this->db, $userId));
                    \setFlash('success', 'Backed up to Google Drive: ' . ($file['name'] ?? 'doto-backup.json'));
                    break;
                case 'restore_gdrive':
                    if (empty($_POST['confirm_replace'])) throw new \RuntimeException('Please confirm replacing your current workspace.');
                    $fileId = trim((string)($_POST['file_id'] ?? ''));
                    if ($fileId === '') throw new \RuntimeException('Missing Google Drive file ID.');
                    $counts = \restoreUserWorkspace($this->db, $userId, \downloadGoogleDriveBackup($this->db, $userId, $fileId));
                    \setFlash('success', "Restored from Google Drive ({$counts['projects']} projects, {$counts['goals']} goals, {$counts['ideas']} ideas).");
                    break;
                case 'disconnect_gdrive':
                    \saveBackupSettings($this->db, $userId, ['gdrive_refresh_token' => '', 'gdrive_email' => '', 'gdrive_folder_id' => '']);
                    \setFlash('success', 'Disconnected Google Drive.');
                    break;
                case 'save_github_config':
                    $token = trim((string)($_POST['github_token'] ?? ''));
                    if ($token === '') throw new \RuntimeException('Please paste a GitHub Personal Access Token.');
                    \saveBackupSettings($this->db, $userId, ['github_token' => $token]);
                    \setFlash('success', 'GitHub token saved.');
                    break;
                case 'backup_github_now':
                    $gist = \uploadBackupToGitHubGist($this->db, $userId, \exportUserWorkspace($this->db, $userId));
                    \setFlash('success', 'Backed up to Private GitHub Gist (' . substr((string)$gist['id'], 0, 8) . '...).');
                    break;
                case 'restore_github':
                    if (empty($_POST['confirm_replace'])) throw new \RuntimeException('Please confirm replacing your current workspace.');
                    $counts = \restoreUserWorkspace($this->db, $userId, \downloadBackupFromGitHubGist($this->db, $userId));
                    \setFlash('success', "Restored from GitHub Gist ({$counts['projects']} projects, {$counts['goals']} goals, {$counts['ideas']} ideas).");
                    break;
                case 'disconnect_github':
                    \saveBackupSettings($this->db, $userId, ['github_token' => '', 'github_gist_id' => '', 'github_gist_url' => '']);
                    \setFlash('success', 'Removed GitHub Gist connection.');
                    break;
                case 'generate_cron_key':
                    \saveBackupSettings($this->db, $userId, ['cron_key' => bin2hex(random_bytes(20))]);
                    \setFlash('success', 'Auto-backup cron URL generated.');
                    break;
                case 'revoke_cron_key':
                    \saveBackupSettings($this->db, $userId, ['cron_key' => '']);
                    \setFlash('success', 'Cron auto-backup URL revoked.');
                    break;
                default:
                    throw new \RuntimeException('Unknown backup operation.');
            }
        } catch (\Throwable $e) {
            \setFlash('error', $e->getMessage());
        }
        \redirect('backups.php');
    }
}
