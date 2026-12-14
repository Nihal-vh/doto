<?php
declare(strict_types=1);

/**
 * Pure-PHP Web Push Engine (RFC 8291 aes128gcm + RFC 8292 VAPID ES256)
 * & All-Day Context-Aware Notification Planner for Mobile & Laptop Devices.
 */

function pushB64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function pushB64UrlDecode(string $data): string
{
    $padLen = (4 - (strlen($data) % 4)) % 4;
    if ($padLen > 0) {
        $data .= str_repeat('=', $padLen);
    }
    $decoded = base64_decode(strtr($data, '-_', '+/'), true);
    return $decoded === false ? '' : $decoded;
}

/**
 * Resolve or auto-generate persistent VAPID P-256 keys (stored outside git in database/.vapid_keys.json).
 */
function getOrCreateVapidKeys(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $envPub = trim((string)(getenv('VAPID_PUBLIC_KEY') ?: ''));
    $envPriv = trim((string)(getenv('VAPID_PRIVATE_KEY') ?: ''));
    $envSub = trim((string)(getenv('VAPID_SUBJECT') ?: ''));
    if ($envPub !== '' && $envPriv !== '') {
        $cached = [
            'publicKey' => $envPub,
            'privateKey' => $envPriv,
            'subject' => $envSub !== '' ? $envSub : 'mailto:doto@localhost',
        ];
        return $cached;
    }

    $keyFile = APP_ROOT . '/database/.vapid_keys.json';
    if (is_file($keyFile) && is_readable($keyFile)) {
        $parsed = json_decode((string)file_get_contents($keyFile), true);
        if (is_array($parsed) && !empty($parsed['publicKey']) && !empty($parsed['privateKey'])) {
            $cached = [
                'publicKey' => (string)$parsed['publicKey'],
                'privateKey' => (string)$parsed['privateKey'],
                'subject' => (string)($parsed['subject'] ?? 'mailto:doto@syntista.com'),
            ];
            return $cached;
        }
    }

    $ecKey = openssl_pkey_new([
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ]);
    if (!$ecKey) {
        throw new RuntimeException('OpenSSL failed to generate P-256 VAPID keypair.');
    }

    $details = openssl_pkey_get_details($ecKey);
    if (!$details || empty($details['ec']['x']) || empty($details['ec']['y']) || empty($details['ec']['d'])) {
        throw new RuntimeException('Failed to extract EC coordinates for VAPID keypair.');
    }

    $pubRaw = "\x04"
        . str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT)
        . str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
    $privRaw = str_pad($details['ec']['d'], 32, "\x00", STR_PAD_LEFT);

    $host = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'doto.local')) ?: 'doto.local';
    $data = [
        'publicKey' => pushB64UrlEncode($pubRaw),
        'privateKey' => pushB64UrlEncode($privRaw),
        'subject' => 'mailto:notifications@' . $host,
        'created_at' => date('c'),
    ];

    $dir = dirname($keyFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($keyFile, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod($keyFile, 0600);

    $cached = $data;
    return $cached;
}

/**
 * Convert raw 32-byte EC private key scalar into PKCS#8 PEM for OpenSSL.
 */
function rawP256PrivateKeyToPem(string $privRaw32): string
{
    $privRaw32 = str_pad(substr($privRaw32, -32), 32, "\x00", STR_PAD_LEFT);
    $pkcs8Prefix = hex2bin('3041020100301306072a8648ce3d020106082a8648ce3d030107042730250201010420');
    $der = $pkcs8Prefix . $privRaw32;
    return "-----BEGIN PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PRIVATE KEY-----\n";
}

/**
 * Convert raw 65-byte uncompressed P-256 public point into SPKI PEM for OpenSSL.
 */
function rawP256PublicKeyToPem(string $pubRaw65): string
{
    if (strlen($pubRaw65) !== 65 || $pubRaw65[0] !== "\x04") {
        throw new InvalidArgumentException('Invalid uncompressed P-256 public key.');
    }
    $spkiPrefix = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
    $der = $spkiPrefix . $pubRaw65;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/**
 * Convert ASN.1 DER ECDSA signature into fixed 64-byte IEEE P1363 R || S.
 */
function ecdsaDerToRaw64(string $der): string
{
    $offset = 0;
    $len = strlen($der);
    if ($len < 8 || ord($der[0]) !== 0x30) {
        throw new RuntimeException('Invalid ECDSA DER signature.');
    }
    $offset++;
    $seqLen = ord($der[$offset++]);
    if ($seqLen & 0x80) {
        $lenBytes = $seqLen & 0x7f;
        $offset += $lenBytes;
    }

    if (ord($der[$offset++]) !== 0x02) {
        throw new RuntimeException('Invalid ECDSA DER integer (R).');
    }
    $rLen = ord($der[$offset++]);
    $r = substr($der, $offset, $rLen);
    $offset += $rLen;

    if (ord($der[$offset++]) !== 0x02) {
        throw new RuntimeException('Invalid ECDSA DER integer (S).');
    }
    $sLen = ord($der[$offset++]);
    $s = substr($der, $offset, $sLen);

    $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
    $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
    return substr($r, -32) . substr($s, -32);
}

/**
 * Build RFC 8292 VAPID Authorization header for a push endpoint.
 */
function buildVapidAuthHeader(string $endpoint, array $vapidKeys): string
{
    $parts = parse_url($endpoint);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        throw new InvalidArgumentException('Invalid push endpoint URL.');
    }
    $aud = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');

    $headerB64 = pushB64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_UNESCAPED_SLASHES));
    $payloadB64 = pushB64UrlEncode(json_encode([
        'aud' => $aud,
        'exp' => time() + 43200,
        'sub' => (string)($vapidKeys['subject'] ?? 'mailto:notifications@doto.local'),
    ], JSON_UNESCAPED_SLASHES));

    $signingInput = $headerB64 . '.' . $payloadB64;
    $privPem = rawP256PrivateKeyToPem(pushB64UrlDecode((string)$vapidKeys['privateKey']));
    $privRes = openssl_pkey_get_private($privPem);
    if (!$privRes || !openssl_sign($signingInput, $derSig, $privRes, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Failed to sign VAPID JWT.');
    }

    $jwt = $signingInput . '.' . pushB64UrlEncode(ecdsaDerToRaw64($derSig));
    return 'vapid t=' . $jwt . ', k=' . $vapidKeys['publicKey'];
}

