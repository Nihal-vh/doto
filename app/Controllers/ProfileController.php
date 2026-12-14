<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\UserModel;

class ProfileController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $features = \getUserFeatures($user);
        $userPrefs = !empty($user['preferences']) ? (json_decode((string)$user['preferences'], true) ?: []) : [];
        $notifCfg = \normalizeNotificationPrefs($userPrefs);
        $pushDevices = \listUserPushSubscriptions($this->db, $userId);
        $mcpMeta = \getUserMcpMeta($user);
        $newMcpToken = $_SESSION['new_mcp_token'] ?? null;
        unset($_SESSION['new_mcp_token']);
        $newOAuthClient = $_SESSION['new_oauth_client'] ?? null;
        unset($_SESSION['new_oauth_client']);

        $oauthClients = (new UserModel($this->db))->getOAuthClients($userId);

        $scheme = \isRequestHttps() ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/profile.php')), '/');
        $baseAppUrl = $scheme . '://' . $host . ($scriptDir === '' ? '' : $scriptDir);
        $mcpEndpointUrl = $baseAppUrl . '/mcp.php';
        $pushCronUrl = $notifCfg['push_cron_key'] !== '' ? ($baseAppUrl . '/notify-cron.php?key=' . urlencode($notifCfg['push_cron_key'])) : '';

        $this->view('profile/index', [
            'user' => $user,
            'features' => $features,
            'userPrefs' => $userPrefs,
            'notifCfg' => $notifCfg,
            'pushDevices' => $pushDevices,
            'mcpMeta' => $mcpMeta,
            'newMcpToken' => $newMcpToken,
            'newOAuthClient' => $newOAuthClient,
            'oauthClients' => $oauthClients,
            'baseAppUrl' => $baseAppUrl,
            'mcpEndpointUrl' => $mcpEndpointUrl,
            'pushCronUrl' => $pushCronUrl,
            'dbDriver' => strtoupper(\Database::getDriver()),
        ], [
            'activeNav' => 'profile',
            'pageTitle' => 'Profile & Settings',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'mark_reminder_read': {
                $this->db->prepare('UPDATE reminders SET is_read = 1 WHERE id = ? AND user_id = ?')
                         ->execute([$_POST['id'] ?? '', $userId]);
                $this->respond(true, 'Reminder marked as read.');
                return true;
            }
            case 'dismiss_notification': {
                $notifId = trim((string)($_POST['id'] ?? ''));
                if ($notifId === '') $this->respond(false, 'Notification ID is required.');
                if (str_starts_with($notifId, 'reminder_')) {
                    $this->db->prepare('UPDATE reminders SET is_read = 1 WHERE id = ? AND user_id = ?')
                             ->execute([substr($notifId, 9), $userId]);
                    $this->respond(true, 'Reminder dismissed.');
                }
                $uStmt = $this->db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
                $uStmt->execute([$userId]);
                $raw = $uStmt->fetchColumn();
                $prefs = $raw ? json_decode((string)$raw, true) : [];
                if (!is_array($prefs)) $prefs = [];
                $dismissed = is_array($prefs['dismissed_notifications'] ?? null) ? $prefs['dismissed_notifications'] : [];
                $localNow = \getUserLocalNow($prefs);
                $todayLocal = $localNow->format('Y-m-d');
                $tomorrow = $localNow->modify('+1 day')->format('Y-m-d');
                foreach ($dismissed as $k => $v) {
                    $ks = (string)$k;
                    if (str_starts_with($ks, 'plan_') && $ks !== 'plan_' . $tomorrow) {
                        unset($dismissed[$k]);
                    } elseif (str_starts_with($ks, 'proj_') && (int)$v <= time()) {
                        unset($dismissed[$k]);
                    } elseif ((str_starts_with($ks, 'habits_') || str_starts_with($ks, 'empty_today_') || str_starts_with($ks, 'bedtime_')) && !str_ends_with($ks, '_' . $todayLocal)) {
                        unset($dismissed[$k]);
                    }
                }
                if ($notifId === 'plan_tomorrow' || str_starts_with($notifId, 'plan_')) {
                    $dismissed['plan_' . $tomorrow] = true;
                } elseif (str_starts_with($notifId, 'proj_') || str_starts_with($notifId, 'acad_') || str_starts_with($notifId, 'maint_')) {
                    $dismissed[$notifId] = time() + 86400;
                } elseif (
                    str_starts_with($notifId, 'habits_') ||
                    str_starts_with($notifId, 'empty_today_') ||
                    str_starts_with($notifId, 'wakeup_') ||
                    str_starts_with($notifId, 'bedtime_')
                ) {
                    $dismissed[$notifId] = true;
                }
                $prefs['dismissed_notifications'] = $dismissed;
                (new UserModel($this->db))->updatePreferences($userId, $prefs);
                $this->respond(true, 'Notification dismissed.');
                return true;
            }
            case 'dismiss_all_reminders': {
                $this->db->prepare('UPDATE reminders SET is_read = 1 WHERE user_id = ?')->execute([$userId]);
                $this->respond(true, 'All reminders cleared.');
                return true;
            }
            case 'create_reminder': {
                $title = trim($_POST['title'] ?? '');
                $remindAt = $_POST['remind_at'] ?? '';
                $todoId = !empty($_POST['todo_id']) ? $_POST['todo_id'] : null;
                if (empty($title) || empty($remindAt)) $this->respond(false, 'Title and reminder time are required.');
                $this->db->prepare('INSERT INTO reminders (id, user_id, todo_id, type, title, remind_at, is_read) VALUES (?, ?, ?, "custom", ?, ?, 0)')
                         ->execute([\Database::uuid(), $userId, $todoId, $title, $remindAt]);
                $this->respond(true, 'Reminder scheduled.');
                return true;
            }
            case 'get_notifications': {
                $features = \getUserFeatures($user);
                $data = \getPendingNotifications($userId, $features);
                $uPrefs = !empty($user['preferences']) ? (json_decode((string)$user['preferences'], true) ?: []) : [];
                $notifCfg = \normalizeNotificationPrefs($uPrefs);
                $data['cadence_minutes'] = $notifCfg['cadence_minutes'];
                $data['notifications_enabled'] = $notifCfg['enabled'];
                $this->json(['success' => true, 'data' => $data]);
                return true;
            }
            case 'get_vapid_public_key': {
                $keys = \getOrCreateVapidKeys();
                $this->json(['success' => true, 'publicKey' => $keys['publicKey']]);
                return true;
            }
            case 'save_push_subscription': {
                $rawJson = (string)file_get_contents('php://input');
                $body = json_decode($rawJson, true);
                if (!is_array($body)) $body = $_POST;
                $subPayload = is_array($body['subscription'] ?? null) ? $body['subscription'] : $body;
                $deviceLabel = isset($body['device_label']) ? trim((string)$body['device_label']) : null;
                $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
                try {
                    $saved = \savePushSubscription($this->db, $userId, $subPayload, $ua, $deviceLabel);
                    $tz = trim((string)($body['timezone'] ?? ''));
                    if ($tz !== '' && in_array($tz, timezone_identifiers_list(), true)) {
                        $uStmt = $this->db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
                        $uStmt->execute([$userId]);
                        $raw = $uStmt->fetchColumn();
                        $prefs = $raw ? (json_decode((string)$raw, true) ?: []) : [];
                        if (empty($prefs['notifications']['timezone'])) {
                            if (!is_array($prefs['notifications'] ?? null)) $prefs['notifications'] = [];
                            $prefs['notifications']['timezone'] = $tz;
                            (new UserModel($this->db))->updatePreferences($userId, $prefs);
                        }
                    }
                    if ($this->isAjaxRequest() || $rawJson !== '') $this->json(['success' => true, 'device' => $saved]);
                    $this->respond(true, 'Device registered for push notifications.');
                } catch (\Throwable $e) {
                    if ($this->isAjaxRequest() || $rawJson !== '') $this->json(['success' => false, 'message' => $e->getMessage()], 400);
                    $this->respond(false, $e->getMessage());
                }
                return true;
            }
            case 'remove_push_subscription': {
                $rawJson = (string)file_get_contents('php://input');
                $body = json_decode($rawJson, true);
                $id = trim((string)($_POST['id'] ?? $body['id'] ?? ''));
                $endpoint = trim((string)($_POST['endpoint'] ?? $body['endpoint'] ?? ''));
                \removePushSubscription($this->db, $userId, $id ?: null, $endpoint ?: null);
                if ($this->isAjaxRequest() || $rawJson !== '') $this->json(['success' => true, 'message' => 'Device removed.']);
                $this->respond(true, 'Push device removed.');
                return true;
            }
            case 'send_test_push': {
                $res = \broadcastPushToUserDevices($this->db, $userId, [
                    'title' => 'DOTO Push Active',
                    'body' => 'Mobile & laptop alerts are working! Reminders will fire across the day for pending tasks and daily routines.',
                    'url' => 'index.php',
                    'tag' => 'doto-test-push-' . time(),
                ]);
                if (($res['devices'] ?? 0) === 0) $this->respond(false, 'No registered push devices yet. Click "Enable on This Device" on your phone/laptop first.');
                if (($res['sent'] ?? 0) > 0) $this->respond(true, "Test push sent to {$res['sent']} of {$res['devices']} device(s)!", $res);
                $this->respond(false, 'Push delivery failed: ' . implode('; ', $res['errors'] ?? ['Unknown error']), $res);
                return true;
            }
            case 'trigger_allday_push_now': {
                $uStmt = $this->db->prepare('SELECT id, name, email, preferences FROM users WHERE id = ? LIMIT 1');
                $uStmt->execute([$userId]);
                $uRow = $uStmt->fetch();
                $res = $uRow ? \dispatchAllDayNotificationsForUser($this->db, $uRow, true) : ['sent' => 0];
                if (($res['sent'] ?? 0) > 0) $this->respond(true, "Dispatched {$res['sent']} device push notification(s) based on your active tasks and daily habits.", $res);
                $this->respond(false, 'Nothing dispatched (' . ($res['skipped'] ?? 'no active devices or all caught up') . ').', $res);
                return true;
            }
            case 'update_notification_settings': {
                $uStmt = $this->db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
                $uStmt->execute([$userId]);
                $raw = $uStmt->fetchColumn();
                $prefs = $raw ? (json_decode((string)$raw, true) ?: []) : [];
                $existing = \normalizeNotificationPrefs($prefs);
                $op = trim((string)($_POST['op'] ?? 'save'));
                if ($op === 'generate_cron_key') {
                    $existing['push_cron_key'] = bin2hex(random_bytes(24));
                    $prefs['notifications'] = $existing;
                    (new UserModel($this->db))->updatePreferences($userId, $prefs);
                    $this->respond(true, 'Background push cron URL generated.');
                } elseif ($op === 'revoke_cron_key') {
                    $existing['push_cron_key'] = '';
                    $prefs['notifications'] = $existing;
                    (new UserModel($this->db))->updatePreferences($userId, $prefs);
                    $this->respond(true, 'Background push cron URL revoked.');
                }
                $cadence = (int)($_POST['cadence_minutes'] ?? $existing['cadence_minutes']);
                if (!in_array($cadence, [30, 60, 90, 120, 180], true)) $cadence = 90;
                $quietStart = preg_match('/^\d{2}:\d{2}$/', (string)($_POST['quiet_start'] ?? '')) ? (string)$_POST['quiet_start'] : $existing['quiet_start'];
                $quietEnd = preg_match('/^\d{2}:\d{2}$/', (string)($_POST['quiet_end'] ?? '')) ? (string)$_POST['quiet_end'] : $existing['quiet_end'];
                $tz = trim((string)($_POST['timezone'] ?? $existing['timezone']));
                if ($tz !== '' && !in_array($tz, timezone_identifiers_list(), true)) $tz = $existing['timezone'];
                $prefs['notifications'] = [
                    'enabled' => !empty($_POST['notif_enabled']),
                    'cadence_minutes' => $cadence,
                    'quiet_start' => $quietStart,
                    'quiet_end' => $quietEnd,
                    'timezone' => $tz,
                    'remind_todos' => !empty($_POST['remind_todos']),
                    'remind_habits' => !empty($_POST['remind_habits']),
                    'remind_sleep' => !empty($_POST['remind_sleep']),
                    'remind_plan' => !empty($_POST['remind_plan']),
                    'remind_projects' => !empty($_POST['remind_projects']),
                    'push_cron_key' => $existing['push_cron_key'],
                ];
                (new UserModel($this->db))->updatePreferences($userId, $prefs);
                $this->respond(true, 'Notification schedule & rules saved.');
                return true;
            }
            case 'update_profile': {
                $name = trim($_POST['name'] ?? '');
                $email = trim(strtolower($_POST['email'] ?? ''));
                if ($name === '') $this->respond(false, 'Name cannot be empty.');
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $this->respond(false, 'Please provide a valid email address.');
                $chk = $this->db->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
                $chk->execute([$email, $userId]);
                if ($chk->fetch()) $this->respond(false, 'That email address is already in use.');
                $this->db->prepare('UPDATE users SET name = ?, email = ?, updated_at = ? WHERE id = ?')
                         ->execute([$name, $email, date('Y-m-d H:i:s'), $userId]);
                $_SESSION['user_name'] = $name;
                $_SESSION['user_email'] = $email;
                $pwStmt = $this->db->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
                $pwStmt->execute([$userId]);
                $pwHash = (string)($pwStmt->fetchColumn() ?: '');
                if ($pwHash !== '') \issueAuthCookie($userId, $email, $name, $pwHash);
                $this->respond(true, 'Profile details updated.');
                return true;
            }
            case 'change_password': {
                $currentPassword = $_POST['current_password'] ?? '';
                $newPassword = $_POST['new_password'] ?? '';
                $confirmPassword = $_POST['confirm_password'] ?? '';
                if ($currentPassword === '' || $newPassword === '') $this->respond(false, 'Please enter both current and new passwords.');
                if (strlen($newPassword) < 6) $this->respond(false, 'New password must be at least 6 characters.');
                if ($newPassword !== $confirmPassword) $this->respond(false, 'New passwords do not match.');
                $uStmt = $this->db->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
                $uStmt->execute([$userId]);
                $uRow = $uStmt->fetch();
                if (!$uRow || !password_verify($currentPassword, $uRow['password_hash'])) $this->respond(false, 'Current password is incorrect.');
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $this->db->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')->execute([$newHash, date('Y-m-d H:i:s'), $userId]);
                \issueAuthCookie($userId, $user['email'], $user['name'], $newHash);
                $this->respond(true, 'Password changed successfully.');
                return true;
            }
            case 'update_preferences': {
                $existing = !empty($user['preferences']) ? json_decode((string)$user['preferences'], true) : [];
                if (!is_array($existing)) $existing = [];
                $existing['features'] = [
                    'projects' => !empty($_POST['feat_projects']),
                    'habits' => !empty($_POST['feat_habits']),
                    'goals' => !empty($_POST['feat_goals']),
                    'ideas' => !empty($_POST['feat_ideas']),
                    'plan' => !empty($_POST['feat_plan']),
                    'learning' => !empty($_POST['feat_learning']),
                    'readings' => !empty($_POST['feat_readings']),
                    'analytics' => !empty($_POST['feat_analytics']),
                    'contacts' => !empty($_POST['feat_contacts']),
                    'ledger' => !empty($_POST['feat_ledger']),
                    'vault' => !empty($_POST['feat_vault']),
                    'journal' => !empty($_POST['feat_journal']),
                    'academics' => !empty($_POST['feat_academics']),
                    'maintenance' => !empty($_POST['feat_maintenance']),
                ];
                (new UserModel($this->db))->updatePreferences($userId, $existing);
                $this->respond(true, 'Workspace modules updated.');
                return true;
            }
            case 'generate_mcp_token': {
                $token = \generateUserMcpToken($this->db, $userId);
                $_SESSION['new_mcp_token'] = $token;
                $this->respond(true, 'New Gemini MCP token generated. Copy it below!');
                return true;
            }
            case 'revoke_mcp_token': {
                unset($_SESSION['new_mcp_token']);
                \revokeUserMcpToken($this->db, $userId);
                $this->respond(true, 'MCP access token revoked.');
                return true;
            }
            case 'create_oauth_client': {
                $clientName = trim((string)($_POST['client_name'] ?? 'Gemini Connected App')) ?: 'Gemini Connected App';
                $redirectInput = trim((string)($_POST['redirect_uri'] ?? ''));
                $uris = $redirectInput !== '' ? [$redirectInput] : ['*'];
                $clientId = 'doto_client_' . bin2hex(random_bytes(12));
                $clientSecret = 'doto_secret_' . bin2hex(random_bytes(20));
                $this->db->prepare('INSERT INTO oauth_clients (id, user_id, client_id, client_secret_hash, client_name, redirect_uris, is_dynamic) VALUES (?, ?, ?, ?, ?, ?, 0)')
                         ->execute([\Database::uuid(), $userId, $clientId, password_hash($clientSecret, PASSWORD_DEFAULT), substr($clientName, 0, 190), json_encode($uris)]);
                $_SESSION['new_oauth_client'] = ['client_name' => $clientName, 'client_id' => $clientId, 'client_secret' => $clientSecret, 'redirect_uris' => $uris];
                $this->respond(true, 'OAuth Client created for Gemini Connected Apps. Copy Client ID & Secret below!');
                return true;
            }
            case 'delete_oauth_client': {
                $this->db->prepare('DELETE FROM oauth_clients WHERE id = ? AND user_id = ?')->execute([trim((string)($_POST['id'] ?? '')), $userId]);
                $this->respond(true, 'OAuth client removed.');
                return true;
            }
        }
        return false;
    }
}
