<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

class ApiController extends Controller
{
    public function handle(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');
        header('Cache-Control: no-store');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        $action = trim((string)($_GET['action'] ?? 'ping'));

        if ($action === 'ping') {
            $this->json([
                'ok' => true,
                'app' => APP_NAME,
                'tagline' => APP_TAGLINE,
                'version' => '1.0.0',
                'server_time' => gmdate('c'),
            ]);
        }

        if ($action === 'login') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->json(['success' => false, 'message' => 'POST required.'], 405);
            }
            $body = $this->readJsonOrPostBody();
            $email = strtolower(trim((string)($body['email'] ?? '')));
            $password = (string)($body['password'] ?? '');
            if ($email === '' || $password === '') {
                $this->json(['success' => false, 'message' => 'Email and password are required.'], 400);
            }

            $stmt = $this->db->prepare('SELECT id, email, name, avatar_url, preferences, password_hash, created_at FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if (!$user || !password_verify($password, (string)$user['password_hash'])) {
                $this->json(['success' => false, 'message' => 'Invalid email or password.'], 401);
            }

            $jwt = \createAuthJwt($user['id'], $user['email'], $user['name'], (string)$user['password_hash']);
            unset($user['password_hash']);
            $this->json([
                'success' => true,
                'token' => $jwt,
                'token_type' => 'Bearer',
                'expires_in' => AUTH_TTL_SECONDS,
                'user' => [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'avatar_url' => $user['avatar_url'] ?? null,
                    'features' => \getUserFeatures($user),
                ],
            ]);
        }

        if ($action === 'register') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->json(['success' => false, 'message' => 'POST required.'], 405);
            }
            $body = $this->readJsonOrPostBody();
            $name = trim((string)($body['name'] ?? ''));
            $email = strtolower(trim((string)($body['email'] ?? '')));
            $password = (string)($body['password'] ?? '');
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
                $this->json(['success' => false, 'message' => 'Valid name, email, and password (6+ chars) required.'], 400);
            }
            $chk = $this->db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $chk->execute([$email]);
            if ($chk->fetch()) {
                $this->json(['success' => false, 'message' => 'An account with this email already exists.'], 409);
            }
            $uid = \Database::uuid();
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $this->db->prepare('INSERT INTO users (id, email, password_hash, name) VALUES (?, ?, ?, ?)')
                     ->execute([$uid, $email, $hash, $name]);
            $userStmt = $this->db->prepare('SELECT id, email, name, avatar_url, preferences, created_at FROM users WHERE id = ? LIMIT 1');
            $userStmt->execute([$uid]);
            $user = $userStmt->fetch();
            $jwt = \createAuthJwt($uid, $email, $name, $hash);
            $this->json([
                'success' => true,
                'token' => $jwt,
                'token_type' => 'Bearer',
                'expires_in' => AUTH_TTL_SECONDS,
                'user' => [
                    'id' => $uid,
                    'name' => $name,
                    'email' => $email,
                    'avatar_url' => $user['avatar_url'] ?? null,
                    'features' => $user ? \getUserFeatures($user) : [],
                ],
            ], 201);
        }

        $user = $this->authenticateMobileUser();
        if (!$user) {
            $this->json(['success' => false, 'message' => 'Unauthorized. Sign in required.'], 401);
        }

        $pwHash = (string)($user['password_hash'] ?? '');
        unset($user['password_hash']);
        $userId = (string)$user['id'];
        $userFeatures = \getUserFeatures($user);

        switch ($action) {
            case 'session_token':
                $jwt = \createAuthJwt($userId, (string)$user['email'], (string)$user['name'], $pwHash);
                $this->json([
                    'success' => true,
                    'token' => $jwt,
                    'expires_in' => AUTH_TTL_SECONDS,
                    'user' => ['id' => $userId, 'name' => $user['name'], 'email' => $user['email'], 'features' => $userFeatures],
                ]);
                break;

            case 'me':
                $this->json([
                    'success' => true,
                    'user' => ['id' => $userId, 'name' => $user['name'], 'email' => $user['email'], 'avatar_url' => $user['avatar_url'] ?? null, 'features' => $userFeatures],
                ]);
                break;

            case 'notifications':
                $data = \getPendingNotifications($userId, $userFeatures);
                $this->json(array_merge(['success' => true], $data));
                break;

            case 'complete_todo':
                $body = $this->readJsonOrPostBody();
                $todoId = trim((string)($body['todo_id'] ?? $body['id'] ?? ''));
                if ($todoId === '') $this->json(['success' => false, 'message' => 'todo_id is required.'], 400);
                $now = date('Y-m-d H:i:s');
                $this->db->prepare('UPDATE todos SET completed = 1, completed_at = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$now, $now, $todoId, $userId]);
                $this->json(['success' => true, 'data' => \getPendingNotifications($userId, $userFeatures)]);
                break;

            case 'dismiss_notification':
                $body = $this->readJsonOrPostBody();
                $notifId = trim((string)($body['notification_id'] ?? $body['id'] ?? ''));
                if ($notifId === '') $this->json(['success' => false, 'message' => 'notification_id is required.'], 400);
                $prefStmt = $this->db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
                $prefStmt->execute([$userId]);
                $rawPrefs = $prefStmt->fetchColumn();
                $prefs = $rawPrefs ? (json_decode((string)$rawPrefs, true) ?: []) : [];
                $localNow = \getUserLocalNow($prefs);
                $today = $localNow->format('Y-m-d');
                $tomorrow = $localNow->modify('+1 day')->format('Y-m-d');
                if (!isset($prefs['dismissed_notifications']) || !is_array($prefs['dismissed_notifications'])) {
                    $prefs['dismissed_notifications'] = [];
                }
                if (str_starts_with($notifId, 'empty_today_')) $prefs['dismissed_notifications']['empty_today_' . $today] = true;
                elseif ($notifId === 'wakeup_checkin') $prefs['dismissed_notifications']['wakeup_' . $today] = true;
                elseif ($notifId === 'sleep_bedtime') $prefs['dismissed_notifications']['bedtime_' . $today] = true;
                elseif ($notifId === 'habits_missing_setup') $prefs['dismissed_notifications']['habits_setup_' . $today] = true;
                elseif ($notifId === 'plan_tomorrow') $prefs['dismissed_notifications']['plan_' . $tomorrow] = true;
                else $prefs['dismissed_notifications'][$notifId] = time() + (4 * 3600);
                $this->db->prepare('UPDATE users SET preferences = ? WHERE id = ?')
                         ->execute([json_encode($prefs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $userId]);
                $this->json(['success' => true, 'data' => \getPendingNotifications($userId, $userFeatures)]);
                break;

            case 'tools':
                $this->json(['success' => true, 'tools' => \getMcpToolsCatalog()]);
                break;

            case 'tool':
                $body = $this->readJsonOrPostBody();
                $toolName = trim((string)($_GET['name'] ?? $body['name'] ?? ''));
                $args = is_array($body['arguments'] ?? null) ? $body['arguments'] : $body;
                unset($args['name']);
                if ($toolName === '') $this->json(['success' => false, 'message' => 'Tool name is required.'], 400);
                try {
                    $res = \executeMcpTool($this->db, $user, $toolName, $args);
                    $this->json(['success' => true, 'tool' => $toolName, 'result' => $res]);
                } catch (\InvalidArgumentException $e) {
                    $this->json(['success' => false, 'message' => $e->getMessage()], 400);
                } catch (\Throwable $e) {
                    $this->json(['success' => false, 'message' => 'Tool execution failed.'], 500);
                }
                break;

            default:
                $this->json(['success' => false, 'message' => 'Unknown API action.'], 404);
        }
    }

    private function authenticateMobileUser(): ?array
    {
        $candidates = [
            $_SERVER['HTTP_AUTHORIZATION'] ?? '',
            $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '',
            $_SERVER['HTTP_X_API_KEY'] ?? '',
        ];
        if (function_exists('apache_request_headers')) {
            $hdrs = apache_request_headers();
            if (is_array($hdrs)) {
                foreach ($hdrs as $k => $v) {
                    $lk = strtolower((string)$k);
                    if ($lk === 'authorization' || $lk === 'x-api-key') $candidates[] = (string)$v;
                }
            }
        }
        $token = '';
        foreach ($candidates as $val) {
            $val = trim((string)$val);
            if ($val === '') continue;
            $token = (stripos($val, 'Bearer ') === 0) ? trim(substr($val, 7)) : $val;
            break;
        }
        if ($token === '') $token = trim((string)($_COOKIE[AUTH_COOKIE_NAME] ?? ''));
        if ($token === '') return null;

        $claims = \verifyAuthJwt($token);
        if ($claims && !empty($claims['sub'])) {
            $stmt = $this->db->prepare('SELECT id, email, name, avatar_url, preferences, password_hash, created_at FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([(string)$claims['sub']]);
            $user = $stmt->fetch();
            if ($user) {
                if (!empty($claims['pwv'])) {
                    $expectedPwv = substr(hash('sha256', (string)$user['password_hash']), 0, 12);
                    if (!hash_equals($expectedPwv, (string)$claims['pwv'])) return null;
                }
                return $user;
            }
        }
        return \authenticateMcpOrOAuthToken($this->db, $token);
    }
}