/**
 * Encrypt Web Push payload using RFC 8291 (aes128gcm).
 */
function encryptWebPushPayload(string $plaintext, string $userPubB64, string $userAuthB64): string
{
    $uaPubRaw = pushB64UrlDecode($userPubB64);
    $authSecret = pushB64UrlDecode($userAuthB64);
    if (strlen($uaPubRaw) !== 65 || strlen($authSecret) !== 16) {
        throw new InvalidArgumentException('Invalid push subscription key or auth secret.');
    }

    $asKey = openssl_pkey_new([
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ]);
    $asDetails = $asKey ? openssl_pkey_get_details($asKey) : null;
    if (!$asDetails || empty($asDetails['ec']['x']) || empty($asDetails['ec']['y'])) {
        throw new RuntimeException('Failed to generate ephemeral EC key.');
    }
    $asPubRaw = "\x04"
        . str_pad($asDetails['ec']['x'], 32, "\x00", STR_PAD_LEFT)
        . str_pad($asDetails['ec']['y'], 32, "\x00", STR_PAD_LEFT);

    $uaPubPem = openssl_pkey_get_public(rawP256PublicKeyToPem($uaPubRaw));
    if (!$uaPubPem) {
        throw new InvalidArgumentException('Failed to parse subscriber public key.');
    }
    $sharedSecret = openssl_pkey_derive($uaPubPem, $asKey, 32);
    if (!is_string($sharedSecret) || strlen($sharedSecret) !== 32) {
        throw new RuntimeException('ECDH key derivation failed.');
    }

    $salt = random_bytes(16);
    $keyInfo = "WebPush: info\x00" . $uaPubRaw . $asPubRaw;
    $ikm = hash_hkdf('sha256', $sharedSecret, 32, $keyInfo, $authSecret);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

    $tag = '';
    $ciphertext = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($ciphertext === false) {
        throw new RuntimeException('AES-128-GCM encryption failed.');
    }

    $header = $salt . pack('N', 4096) . chr(65) . $asPubRaw;
    return $header . $ciphertext . $tag;
}

/**
 * Send one encrypted Web Push notification to a stored device subscription.
 */
