<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/helpers.php';

/**
 * URL-safe Base64 encoding for standard HS256 JWT tokens.
 */
function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * URL-safe Base64 decoding for standard HS256 JWT tokens.
 */
function base64UrlDecode(string $data): string|false
{
    $padLen = (4 - (strlen($data) % 4)) % 4;
    if ($padLen > 0) {
        $data .= str_repeat('=', $padLen);
    }
    return base64_decode(strtr($data, '-_', '+/'), true);
}

/**
 * Resolves a stable server-side secret for signing persistent auth JWT cookies.
 */
function getAuthSecret(): string
{
    static $cachedSecret = null;
    if ($cachedSecret !== null) {
        return $cachedSecret;
    }

    if (defined('JWT_SECRET') && JWT_SECRET !== '') {
        return $cachedSecret = (string)JWT_SECRET;
    }

    $secretDir = __DIR__ . '/../database';
    $secretFile = $secretDir . '/.jwt_secret';
    if (is_file($secretFile) && is_readable($secretFile)) {
        $stored = trim((string)@file_get_contents($secretFile));
        if (strlen($stored) >= 32) {
            return $cachedSecret = $stored;
        }
    }

    if (!is_dir($secretDir)) {
        @mkdir($secretDir, 0755, true);
    }
    if (is_dir($secretDir) && is_writable($secretDir)) {
        $generated = bin2hex(random_bytes(32));
        if (@file_put_contents($secretFile, $generated, LOCK_EX) !== false) {
            @chmod($secretFile, 0600);
            return $cachedSecret = $generated;
        }
    }

    $fallbackMaterial = implode('|', [DB_DRIVER, DB_HOST, DB_NAME, DB_USER, DB_PASS, DB_SQLITE_PATH, __DIR__]);
    return $cachedSecret = hash('sha256', $fallbackMaterial);
}

/**
 * Creates a standard HS256 JWT token bound to user identity and password version.
 */
function createAuthJwt(string $userId, string $email, string $name, string $passwordHash): string
{
    $now = time();
    $header = base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES));
    $payload = base64UrlEncode(json_encode([
        'sub' => $userId,
        'email' => $email,
        'name' => $name,
        'pwv' => substr(hash('sha256', $passwordHash), 0, 12),
        'iat' => $now,
        'exp' => $now + AUTH_TTL_SECONDS,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    $signature = base64UrlEncode(hash_hmac('sha256', "$header.$payload", getAuthSecret(), true));
    return "$header.$payload.$signature";
}

/**
 * Verifies an HS256 JWT token and returns decoded claims or null.
 */
function verifyAuthJwt(string $jwt): ?array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        return null;
    }

    [$headerB64, $payloadB64, $sigB64] = $parts;
    $expectedSig = base64UrlEncode(hash_hmac('sha256', "$headerB64.$payloadB64", getAuthSecret(), true));
    if (!hash_equals($expectedSig, $sigB64)) {
        return null;
    }

    $payloadJson = base64UrlDecode($payloadB64);
    if ($payloadJson === false) {
        return null;
    }

    $claims = json_decode($payloadJson, true);
    if (!is_array($claims) || empty($claims['sub']) || empty($claims['exp'])) {
        return null;
    }

    if ((int)$claims['exp'] < time()) {
        return null;
    }

    return $claims;
}

/**
 * Sets a persistent HttpOnly JWT cookie so logins survive server session GC/worker restarts.
 */
