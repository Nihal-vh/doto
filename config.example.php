<?php
declare(strict_types=1);

/**
 * Optional shared-hosting local configuration template.
 * Copy this file to config.local.php (git-ignored) and fill in your credentials,
 * or configure environment variables via .env instead.
 */

define('DB_DRIVER', 'mysql'); // 'mysql', 'sqlite', or 'auto'
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'doto');
define('DB_USER', 'doto_user');
define('DB_PASS', 'change_this_password');

define('APP_TIMEZONE', 'UTC');
define('JWT_SECRET', 'change_this_to_a_long_random_hex_string');

// Optional Google Drive Backup OAuth credentials
define('GDRIVE_CLIENT_ID', '');
define('GDRIVE_CLIENT_SECRET', '');
