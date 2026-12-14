<?php
declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $diskFile = __DIR__ . $reqPath;
    if ($reqPath !== '/' && is_file($diskFile) && !str_ends_with($diskFile, '.php')) {
        return false;
    }
}

$rawPath = !empty($_GET['__route'])
    ? trim((string)$_GET['__route'], '/')
    : trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '', '/');
$normRoute = str_ends_with($rawPath, '.php') ? substr($rawPath, 0, -4) : $rawPath;

if (in_array($normRoute, ['api', 'mcp', 'notify-cron', 'download-apk', 'doto.apk', 'oauth/token', 'oauth/register'], true)
    || str_starts_with($normRoute, '.well-known/oauth-')
    || str_starts_with($normRoute, '.well-known/openid-')) {
    define('DOTO_STATELESS_API', true);
}

require_once __DIR__ . '/app/bootstrap.php';

$route = \App\Core\Router::resolveRouteName();
\App\Core\Router::dispatch($route);