function issueAuthCookie(string $userId, string $email, string $name, string $passwordHash): void
{
    if (headers_sent()) {
        return;
    }
    $jwt = createAuthJwt($userId, $email, $name, $passwordHash);
    $expires = time() + AUTH_TTL_SECONDS;
    setcookie(AUTH_COOKIE_NAME, $jwt, [
        'expires' => $expires,
        'path' => '/',
        'secure' => isRequestHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[AUTH_COOKIE_NAME] = $jwt;
}

/**
 * Clears the persistent JWT cookie.
 */
function clearAuthCookie(): void
{
    unset($_COOKIE[AUTH_COOKIE_NAME]);
    if (headers_sent()) {
        return;
    }
    setcookie(AUTH_COOKIE_NAME, '', [
        'expires' => time() - 42000,
        'path' => '/',
        'secure' => isRequestHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Returns the currently authenticated user (via PHP session or persistent JWT cookie).
 */
function getCurrentUser(): ?array
{
    static $cachedUser = null;

    $jwtClaims = null;
    $userId = $_SESSION['user_id'] ?? null;

    if (empty($userId) && !empty($_COOKIE[AUTH_COOKIE_NAME])) {
        $jwtClaims = verifyAuthJwt((string)$_COOKIE[AUTH_COOKIE_NAME]);
        if ($jwtClaims) {
            $userId = (string)$jwtClaims['sub'];
        } else {
            clearAuthCookie();
        }
    }

    if (empty($userId)) {
        return null;
    }

    if ($cachedUser !== null && $cachedUser['id'] === $userId) {
        return $cachedUser;
    }

    try {
        $db = Database::getInstance();
        $stmt = $db->prepare('SELECT id, email, name, avatar_url, preferences, password_hash, created_at FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if ($user) {
            // If authenticating via JWT cookie, verify password version claim still matches
            if ($jwtClaims !== null && !empty($jwtClaims['pwv'])) {
                $expectedPwv = substr(hash('sha256', (string)$user['password_hash']), 0, 12);
                if (!hash_equals($expectedPwv, (string)$jwtClaims['pwv'])) {
                    unset($_SESSION['user_id']);
                    clearAuthCookie();
                    return null;
                }
            }

            $pwHash = (string)($user['password_hash'] ?? '');
            unset($user['password_hash']);

            // Restore session variables if recovered from JWT, and ensure JWT cookie stays warm
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            if (empty($_COOKIE[AUTH_COOKIE_NAME]) || ($jwtClaims !== null && ((int)$jwtClaims['exp'] - time()) < (AUTH_TTL_SECONDS / 2))) {
                issueAuthCookie($user['id'], $user['email'], $user['name'], $pwHash);
            }

            $cachedUser = $user;
            return $user;
        }

        // Only clear auth state when DB definitively confirms the user no longer exists
        unset($_SESSION['user_id']);
        clearAuthCookie();
        return null;
    } catch (PDOException $e) {
        error_log('Error fetching user: ' . $e->getMessage());
        // Never wipe session/JWT on transient connection limits or DB hiccups
        return null;
    }
}

/**
 * Requires authentication; redirects to login page if unauthenticated.
 */
function requireAuth(): array
{
    $user = getCurrentUser();
    if (!$user) {
        $isAjax = (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
            || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');
        if ($isAjax) {
            jsonResponse(['success' => false, 'message' => 'Session expired. Please sign in again.', 'redirect' => 'login.php'], 401);
        }
        $currentUrl = $_SERVER['REQUEST_URI'] ?? 'index.php';
        redirect('login.php?redirect=' . urlencode($currentUrl));
    }
    return $user;
}

/**
 * Attempts to log in with email and password.
 */
function loginUser(string $email, string $password): bool
{
    $email = trim(strtolower($email));
    if (empty($email) || empty($password)) {
        return false;
    }

    try {
        $db = Database::getInstance();
        $stmt = $db->prepare('SELECT id, email, password_hash, name FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(false);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            issueAuthCookie($user['id'], $user['email'], $user['name'], $user['password_hash']);
            return true;
        }
    } catch (PDOException $e) {
        error_log('Login error: ' . $e->getMessage());
    }

    return false;
}

/**
 * Registers a new user.
 */
function registerUser(string $name, string $email, string $password): array
{
    $name = trim($name);
    $email = trim(strtolower($email));

    if (empty($name)) {
        return ['success' => false, 'message' => 'Name is required.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Please provide a valid email address.'];
    }
    if (strlen($password) < 6) {
        return ['success' => false, 'message' => 'Password must be at least 6 characters long.'];
    }

    try {
        $db = Database::getInstance();
        // Check if email already exists
        $stmt = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'An account with this email already exists.'];
        }

        $userId = Database::uuid();
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $insertStmt = $db->prepare('INSERT INTO users (id, email, password_hash, name) VALUES (?, ?, ?, ?)');
        $insertStmt->execute([$userId, $email, $hash, $name]);

        // Auto login
        session_regenerate_id(false);
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $name;
        $_SESSION['user_email'] = $email;
        issueAuthCookie($userId, $email, $name, $hash);

        return ['success' => true, 'message' => 'Account created successfully.'];
    } catch (PDOException $e) {
        error_log('Registration error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to create account due to a database error.'];
    }
}

/**
 * Logs out the current user and clears session data.
 */
function logoutUser(): void
{
    $_SESSION = [];
    clearAuthCookie();
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Returns normalized module feature flags for a user.
 */
function getUserFeatures(?array $user): array
{
    $defaults = [
        'projects' => true,
        'habits' => true,
        'goals' => true,
        'ideas' => true,
        'plan' => true,
        'learning' => true,
        'readings' => true,
        'analytics' => true,
        'contacts' => true,
        'ledger' => true,
        'vault' => true,
        'journal' => true,
        'academics' => true,
        'maintenance' => true,
    ];

    if (empty($user['preferences'])) {
        return $defaults;
    }

    $prefs = json_decode((string)$user['preferences'], true);
    if (!is_array($prefs) || !isset($prefs['features']) || !is_array($prefs['features'])) {
        return $defaults;
    }

    foreach ($defaults as $key => $val) {
        if (array_key_exists($key, $prefs['features'])) {
            $defaults[$key] = (bool)$prefs['features'][$key];
        }
    }

    return $defaults;
}

/**
 * Checks whether a specific optional module is enabled for the user.
 */
function hasFeature(?array $user, string $feature): bool
{
    $features = getUserFeatures($user);
    return $features[$feature] ?? true;
}

/**
 * Generates and stores a new per-user MCP API token (returns plaintext token once).
 */
function generateUserMcpToken(PDO $db, string $userId): string
{
    $token = 'doto_mcp_' . bin2hex(random_bytes(24));
    $hash = hash('sha256', $token);

    $stmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $raw = $stmt->fetchColumn();
    $prefs = $raw ? json_decode((string)$raw, true) : [];
    if (!is_array($prefs)) {
        $prefs = [];
    }

    $prefs['mcp'] = [
        'token_hash' => $hash,
        'token_preview' => substr($token, 0, 14) . '...' . substr($token, -4),
        'created_at' => gmdate('c'),
    ];

    $uStmt = $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?');
    $uStmt->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);

    return $token;
}

/**
 * Revokes the current user's MCP API token.
 */
function revokeUserMcpToken(PDO $db, string $userId): void
{
    $stmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $raw = $stmt->fetchColumn();
    $prefs = $raw ? json_decode((string)$raw, true) : [];
    if (!is_array($prefs)) {
        return;
    }
    unset($prefs['mcp']);
    $uStmt = $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?');
    $uStmt->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);
}

/**
 * Returns non-sensitive metadata about the user's MCP token.
 */
function getUserMcpMeta(?array $user): array
{
    if (empty($user['preferences'])) {
        return ['enabled' => false, 'token_preview' => '', 'created_at' => ''];
    }
    $prefs = json_decode((string)$user['preferences'], true);
    if (!is_array($prefs) || empty($prefs['mcp']['token_hash'])) {
        return ['enabled' => false, 'token_preview' => '', 'created_at' => ''];
    }
    return [
        'enabled' => true,
        'token_preview' => (string)($prefs['mcp']['token_preview'] ?? 'doto_mcp_...'),
        'created_at' => (string)($prefs['mcp']['created_at'] ?? ''),
    ];
}

/**
 * Authenticates an incoming MCP API Bearer token and returns the user row.
 */
function authenticateMcpToken(PDO $db, string $token): ?array
{
    $token = trim($token);
    if ($token === '' || !str_starts_with($token, 'doto_mcp_')) {
        return null;
    }
    $incomingHash = hash('sha256', $token);

    $stmt = $db->query('SELECT id, email, name, avatar_url, preferences, created_at FROM users');
    while ($row = $stmt->fetch()) {
        if (empty($row['preferences'])) {
            continue;
        }
        $prefs = json_decode((string)$row['preferences'], true);
        $storedHash = $prefs['mcp']['token_hash'] ?? '';
        if (is_string($storedHash) && $storedHash !== '' && hash_equals($storedHash, $incomingHash)) {
            return $row;
        }
    }
    return null;
}

/**
 * Resolves the canonical public base URL for this installation (e.g. https://nihvhdoto.syntista.com).
 */
function getAppBaseUrl(): string
{
    $scheme = isRequestHttps() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(dirname($scriptName), '/');
    return $scheme . '://' . $host . ($dir === '' || $dir === '.' ? '' : $dir);
}

/**
 * Signs an OAuth 2.1 HS256 JWT token (`access` or `refresh`) using the server secret.
 */
function createOAuthJwtToken(string $type, string $userId, string $clientId, string $scope, string $passwordHash, int $ttlSeconds): string
{
    $now = time();
    $header = base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES));
    $payload = base64UrlEncode(json_encode([
        'typ' => $type,
        'sub' => $userId,
        'cid' => $clientId,
        'scope' => $scope,
        'pwv' => substr(hash('sha256', $passwordHash), 0, 12),
        'iat' => $now,
        'exp' => $now + $ttlSeconds,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    $signature = base64UrlEncode(hash_hmac('sha256', "$header.$payload", getAuthSecret(), true));
    return "$header.$payload.$signature";
}

/**
 * Authenticates an OAuth 2.1 access token (`doto_oauth_access`) OR a static MCP Bearer token (`doto_mcp_...`).
 */
function authenticateMcpOrOAuthToken(PDO $db, string $token): ?array
{
    $token = trim($token);
    if ($token === '') {
        return null;
    }

    if (str_starts_with($token, 'doto_mcp_')) {
        return authenticateMcpToken($db, $token);
    }

    $claims = verifyAuthJwt($token);
    if (!$claims || ($claims['typ'] ?? '') !== 'doto_oauth_access' || empty($claims['sub'])) {
        return null;
    }

    $stmt = $db->prepare('SELECT id, email, name, avatar_url, preferences, password_hash, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(string)$claims['sub']]);
    $user = $stmt->fetch();
    if (!$user) {
        return null;
    }

    if (!empty($claims['pwv'])) {
        $expectedPwv = substr(hash('sha256', (string)$user['password_hash']), 0, 12);
        if (!hash_equals($expectedPwv, (string)$claims['pwv'])) {
            return null;
        }
    }

    unset($user['password_hash']);
    return $user;
}
