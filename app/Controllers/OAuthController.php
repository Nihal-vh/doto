<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

class OAuthController extends Controller
{
    public function handle(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, Accept');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        $baseUrl = \getAppBaseUrl();
        $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

        $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
        if ($action === '') {
            if (str_contains($reqPath, '.well-known/oauth-protected-resource')) $action = 'protected_resource';
            elseif (str_contains($reqPath, '.well-known/oauth-authorization-server') || str_contains($reqPath, '.well-known/openid-configuration')) $action = 'as_metadata';
            elseif (str_ends_with($reqPath, '/oauth/register')) $action = 'register';
            elseif (str_ends_with($reqPath, '/oauth/authorize')) $action = 'authorize';
            elseif (str_ends_with($reqPath, '/oauth/token')) $action = 'token';
        }

        if ($action === 'protected_resource') {
            header('Cache-Control: no-store');
            $this->json([
                'resource' => $baseUrl . '/mcp.php',
                'authorization_servers' => [$baseUrl],
                'bearer_methods_supported' => ['header'],
                'scopes_supported' => ['doto:read', 'doto:write'],
                'resource_name' => 'DOTO Personal Work OS MCP',
            ]);
        }

        if ($action === 'as_metadata') {
            header('Cache-Control: no-store');
            $this->json([
                'issuer' => $baseUrl,
                'authorization_endpoint' => $baseUrl . '/oauth/authorize',
                'token_endpoint' => $baseUrl . '/oauth/token',
                'registration_endpoint' => $baseUrl . '/oauth/register',
                'response_types_supported' => ['code'],
                'response_modes_supported' => ['query'],
                'grant_types_supported' => ['authorization_code', 'refresh_token'],
                'code_challenge_methods_supported' => ['S256'],
                'token_endpoint_auth_methods_supported' => ['client_secret_post', 'client_secret_basic', 'none'],
                'scopes_supported' => ['doto:read', 'doto:write'],
            ]);
        }

        if ($action === 'register') {
            $this->handleRegister();
        }
        if ($action === 'token') {
            $this->handleToken();
        }
        if ($action === 'authorize') {
            $this->handleAuthorize($baseUrl);
        }

        $this->json(['error' => 'not_found', 'message' => 'Unknown OAuth endpoint'], 404);
    }