function sendWebPushToSubscription(PDO $db, array $sub, array $payload, ?array $vapidKeys = null): array
{
    $vapidKeys = $vapidKeys ?? getOrCreateVapidKeys();
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        return ['ok' => false, 'status' => 0, 'error' => 'JSON encode failed'];
    }

    $body = encryptWebPushPayload($json, (string)$sub['p256dh'], (string)$sub['auth_token']);
    $authHeader = buildVapidAuthHeader((string)$sub['endpoint'], $vapidKeys);

    $ch = curl_init((string)$sub['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . $authHeader,
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'TTL: 3600',
            'Urgency: high',
        ],
    ]);

    $respBody = curl_exec($ch);
    $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($statusCode === 404 || $statusCode === 410) {
        $db->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$sub['id']]);
        return ['ok' => false, 'pruned' => true, 'status' => $statusCode, 'error' => 'Subscription expired'];
    }

    if ($statusCode >= 200 && $statusCode < 300) {
        $db->prepare('UPDATE push_subscriptions SET last_sent_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $sub['id']]);
        return ['ok' => true, 'status' => $statusCode];
    }

    return [
        'ok' => false,
        'status' => $statusCode,
        'error' => $curlErr !== '' ? $curlErr : trim((string)$respBody),
    ];
}

/**
 * Derive a clean readable device label + type (mobile vs desktop) from User-Agent or submitted label.
 */
function detectPushDeviceInfo(string $ua, ?string $submittedLabel = null): array
{
    $lower = strtolower($ua);
    $isMobile = str_contains($lower, 'iphone')
        || str_contains($lower, 'ipad')
        || str_contains($lower, 'android')
        || str_contains($lower, 'mobile');

    $deviceType = $isMobile ? 'mobile' : 'desktop';
    $cleanLabel = trim((string)$submittedLabel);
    if ($cleanLabel !== '') {
        return ['label' => substr($cleanLabel, 0, 110), 'type' => $deviceType];
    }

    $os = 'Device';
    if (str_contains($lower, 'iphone')) $os = 'iPhone';
    elseif (str_contains($lower, 'ipad')) $os = 'iPad';
    elseif (str_contains($lower, 'android')) $os = 'Android';
    elseif (str_contains($lower, 'macintosh') || str_contains($lower, 'mac os')) $os = 'Mac';
    elseif (str_contains($lower, 'windows')) $os = 'Windows';
    elseif (str_contains($lower, 'linux')) $os = 'Linux';

    $browser = 'Browser';
    if (str_contains($lower, 'edg/')) $browser = 'Edge';
    elseif (str_contains($lower, 'firefox/')) $browser = 'Firefox';
    elseif (str_contains($lower, 'chrome/') || str_contains($lower, 'crios/')) $browser = 'Chrome';
    elseif (str_contains($lower, 'safari/')) $browser = 'Safari';

    return ['label' => "{$os} · {$browser}", 'type' => $deviceType];
}

/**
 * Normalize per-user notification settings with defaults.
 */
function normalizeNotificationPrefs(array $prefs): array
{
    $raw = is_array($prefs['notifications'] ?? null) ? $prefs['notifications'] : [];
    $cadence = (int)($raw['cadence_minutes'] ?? 90);
    if (!in_array($cadence, [30, 60, 90, 120, 180], true)) {
        $cadence = 90;
    }
    $quietStart = preg_match('/^\d{2}:\d{2}$/', (string)($raw['quiet_start'] ?? '')) ? (string)$raw['quiet_start'] : '23:00';
    $quietEnd = preg_match('/^\d{2}:\d{2}$/', (string)($raw['quiet_end'] ?? '')) ? (string)$raw['quiet_end'] : '07:00';

    return [
        'enabled' => array_key_exists('enabled', $raw) ? (bool)$raw['enabled'] : true,
        'cadence_minutes' => $cadence,
        'quiet_start' => $quietStart,
        'quiet_end' => $quietEnd,
        'timezone' => trim((string)($raw['timezone'] ?? '')),
        'remind_todos' => array_key_exists('remind_todos', $raw) ? (bool)$raw['remind_todos'] : true,
        'remind_habits' => array_key_exists('remind_habits', $raw) ? (bool)$raw['remind_habits'] : true,
        'remind_sleep' => array_key_exists('remind_sleep', $raw) ? (bool)$raw['remind_sleep'] : true,
        'remind_plan' => array_key_exists('remind_plan', $raw) ? (bool)$raw['remind_plan'] : true,
        'remind_projects' => array_key_exists('remind_projects', $raw) ? (bool)$raw['remind_projects'] : true,
        'push_cron_key' => (string)($raw['push_cron_key'] ?? ''),
    ];
}

