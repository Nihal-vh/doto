#!/usr/bin/env php
<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

/**
 * Pure PHP stdio MCP Server / Remote Bridge for Gemini CLI, Antigravity, & Claude Desktop.
 *
 * Usage (Remote Hostinger / Docker):
 *   DOTO_MCP_URL="https://yourdomain.com/mcp.php" DOTO_MCP_TOKEN="doto_mcp_..." php bin/mcp-stdio.php
 *
 * Usage (Direct Local DB):
 *   php bin/mcp-stdio.php --token="doto_mcp_..."
 */

$remoteUrl = getenv('DOTO_MCP_URL') ?: '';
$mcpToken = getenv('DOTO_MCP_TOKEN') ?: '';
$userEmail = getenv('DOTO_MCP_EMAIL') ?: '';

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--url=')) $remoteUrl = substr($arg, 6);
    elseif (str_starts_with($arg, '--token=')) $mcpToken = substr($arg, 8);
    elseif (str_starts_with($arg, '--email=')) $userEmail = substr($arg, 8);
}

$remoteUrl = trim($remoteUrl);
$mcpToken = trim($mcpToken);
$userEmail = trim($userEmail);

$localDb = null;
$localUser = null;
if ($remoteUrl === '') {
    define('DOTO_STATELESS_API', true);
    require_once dirname(__DIR__) . '/app/bootstrap.php';

    $localDb = Database::getInstance();
    if ($mcpToken !== '') {
        $localUser = authenticateMcpToken($localDb, $mcpToken);
    } elseif ($userEmail !== '') {
        $stmt = $localDb->prepare('SELECT id, email, name, avatar_url, preferences, created_at FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([strtolower($userEmail)]);
        $localUser = $stmt->fetch() ?: null;
    } else {
        $localUser = $localDb->query('SELECT id, email, name, avatar_url, preferences, created_at FROM users ORDER BY created_at ASC LIMIT 1')->fetch() ?: null;
    }
    if (!$localUser) {
        fwrite(STDERR, "DOTO MCP error: Could not find matching local user.\n");
        exit(1);
    }
}

function forwardRemoteMcp(string $url, string $token, string $rawJson): ?string
{
    if (!function_exists('curl_init')) {
        return json_encode(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32603, 'message' => 'PHP cURL extension required for remote MCP bridge.']]);
    }
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json', 'Accept: application/json', 'User-Agent: DOTO-MCP-Stdio/1.0'];
    if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $rawJson,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers,
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    if ($code === 202 || $code === 204) return null;
    if (!is_string($resp) || $resp === '') {
        return json_encode(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32603, 'message' => $err ?: "HTTP $code from remote MCP server"]]);
    }
    return trim($resp);
}

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') continue;
    if ($remoteUrl !== '') {
        $out = forwardRemoteMcp($remoteUrl, $mcpToken, $line);
        if ($out !== null && $out !== '') {
            fwrite(STDOUT, $out . "\n");
            fflush(STDOUT);
        }
        continue;
    }
    $req = json_decode($line, true);
    if (!is_array($req)) {
        fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']]) . "\n");
        fflush(STDOUT);
        continue;
    }
    $res = handleMcpJsonRpcRequest($localDb, $localUser, $req);
    if ($res !== null) {
        fwrite(STDOUT, json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
        fflush(STDOUT);
    }
}
