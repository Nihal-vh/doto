<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

require_once APP_ROOT . '/config.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = APP_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once APP_ROOT . '/app/Core/Database.php';
require_once APP_ROOT . '/app/Services/Helpers.php';
require_once APP_ROOT . '/app/Services/AuthService.php';
require_once APP_ROOT . '/app/Services/BackupService.php';
require_once APP_ROOT . '/app/Services/PushService.php';
require_once APP_ROOT . '/app/Services/McpService.php';