function savePushSubscription(PDO $db, string $userId, array $subData, string $userAgent = '', ?string $deviceLabel = null): array
{
    $endpoint = trim((string)($subData['endpoint'] ?? ''));
    $keys = is_array($subData['keys'] ?? null) ? $subData['keys'] : [];
    $p256dh = trim((string)($keys['p256dh'] ?? $subData['p256dh'] ?? ''));
    $authToken = trim((string)($keys['auth'] ?? $subData['auth_token'] ?? ''));

    if ($endpoint === '' || $p256dh === '' || $authToken === '') {
        throw new InvalidArgumentException('Invalid Web Push subscription payload.');
    }

    $hash = hash('sha256', $endpoint);
    $devInfo = detectPushDeviceInfo($userAgent, $deviceLabel);
    $now = date('Y-m-d H:i:s');

    $existingStmt = $db->prepare('SELECT id FROM push_subscriptions WHERE endpoint_hash = ? LIMIT 1');
    $existingStmt->execute([$hash]);
    $existingId = $existingStmt->fetchColumn();

    if ($existingId) {
        $db->prepare('UPDATE push_subscriptions SET user_id = ?, endpoint = ?, p256dh = ?, auth_token = ?, device_label = ?, device_type = ?, user_agent = ?, updated_at = ? WHERE id = ?')
           ->execute([$userId, $endpoint, $p256dh, $authToken, $devInfo['label'], $devInfo['type'], substr($userAgent, 0, 250), $now, $existingId]);
        $sid = (string)$existingId;
    } else {
        $sid = Database::uuid();
        $db->prepare('INSERT INTO push_subscriptions (id, user_id, endpoint, endpoint_hash, p256dh, auth_token, device_label, device_type, user_agent, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
           ->execute([$sid, $userId, $endpoint, $hash, $p256dh, $authToken, $devInfo['label'], $devInfo['type'], substr($userAgent, 0, 250), $now, $now]);
    }

    $stmt = $db->prepare('SELECT id, user_id, device_label, device_type, last_sent_at, created_at, updated_at FROM push_subscriptions WHERE id = ?');
    $stmt->execute([$sid]);
    return $stmt->fetch() ?: ['id' => $sid, 'device_label' => $devInfo['label'], 'device_type' => $devInfo['type']];
}

function listUserPushSubscriptions(PDO $db, string $userId): array
{
    $stmt = $db->prepare('SELECT id, endpoint, endpoint_hash, p256dh, auth_token, device_label, device_type, last_sent_at, created_at, updated_at FROM push_subscriptions WHERE user_id = ? ORDER BY updated_at DESC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function removePushSubscription(PDO $db, string $userId, ?string $subId = null, ?string $endpoint = null): void
{
    if (!empty($subId)) {
        $db->prepare('DELETE FROM push_subscriptions WHERE id = ? AND user_id = ?')->execute([$subId, $userId]);
    } elseif (!empty($endpoint)) {
        $db->prepare('DELETE FROM push_subscriptions WHERE endpoint_hash = ? AND user_id = ?')->execute([hash('sha256', $endpoint), $userId]);
    }
}

/**
 * Send a Web Push message immediately to every subscribed Mobile & Laptop device of a user.
 */
function broadcastPushToUserDevices(PDO $db, string $userId, array $payload): array
{
    $subs = listUserPushSubscriptions($db, $userId);
    if (empty($subs)) {
        return ['sent' => 0, 'failed' => 0, 'pruned' => 0, 'devices' => 0];
    }

    $vapidKeys = getOrCreateVapidKeys();
    $sent = 0;
    $failed = 0;
    $pruned = 0;
    $errors = [];

    foreach ($subs as $sub) {
        $res = sendWebPushToSubscription($db, $sub, $payload, $vapidKeys);
        if (!empty($res['ok'])) {
            $sent++;
        } else {
            $failed++;
            if (!empty($res['pruned'])) {
                $pruned++;
            }
            $errors[] = ($sub['device_label'] ?? 'Device') . ': ' . ($res['error'] ?? 'HTTP ' . ($res['status'] ?? 0));
        }
    }

    return [
        'sent' => $sent,
        'failed' => $failed,
        'pruned' => $pruned,
        'devices' => count($subs),
        'errors' => $errors,
    ];
}

/**
 * Check if current local HH:MM sits inside user's configured quiet hours.
 */
function isWithinQuietHours(DateTimeImmutable $localNow, string $quietStart, string $quietEnd): bool
{
    $toMins = static function (string $hhmm): int {
        [$h, $m] = array_map('intval', explode(':', $hhmm));
        return ($h * 60) + $m;
    };
    $cur = ((int)$localNow->format('G') * 60) + (int)$localNow->format('i');
    $s = $toMins($quietStart);
    $e = $toMins($quietEnd);
    if ($s === $e) {
        return false;
    }
    if ($s < $e) {
        return $cur >= $s && $cur < $e;
    }
    // Overnight window e.g. 23:00 -> 07:00
    return $cur >= $s || $cur < $e;
}

/**
 * Plan and send all-day context-aware push notifications for a user (todos, missing daily setups, habits, sleep, plan).
 */
function dispatchAllDayNotificationsForUser(PDO $db, array $userRow, bool $force = false): array
{
    $userId = (string)$userRow['id'];
    $subs = listUserPushSubscriptions($db, $userId);
    if (empty($subs)) {
        return ['sent' => 0, 'skipped' => 'no_devices'];
    }

    $prefs = !empty($userRow['preferences']) ? (json_decode((string)$userRow['preferences'], true) ?: []) : [];
    $notifCfg = normalizeNotificationPrefs($prefs);
    if (!$force && empty($notifCfg['enabled'])) {
        return ['sent' => 0, 'skipped' => 'disabled'];
    }

    $localNow = getUserLocalNow($prefs);
    $today = $localNow->format('Y-m-d');
    $inQuiet = !$force && isWithinQuietHours($localNow, $notifCfg['quiet_start'], $notifCfg['quiet_end']);

    $features = getUserFeatures($userRow);
    $pending = getPendingNotifications($userId, $features);
    $items = $pending['items'] ?? [];
    if (empty($items)) {
        return ['sent' => 0, 'skipped' => 'all_caught_up'];
    }

    $dispatch = is_array($prefs['notification_dispatch'] ?? null) ? $prefs['notification_dispatch'] : [];
    $sentOnce = is_array($dispatch['sent_once'] ?? null) ? $dispatch['sent_once'] : [];
    // Prune sent_once keys older than 3 days
    $cutoffTs = time() - (3 * 86400);
    foreach ($sentOnce as $k => $ts) {
        if ((int)$ts < $cutoffTs) {
            unset($sentOnce[$k]);
        }
    }

    $toSend = [];
    $nowTs = time();

    // 1. Urgent / Once-per-trigger items (custom reminders due now, bedtime check-in)
    foreach ($items as $it) {
        $type = (string)$it['type'];
        if ($type === 'reminder' && empty($sentOnce[$it['id']])) {
            $toSend[] = [
                'notif_id' => $it['id'],
                'title' => 'Reminder: ' . $it['title'],
                'body' => $it['subtitle'],
                'url' => $it['action_url'] ?? 'todos.php',
                'tag' => 'doto-rem-' . $it['id'],
                'todo_id' => $it['todo_id'] ?? null,
                '_once_key' => $it['id'],
            ];
        } elseif ($type === 'bedtime' && $notifCfg['remind_sleep'] && empty($sentOnce[$it['id']])) {
            $toSend[] = [
                'notif_id' => $it['id'],
                'title' => $it['title'],
                'body' => $it['subtitle'],
                'url' => $it['action_url'] ?? 'index.php#night-sleep-card',
                'tag' => 'doto-bedtime-' . $today,
                '_once_key' => $it['id'],
            ];
        }
    }

    // 2. All-Day Rotating Periodic Nudges (Todos, Missing Today Tasks, Unlogged Habits, Wake-up, Plan Tomorrow, Projects)
    $lastPeriodicAt = (int)($dispatch['last_periodic_at'] ?? 0);
    $cadenceSeconds = ((int)$notifCfg['cadence_minutes']) * 60;
    $duePeriodic = $force || (($nowTs - $lastPeriodicAt) >= $cadenceSeconds);

    $periodicSent = false;
    if (!$inQuiet && $duePeriodic) {
        $candidates = [];

        if ($notifCfg['remind_todos']) {
            $todoItems = array_values(array_filter($items, fn($i) => in_array($i['type'], ['overdue', 'due_today'], true)));
            $emptyItems = array_values(array_filter($items, fn($i) => $i['type'] === 'empty_today'));
            $remTodoCount = count($todoItems);

            foreach ($todoItems as $ti) {
                $prefix = $ti['type'] === 'overdue' ? 'Overdue task: ' : 'To complete: ';
                $moreNote = $remTodoCount > 1 ? ' (+' . ($remTodoCount - 1) . ' more pending)' : '';
                $candidates[] = [
                    'notif_id' => $ti['id'],
                    'title' => $prefix . $ti['title'],
                    'body' => $ti['subtitle'] . $moreNote,
                    'url' => $ti['action_url'] ?? 'todos.php',
                    'tag' => 'doto-allday-todo',
                    'todo_id' => $ti['todo_id'] ?? null,
                ];
            }
            foreach ($emptyItems as $ei) {
                $candidates[] = [
                    'notif_id' => $ei['id'],
                    'title' => $ei['title'],
                    'body' => $ei['subtitle'],
                    'url' => $ei['action_url'] ?? 'todos.php',
                    'tag' => 'doto-allday-daily',
                ];
            }
        }

        if ($notifCfg['remind_habits']) {
            foreach ($items as $it) {
                if (in_array($it['type'], ['habit_pending', 'habit_setup'], true)) {
                    $candidates[] = [
                        'notif_id' => $it['id'],
                        'title' => $it['title'],
                        'body' => $it['subtitle'],
                        'url' => $it['action_url'] ?? 'habits.php',
                        'tag' => 'doto-allday-habits',
                    ];
                }
            }
        }

        if ($notifCfg['remind_sleep']) {
            foreach ($items as $it) {
                if ($it['type'] === 'wakeup') {
                    $candidates[] = [
                        'notif_id' => $it['id'],
                        'title' => $it['title'],
                        'body' => $it['subtitle'],
                        'url' => $it['action_url'] ?? 'index.php#night-sleep-card',
                        'tag' => 'doto-allday-sleep',
                    ];
                }
            }
        }

        if ($notifCfg['remind_plan']) {
            foreach ($items as $it) {
                if ($it['type'] === 'plan') {
                    $candidates[] = [
                        'notif_id' => $it['id'],
                        'title' => $it['title'],
                        'body' => $it['subtitle'],
                        'url' => $it['action_url'] ?? 'plan-tomorrow.php',
                        'tag' => 'doto-allday-plan',
                    ];
                }
            }
        }

        if ($notifCfg['remind_projects']) {
            foreach ($items as $it) {
                if ($it['type'] === 'project') {
                    $candidates[] = [
                        'notif_id' => $it['id'],
                        'title' => $it['title'],
                        'body' => $it['subtitle'],
                        'url' => $it['action_url'] ?? 'projects.php',
                        'tag' => 'doto-allday-project',
                    ];
                }
            }
        }

        if (!empty($candidates)) {
            $cursor = (int)($dispatch['rotation_cursor'] ?? 0);
            $pickedIdx = $cursor % count($candidates);
            $toSend[] = $candidates[$pickedIdx];
            $dispatch['rotation_cursor'] = ($pickedIdx + 1) % count($candidates);
            $dispatch['last_periodic_at'] = $nowTs;
            $periodicSent = true;
        }
    }

    if (empty($toSend)) {
        return ['sent' => 0, 'skipped' => $inQuiet ? 'quiet_hours' : 'cadence_wait'];
    }

    $totalSent = 0;
    $totalPruned = 0;
    foreach ($toSend as $msg) {
        $onceKey = $msg['_once_key'] ?? null;
        unset($msg['_once_key']);
        $res = broadcastPushToUserDevices($db, $userId, $msg);
        $totalSent += (int)($res['sent'] ?? 0);
        $totalPruned += (int)($res['pruned'] ?? 0);
        if ($onceKey && (($res['sent'] ?? 0) > 0 || $force)) {
            $sentOnce[$onceKey] = $nowTs;
        }
    }

    if ($totalSent > 0 || $periodicSent) {
        $dispatch['sent_once'] = $sentOnce;
        $prefs['notification_dispatch'] = $dispatch;
        $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
           ->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);
    }

    return [
        'sent' => $totalSent,
        'pruned' => $totalPruned,
        'messages' => count($toSend),
        'devices' => count($subs),
    ];
}
