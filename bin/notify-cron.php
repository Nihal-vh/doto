#!/usr/bin/env php
<?php
declare(strict_types=1);

define('DOTO_STATELESS_API', true);
require_once dirname(__DIR__) . '/app/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    (new \App\Controllers\SystemController())->notifyCron();
    exit;
}

$force = in_array('--force', $argv ?? [], true);
$db = Database::getInstance();
$users = $db->query('SELECT id, name, email, preferences FROM users')->fetchAll();
$dispatched = 0;
foreach ($users as $u) {
    $res = dispatchAllDayNotificationsForUser($db, $u, $force);
    $dispatched += (int)($res['sent'] ?? 0);
}
echo json_encode(['success' => true, 'users_checked' => count($users), 'sent' => $dispatched]) . "\n";