    private function handleRegister(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'invalid_request', 'error_description' => 'POST required'], 405);
        $body = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($body)) $this->json(['error' => 'invalid_client_metadata', 'error_description' => 'JSON body required'], 400);
        $redirectUris = $body['redirect_uris'] ?? [];
        if (!is_array($redirectUris) || empty($redirectUris)) $this->json(['error' => 'invalid_redirect_uri', 'error_description' => 'redirect_uris array is required'], 400);

        $cleanUris = [];
        foreach ($redirectUris as $u) {
            $u = trim((string)$u);
            $p = parse_url($u);
            if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) $this->json(['error' => 'invalid_redirect_uri', 'error_description' => 'Malformed redirect_uri'], 400);
            $scheme = strtolower($p['scheme']);
            $host = strtolower($p['host']);
            if ($scheme !== 'https' && !in_array($host, ['localhost', '127.0.0.1'], true)) {
                $this->json(['error' => 'invalid_redirect_uri', 'error_description' => 'redirect_uri must use HTTPS or localhost'], 400);
            }
            $cleanUris[] = $u;
        }

        $clientName = trim((string)($body['client_name'] ?? 'Gemini MCP Client')) ?: 'Gemini MCP Client';
        $authMethod = (string)($body['token_endpoint_auth_method'] ?? 'client_secret_post');
        $issueSecret = ($authMethod !== 'none');

        $clientId = 'doto_client_' . bin2hex(random_bytes(12));
        $clientSecret = $issueSecret ? ('doto_secret_' . bin2hex(random_bytes(20))) : '';
        $secretHash = $issueSecret ? password_hash($clientSecret, PASSWORD_DEFAULT) : null;

        $this->db->prepare('INSERT INTO oauth_clients (id, user_id, client_id, client_secret_hash, client_name, redirect_uris, is_dynamic) VALUES (?, NULL, ?, ?, ?, ?, 1)')
                 ->execute([\Database::uuid(), $clientId, $secretHash, substr($clientName, 0, 190), json_encode($cleanUris)]);

        $resp = [
            'client_id' => $clientId,
            'client_id_issued_at' => time(),
            'client_name' => $clientName,
            'redirect_uris' => $cleanUris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => $issueSecret ? $authMethod : 'none',
        ];
        if ($issueSecret) {
            $resp['client_secret'] = $clientSecret;
            $resp['client_secret_expires_at'] = 0;
        }
        $this->json($resp, 201);
    }

    private function handleToken(): void
    {
        header('Cache-Control: no-store');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'invalid_request', 'error_description' => 'POST required'], 405);

        if (empty($_POST)) {
            $raw = (string)file_get_contents('php://input');
            if (str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
                $parsedJson = json_decode($raw, true);
                if (is_array($parsedJson)) $_POST = $parsedJson;
            } else {
                parse_str($raw, $_POST);
            }
        }

        [$clientId, $clientSecret] = $this->extractClientCredentials();
        $grantType = trim((string)($_POST['grant_type'] ?? ''));
        if ($clientId === '') $this->json(['error' => 'invalid_client', 'error_description' => 'Missing client_id'], 401);

        $cStmt = $this->db->prepare('SELECT * FROM oauth_clients WHERE client_id = ? LIMIT 1');
        $cStmt->execute([$clientId]);
        $client = $cStmt->fetch();
        if (!$client) $this->json(['error' => 'invalid_client', 'error_description' => 'Unknown client_id'], 401);
        if (!empty($client['client_secret_hash']) && ($clientSecret === '' || !password_verify($clientSecret, (string)$client['client_secret_hash']))) {
            $this->json(['error' => 'invalid_client', 'error_description' => 'Invalid client_secret'], 401);
        }

        if ($grantType === 'authorization_code') {
            $code = trim((string)($_POST['code'] ?? ''));
            $redirectUri = trim((string)($_POST['redirect_uri'] ?? ''));
            $codeVerifier = trim((string)($_POST['code_verifier'] ?? ''));
            if ($code === '') $this->json(['error' => 'invalid_request', 'error_description' => 'Missing authorization code'], 400);

            $codeStmt = $this->db->prepare('SELECT * FROM oauth_codes WHERE code_hash = ? LIMIT 1');
            $codeStmt->execute([hash('sha256', $code)]);
            $codeRow = $codeStmt->fetch();
            if (!$codeRow || $codeRow['client_id'] !== $clientId) $this->json(['error' => 'invalid_grant', 'error_description' => 'Invalid or expired authorization code'], 400);

            $this->db->prepare('DELETE FROM oauth_codes WHERE id = ?')->execute([$codeRow['id']]);
            if (strtotime((string)$codeRow['expires_at']) < time()) $this->json(['error' => 'invalid_grant', 'error_description' => 'Authorization code expired'], 400);
            if ($redirectUri !== '' && $redirectUri !== $codeRow['redirect_uri']) $this->json(['error' => 'invalid_grant', 'error_description' => 'redirect_uri mismatch'], 400);

            if (!empty($codeRow['code_challenge'])) {
                $method = (string)($codeRow['code_challenge_method'] ?: 'plain');
                if ($codeVerifier === '') $this->json(['error' => 'invalid_grant', 'error_description' => 'Missing PKCE code_verifier'], 400);
                $computed = ($method === 'S256') ? \base64UrlEncode(hash('sha256', $codeVerifier, true)) : $codeVerifier;
                if (!hash_equals((string)$codeRow['code_challenge'], $computed)) $this->json(['error' => 'invalid_grant', 'error_description' => 'Invalid PKCE code_verifier'], 400);
            }

            $uStmt = $this->db->prepare('SELECT id, password_hash FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$codeRow['user_id']]);
            $userRow = $uStmt->fetch();
            if (!$userRow) $this->json(['error' => 'invalid_grant', 'error_description' => 'User no longer exists'], 400);

            $scope = (string)($codeRow['scope'] ?: 'doto:read doto:write');
            $this->json([
                'access_token' => \createOAuthJwtToken('doto_oauth_access', (string)$userRow['id'], $clientId, $scope, (string)$userRow['password_hash'], 3600),
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'refresh_token' => \createOAuthJwtToken('doto_oauth_refresh', (string)$userRow['id'], $clientId, $scope, (string)$userRow['password_hash'], AUTH_TTL_SECONDS),
                'scope' => $scope,
            ]);
        }

        if ($grantType === 'refresh_token') {
            $claims = \verifyAuthJwt(trim((string)($_POST['refresh_token'] ?? '')));
            if (!$claims || ($claims['typ'] ?? '') !== 'doto_oauth_refresh' || ($claims['cid'] ?? '') !== $clientId) {
                $this->json(['error' => 'invalid_grant', 'error_description' => 'Invalid or expired refresh_token'], 400);
            }
            $uStmt = $this->db->prepare('SELECT id, password_hash FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([(string)$claims['sub']]);
            $userRow = $uStmt->fetch();
            if (!$userRow) $this->json(['error' => 'invalid_grant', 'error_description' => 'User no longer exists'], 400);
            if (!empty($claims['pwv']) && !hash_equals(substr(hash('sha256', (string)$userRow['password_hash']), 0, 12), (string)$claims['pwv'])) {
                $this->json(['error' => 'invalid_grant', 'error_description' => 'Token invalidated by password change'], 400);
            }
            $scope = (string)($claims['scope'] ?? 'doto:read doto:write');
            $this->json([
                'access_token' => \createOAuthJwtToken('doto_oauth_access', (string)$userRow['id'], $clientId, $scope, (string)$userRow['password_hash'], 3600),
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'refresh_token' => \createOAuthJwtToken('doto_oauth_refresh', (string)$userRow['id'], $clientId, $scope, (string)$userRow['password_hash'], AUTH_TTL_SECONDS),
                'scope' => $scope,
            ]);
        }

        $this->json(['error' => 'unsupported_grant_type', 'error_description' => 'Use authorization_code or refresh_token'], 400);
    }

    private function handleAuthorize(string $baseUrl): void
    {
        $params = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
        $clientId = trim((string)($params['client_id'] ?? ''));
        $redirectUri = trim((string)($params['redirect_uri'] ?? ''));
        $responseType = trim((string)($params['response_type'] ?? 'code'));
        $state = (string)($params['state'] ?? '');
        $scope = trim((string)($params['scope'] ?? 'doto:read doto:write')) ?: 'doto:read doto:write';
        $codeChallenge = trim((string)($params['code_challenge'] ?? ''));
        $codeChallengeMethod = trim((string)($params['code_challenge_method'] ?? 'S256'));

        $cStmt = $this->db->prepare('SELECT * FROM oauth_clients WHERE client_id = ? LIMIT 1');
        $cStmt->execute([$clientId]);
        $client = $cStmt->fetch();
        if (!$client) {
            http_response_code(400);
            exit('Unknown OAuth client_id.');
        }

        $registeredUris = json_decode((string)$client['redirect_uris'], true);
        if (!is_array($registeredUris)) $registeredUris = [];
        if (!$this->isAllowedRedirectUri($redirectUri, $registeredUris)) {
            http_response_code(400);
            exit('Unauthorized redirect_uri for this client.');
        }

        if ($responseType !== 'code') {
            $errParams = ['error' => 'unsupported_response_type'];
            if ($state !== '') $errParams['state'] = $state;
            \redirect($this->appendQuery($redirectUri, $errParams));
        }

        $user = \getCurrentUser();
        if (!$user) {
            $returnTo = $baseUrl . '/oauth/authorize?' . http_build_query([
                'response_type' => $responseType, 'client_id' => $clientId, 'redirect_uri' => $redirectUri,
                'state' => $state, 'scope' => $scope, 'code_challenge' => $codeChallenge, 'code_challenge_method' => $codeChallengeMethod,
            ]);
            \redirect($baseUrl . '/login.php?redirect=' . urlencode($returnTo));
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!\verifyCsrf()) {
                http_response_code(403);
                exit('Invalid CSRF token. Please go back and try again.');
            }
            if (($_POST['decision'] ?? '') !== 'approve') {
                $errParams = ['error' => 'access_denied', 'error_description' => 'User denied access'];
                if ($state !== '') $errParams['state'] = $state;
                \redirect($this->appendQuery($redirectUri, $errParams));
            }
            $code = bin2hex(random_bytes(32));
            $this->db->prepare('INSERT INTO oauth_codes (id, code_hash, client_id, user_id, redirect_uri, scope, code_challenge, code_challenge_method, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                     ->execute([
                         \Database::uuid(), hash('sha256', $code), $clientId, $user['id'], $redirectUri, $scope,
                         $codeChallenge !== '' ? $codeChallenge : null, $codeChallenge !== '' ? $codeChallengeMethod : null,
                         gmdate('Y-m-d H:i:s', time() + 300),
                     ]);
            $okParams = ['code' => $code];
            if ($state !== '') $okParams['state'] = $state;
            \redirect($this->appendQuery($redirectUri, $okParams));
        }

        $this->renderStandalone('auth/oauth_authorize', [
            'pageTitle' => 'Authorize MCP App',
            'baseUrl' => $baseUrl,
            'client' => $client,
            'user' => $user,
            'clientId' => $clientId,
            'redirectUri' => $redirectUri,
            'responseType' => $responseType,
            'state' => $state,
            'scope' => $scope,
            'codeChallenge' => $codeChallenge,
            'codeChallengeMethod' => $codeChallengeMethod,
        ]);
        exit;
    }

    private function isAllowedRedirectUri(string $uri, array $registeredUris): bool
    {
        if ($uri === '') return false;
        if (in_array($uri, $registeredUris, true)) return true;
        $parts = parse_url($uri);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) return false;
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if (in_array('*', $registeredUris, true)) {
            if ($scheme === 'https' && ($host === 'oauth-redirect.googleusercontent.com' || $host === 'vertexaisearch.cloud.google.com' || $host === 'gemini.google.com' || str_ends_with($host, '.googleusercontent.com') || str_ends_with($host, '.google.com'))) {
                return true;
            }
            if (($host === 'localhost' || $host === '127.0.0.1') && ($scheme === 'http' || $scheme === 'https')) {
                return true;
            }
        }
        return false;
    }

    private function appendQuery(string $url, array $params): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
    }

    private function extractClientCredentials(): array
    {
        $clientId = trim((string)($_POST['client_id'] ?? ''));
        $clientSecret = (string)($_POST['client_secret'] ?? '');
        $authHdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($authHdr === '' && function_exists('apache_request_headers')) {
            $hdrs = apache_request_headers();
            if (is_array($hdrs)) {
                foreach ($hdrs as $k => $v) {
                    if (strtolower((string)$k) === 'authorization') {
                        $authHdr = (string)$v;
                        break;
                    }
                }
            }
        }
        if (stripos(trim($authHdr), 'Basic ') === 0) {
            $decoded = base64_decode(trim(substr(trim($authHdr), 6)), true);
            if (is_string($decoded) && str_contains($decoded, ':')) {
                [$bId, $bSec] = explode(':', $decoded, 2);
                if ($clientId === '') $clientId = urldecode($bId);
                if ($clientSecret === '') $clientSecret = urldecode($bSec);
            }
        }
        return [$clientId, $clientSecret];
    }
}
