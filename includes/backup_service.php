<?php
declare(strict_types=1);

/**
 * DOTO Cloud & Local Backup Engine
 * Supports full portable JSON export/restore, local snapshot rotation,
 * Google Drive OAuth2 (15 GB free), and GitHub Private Gists (free, zero-OAuth).
 */

function backupHttpRequest(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 20): array
{
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'body' => '', 'error' => 'PHP cURL extension is not enabled on this server.'];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => array_merge(['User-Agent: DOTO-Backup/1.0'], $headers),
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    $resp = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        'status' => $status,
        'body' => is_string($resp) ? $resp : '',
        'error' => $err,
    ];
}

function encryptBackupSecret(string $plaintext): string
{
    if ($plaintext === '' || !function_exists('openssl_encrypt')) {
        return $plaintext;
    }
    $key = hash('sha256', getAuthSecret(), true);
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        return $plaintext;
    }
    return 'enc1:' . base64UrlEncode($iv . $tag . $cipher);
}

function decryptBackupSecret(?string $value): string
{
    $value = (string)($value ?? '');
    if ($value === '') {
        return '';
    }
    if (!str_starts_with($value, 'enc1:')) {
        return $value;
    }
    if (!function_exists('openssl_decrypt')) {
        return '';
    }
    $raw = base64UrlDecode(substr($value, 5));
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $key = hash('sha256', getAuthSecret(), true);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return $plain === false ? '' : $plain;
}

function getBackupSettings(PDO $db, string $userId): array
{
    $stmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $raw = $stmt->fetchColumn();
    $prefs = $raw ? json_decode((string)$raw, true) : [];
    if (!is_array($prefs)) {
        $prefs = [];
    }
    $cfg = is_array($prefs['backup'] ?? null) ? $prefs['backup'] : [];

    $envClientId = defined('GDRIVE_CLIENT_ID') ? (string)GDRIVE_CLIENT_ID : '';
    $envClientSecret = defined('GDRIVE_CLIENT_SECRET') ? (string)GDRIVE_CLIENT_SECRET : '';

    return [
        'gdrive_client_id' => trim((string)($cfg['gdrive_client_id'] ?? '')) ?: $envClientId,
        'gdrive_client_secret' => decryptBackupSecret($cfg['gdrive_client_secret'] ?? '') ?: $envClientSecret,
        'gdrive_refresh_token' => decryptBackupSecret($cfg['gdrive_refresh_token'] ?? ''),
        'gdrive_email' => (string)($cfg['gdrive_email'] ?? ''),
        'gdrive_folder_id' => (string)($cfg['gdrive_folder_id'] ?? ''),
        'github_token' => decryptBackupSecret($cfg['github_token'] ?? ''),
        'github_gist_id' => (string)($cfg['github_gist_id'] ?? ''),
        'github_gist_url' => (string)($cfg['github_gist_url'] ?? ''),
        'cron_key' => (string)($cfg['cron_key'] ?? ''),
        'last_backup_at' => (string)($cfg['last_backup_at'] ?? ''),
        'last_backup_target' => (string)($cfg['last_backup_target'] ?? ''),
        'last_backup_status' => (string)($cfg['last_backup_status'] ?? ''),
    ];
}

function saveBackupSettings(PDO $db, string $userId, array $updates): array
{
    $stmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $raw = $stmt->fetchColumn();
    $prefs = $raw ? json_decode((string)$raw, true) : [];
    if (!is_array($prefs)) {
        $prefs = [];
    }
    $cfg = is_array($prefs['backup'] ?? null) ? $prefs['backup'] : [];

    $secretFields = ['gdrive_client_secret', 'gdrive_refresh_token', 'github_token'];
    foreach ($updates as $k => $v) {
        if ($v === null) {
            unset($cfg[$k]);
        } elseif (in_array($k, $secretFields, true)) {
            $cfg[$k] = $v === '' ? '' : encryptBackupSecret((string)$v);
        } else {
            $cfg[$k] = $v;
        }
    }

    $prefs['backup'] = $cfg;
    $uStmt = $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?');
    $uStmt->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);

    return getBackupSettings($db, $userId);
}

function getBackupRedirectUri(): string
{
    $scheme = isRequestHttps() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/backups.php')), '/');
    return $scheme . '://' . $host . ($scriptDir === '' ? '' : $scriptDir) . '/backups.php?gdrive_callback=1';
}

function exportUserWorkspace(PDO $db, string $userId): array
{
    $uStmt = $db->prepare('SELECT id, name, email, avatar_url, preferences, created_at FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([$userId]);
    $userRow = $uStmt->fetch() ?: [];
    $prefs = !empty($userRow['preferences']) ? json_decode((string)$userRow['preferences'], true) : [];
    if (!is_array($prefs)) {
        $prefs = [];
    }
    $exportPrefs = ['features' => $prefs['features'] ?? []];

    $fetchAll = function (string $sql, array $params) use ($db): array {
        $s = $db->prepare($sql);
        $s->execute($params);
        return $s->fetchAll();
    };

    $projects = $fetchAll('SELECT * FROM projects WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $milestones = $fetchAll('SELECT m.* FROM milestones m INNER JOIN projects p ON m.project_id = p.id WHERE p.user_id = ? ORDER BY m.created_at ASC', [$userId]);
    $tasks = $fetchAll('SELECT t.* FROM tasks t INNER JOIN milestones m ON t.milestone_id = m.id INNER JOIN projects p ON m.project_id = p.id WHERE p.user_id = ? ORDER BY t.created_at ASC', [$userId]);
    $sessions = $fetchAll('SELECT * FROM project_sessions WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $parts = $fetchAll('SELECT pp.* FROM project_parts pp INNER JOIN projects p ON pp.project_id = p.id WHERE p.user_id = ? ORDER BY pp.created_at ASC', [$userId]);

    $goals = $fetchAll('SELECT * FROM goals WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $goalItems = $fetchAll('SELECT gi.* FROM goal_items gi INNER JOIN goals g ON gi.goal_id = g.id WHERE g.user_id = ? ORDER BY gi.created_at ASC', [$userId]);
    $ideas = $fetchAll('SELECT * FROM ideas WHERE user_id = ? ORDER BY created_at ASC', [$userId]);

    $learningItems = $fetchAll('SELECT * FROM learning_items WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $learningTopics = $fetchAll('SELECT lt.* FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE li.user_id = ? ORDER BY lt.order_index ASC, lt.created_at ASC', [$userId]);
    $learningResources = $fetchAll('SELECT lr.* FROM learning_resources lr INNER JOIN learning_topics lt ON lr.topic_id = lt.id INNER JOIN learning_items li ON lt.learning_id = li.id WHERE li.user_id = ? ORDER BY lr.order_index ASC, lr.created_at ASC', [$userId]);

    $readingItems = $fetchAll('SELECT * FROM reading_items WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $todos = $fetchAll('SELECT * FROM todos WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $reminders = $fetchAll('SELECT * FROM reminders WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $habits = $fetchAll('SELECT * FROM habits WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $habitLogs = $fetchAll('SELECT * FROM habit_logs WHERE user_id = ? ORDER BY log_date ASC, created_at ASC', [$userId]);
    $sleepLogs = $fetchAll('SELECT * FROM sleep_logs WHERE user_id = ? ORDER BY sleep_date ASC', [$userId]);
    $contacts = $fetchAll('SELECT * FROM contacts WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $projectContacts = $fetchAll('SELECT pc.* FROM project_contacts pc INNER JOIN projects p ON pc.project_id = p.id WHERE p.user_id = ? ORDER BY pc.created_at ASC', [$userId]);
    $financeAccounts = $fetchAll('SELECT * FROM finance_accounts WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $financeBudgets = $fetchAll('SELECT * FROM finance_budgets WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $ledgerEntries = $fetchAll('SELECT * FROM ledger_entries WHERE user_id = ? ORDER BY entry_date ASC, created_at ASC', [$userId]);
    $vaultSnippets = $fetchAll('SELECT * FROM vault_snippets WHERE user_id = ? ORDER BY created_at ASC', [$userId]);
    $dailyLogs = $fetchAll('SELECT * FROM daily_logs WHERE user_id = ? ORDER BY log_date ASC', [$userId]);
    $academicItems = $fetchAll('SELECT * FROM academic_tracker WHERE user_id = ? ORDER BY semester ASC, created_at ASC', [$userId]);
    $maintenanceLogs = $fetchAll('SELECT * FROM maintenance_logs WHERE user_id = ? ORDER BY performed_date ASC, created_at ASC', [$userId]);

    $data = [
        'profile' => [
            'name' => $userRow['name'] ?? '',
            'email' => $userRow['email'] ?? '',
            'avatar_url' => $userRow['avatar_url'] ?? null,
            'preferences' => $exportPrefs,
        ],
        'projects' => $projects,
        'milestones' => $milestones,
        'tasks' => $tasks,
        'project_sessions' => $sessions,
        'project_parts' => $parts,
        'goals' => $goals,
        'goal_items' => $goalItems,
        'ideas' => $ideas,
        'habits' => $habits,
        'habit_logs' => $habitLogs,
        'sleep_logs' => $sleepLogs,
        'learning_items' => $learningItems,
        'learning_topics' => $learningTopics,
        'learning_resources' => $learningResources,
        'reading_items' => $readingItems,
        'todos' => $todos,
        'reminders' => $reminders,
        'contacts' => $contacts,
        'project_contacts' => $projectContacts,
        'finance_accounts' => $financeAccounts,
        'finance_budgets' => $financeBudgets,
        'ledger_entries' => $ledgerEntries,
        'vault_snippets' => $vaultSnippets,
        'daily_logs' => $dailyLogs,
        'academic_tracker' => $academicItems,
        'maintenance_logs' => $maintenanceLogs,
    ];

    return [
        'app' => 'DOTO',
        'version' => 1,
        'exported_at' => gmdate('c'),
        'counts' => [
            'projects' => count($projects),
            'parts' => count($parts),
            'goals' => count($goals),
            'ideas' => count($ideas),
            'habits' => count($habits),
            'todos' => count($todos),
            'readings' => count($readingItems),
            'learning' => count($learningItems),
            'contacts' => count($contacts),
            'finance_accounts' => count($financeAccounts),
            'finance_budgets' => count($financeBudgets),
            'ledger_entries' => count($ledgerEntries),
            'vault_snippets' => count($vaultSnippets),
            'daily_logs' => count($dailyLogs),
            'academic_tracker' => count($academicItems),
            'maintenance_logs' => count($maintenanceLogs),
        ],
        'data' => $data,
    ];
}

function restoreUserWorkspace(PDO $db, string $userId, array $payload): array
{
    if (($payload['app'] ?? '') !== 'DOTO' || empty($payload['data']) || !is_array($payload['data'])) {
        throw new InvalidArgumentException('Invalid DOTO backup file format.');
    }

    $d = $payload['data'];
    $now = date('Y-m-d H:i:s');
    $isSqlite = strtolower((string)$db->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';

    $db->beginTransaction();
    try {
        // Clean user's existing workspace records in strict child -> parent order
        $db->prepare('DELETE FROM maintenance_logs WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM academic_tracker WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM daily_logs WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM vault_snippets WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM ledger_entries WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM finance_budgets WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM finance_accounts WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM project_contacts WHERE project_id IN (SELECT id FROM projects WHERE user_id = ?)')->execute([$userId]);
        $db->prepare('DELETE FROM contacts WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM sleep_logs WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM habit_logs WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM habits WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM reminders WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM todos WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM reading_items WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM learning_resources WHERE topic_id IN (SELECT lt.id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE li.user_id = ?)')->execute([$userId]);
        $db->prepare('DELETE FROM learning_topics WHERE learning_id IN (SELECT id FROM learning_items WHERE user_id = ?)')->execute([$userId]);
        $db->prepare('DELETE FROM learning_items WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM ideas WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM goal_items WHERE goal_id IN (SELECT id FROM goals WHERE user_id = ?)')->execute([$userId]);
        $db->prepare('DELETE FROM goals WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM project_parts WHERE project_id IN (SELECT id FROM projects WHERE user_id = ?)')->execute([$userId]);
        $db->prepare('DELETE FROM project_sessions WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM tasks WHERE milestone_id IN (SELECT m.id FROM milestones m INNER JOIN projects p ON m.project_id = p.id WHERE p.user_id = ?)')->execute([$userId]);
        $db->prepare('DELETE FROM milestones WHERE project_id IN (SELECT id FROM projects WHERE user_id = ?)')->execute([$userId]);
        $db->prepare('DELETE FROM projects WHERE user_id = ?')->execute([$userId]);

        $projectIds = [];
        $milestoneIds = [];
        $goalIds = [];
        $learningIds = [];
        $topicIds = [];
        $todoIds = [];

        // 1. Projects
        $insProj = $db->prepare('INSERT INTO projects (id, user_id, name, description, status, priority, category, project_type, project_scope, client_name, resume_next_action, continuity_notes, last_worked_on, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['projects'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['name'])) continue;
            $projectIds[(string)$row['id']] = true;
            $insProj->execute([
                (string)$row['id'], $userId, (string)$row['name'], $row['description'] ?? null,
                (string)($row['status'] ?? 'in_progress'), (string)($row['priority'] ?? 'medium'),
                $row['category'] ?? null, (string)($row['project_type'] ?? 'software'),
                (string)($row['project_scope'] ?? 'personal'), $row['client_name'] ?? null,
                $row['resume_next_action'] ?? null, $row['continuity_notes'] ?? null,
                $row['last_worked_on'] ?? null, $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 2. Milestones (column differs cleanly: sort_order in SQLite vs order_index in MySQL)
        $insMil = $isSqlite
            ? $db->prepare('INSERT INTO milestones (id, project_id, title, description, target_date, status, sort_order, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            : $db->prepare('INSERT INTO milestones (id, project_id, title, description, target_date, status, order_index, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['milestones'] ?? [] as $row) {
            if (empty($row['id']) || empty($projectIds[(string)($row['project_id'] ?? '')])) continue;
            $milestoneIds[(string)$row['id']] = true;
            $orderVal = (int)($row['sort_order'] ?? $row['order_index'] ?? 0);
            $insMil->execute([
                (string)$row['id'], (string)$row['project_id'], (string)$row['title'], $row['description'] ?? null,
                $row['target_date'] ?? null, (string)($row['status'] ?? 'pending'), $orderVal,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 3. Milestone Tasks
        $insTask = $db->prepare('INSERT INTO tasks (id, milestone_id, title, notes, completed, completed_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['tasks'] ?? [] as $row) {
            if (empty($row['id']) || empty($milestoneIds[(string)($row['milestone_id'] ?? '')])) continue;
            $insTask->execute([
                (string)$row['id'], (string)$row['milestone_id'], (string)$row['title'], $row['notes'] ?? null,
                (int)($row['completed'] ?? 0), $row['completed_at'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 4. Project Sessions
        $insSess = $db->prepare('INSERT INTO project_sessions (id, project_id, user_id, summary, next_action, next_session_notes, duration_minutes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['project_sessions'] ?? [] as $row) {
            if (empty($row['id']) || empty($projectIds[(string)($row['project_id'] ?? '')])) continue;
            $insSess->execute([
                (string)$row['id'], (string)$row['project_id'], $userId, (string)($row['summary'] ?? ''),
                $row['next_action'] ?? null, $row['next_session_notes'] ?? null,
                isset($row['duration_minutes']) ? (int)$row['duration_minutes'] : null, $row['created_at'] ?? $now,
            ]);
        }

        // 5. Hardware Project Parts
        $insPart = $db->prepare('INSERT INTO project_parts (id, project_id, name, quantity, status, price, url, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['project_parts'] ?? [] as $row) {
            if (empty($row['id']) || empty($projectIds[(string)($row['project_id'] ?? '')])) continue;
            $insPart->execute([
                (string)$row['id'], (string)$row['project_id'], (string)$row['name'],
                max(1, (int)($row['quantity'] ?? 1)), (string)($row['status'] ?? 'needed'),
                $row['price'] ?? null, $row['url'] ?? null, $row['notes'] ?? null, $row['created_at'] ?? $now,
            ]);
        }

        // 6. Goals & Goal Items
        $insGoal = $db->prepare('INSERT INTO goals (id, user_id, project_id, title, description, horizon, category, status, start_value, current_value, target_value, unit, target_date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['goals'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['title'])) continue;
            $pid = !empty($row['project_id']) && !empty($projectIds[(string)$row['project_id']]) ? (string)$row['project_id'] : null;
            $goalIds[(string)$row['id']] = true;
            $insGoal->execute([
                (string)$row['id'], $userId, $pid, (string)$row['title'], $row['description'] ?? null,
                (string)($row['horizon'] ?? 'short'), (string)($row['category'] ?? 'general'),
                (string)($row['status'] ?? 'active'),
                $row['start_value'] !== null ? (float)$row['start_value'] : null,
                $row['current_value'] !== null ? (float)$row['current_value'] : null,
                $row['target_value'] !== null ? (float)$row['target_value'] : null,
                $row['unit'] ?? null, $row['target_date'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        $insGI = $db->prepare('INSERT INTO goal_items (id, goal_id, title, item_type, quantity, completed, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['goal_items'] ?? [] as $row) {
            if (empty($row['id']) || empty($goalIds[(string)($row['goal_id'] ?? '')])) continue;
            $insGI->execute([
                (string)$row['id'], (string)$row['goal_id'], (string)$row['title'],
                (string)($row['item_type'] ?? 'step'), max(1, (int)($row['quantity'] ?? 1)),
                (int)($row['completed'] ?? 0), $row['created_at'] ?? $now,
            ]);
        }

        // 7. Ideas
        $insIdea = $db->prepare('INSERT INTO ideas (id, user_id, title, content, category, stage, is_pinned, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['ideas'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['title'])) continue;
            $insIdea->execute([
                (string)$row['id'], $userId, (string)$row['title'], $row['content'] ?? null,
                (string)($row['category'] ?? 'general'), (string)($row['stage'] ?? 'spark'),
                (int)($row['is_pinned'] ?? 0), $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 8. Learning Items, Topics, Resources
        $insLearn = $db->prepare('INSERT INTO learning_items (id, user_id, title, description, category, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['learning_items'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['title'])) continue;
            $learningIds[(string)$row['id']] = true;
            $insLearn->execute([
                (string)$row['id'], $userId, (string)$row['title'], $row['description'] ?? null,
                $row['category'] ?? null, (string)($row['status'] ?? 'in_progress'),
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        $insTopic = $db->prepare('INSERT INTO learning_topics (id, learning_id, phase, title, description, key_concepts, estimated_time, is_milestone, completed, completed_at, order_index, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['learning_topics'] ?? [] as $row) {
            if (empty($row['id']) || empty($learningIds[(string)($row['learning_id'] ?? '')])) continue;
            $topicIds[(string)$row['id']] = true;
            $orderVal = (int)($row['order_index'] ?? $row['sort_order'] ?? 0);
            $insTopic->execute([
                (string)$row['id'],
                (string)$row['learning_id'],
                $row['phase'] ?? null,
                (string)$row['title'],
                $row['description'] ?? null,
                $row['key_concepts'] ?? null,
                $row['estimated_time'] ?? null,
                (int)($row['is_milestone'] ?? 0),
                (int)($row['completed'] ?? 0),
                $row['completed_at'] ?? null,
                $orderVal,
                $row['created_at'] ?? $now,
                $row['updated_at'] ?? ($row['created_at'] ?? $now),
            ]);
        }

        $insRes = $db->prepare('INSERT INTO learning_resources (id, topic_id, title, type, url, completed, last_timestamp_seconds, order_index, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['learning_resources'] ?? [] as $row) {
            if (empty($row['id']) || empty($topicIds[(string)($row['topic_id'] ?? '')])) continue;
            $insRes->execute([
                (string)$row['id'], (string)$row['topic_id'], (string)$row['title'], (string)($row['type'] ?? 'video'),
                $row['url'] ?? null, (int)($row['completed'] ?? 0), (int)($row['last_timestamp_seconds'] ?? 0),
                (int)($row['order_index'] ?? 0), $row['created_at'] ?? $now, $row['updated_at'] ?? ($row['created_at'] ?? $now),
            ]);
        }

        // 9. Reading Items
        $insRead = $db->prepare('INSERT INTO reading_items (id, user_id, title, author, cover_url, format, status, total_pages, current_page, next_reading_goal, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['reading_items'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['title'])) continue;
            $insRead->execute([
                (string)$row['id'], $userId, (string)$row['title'], $row['author'] ?? null,
                $row['cover_url'] ?? null, (string)($row['format'] ?? 'book'), (string)($row['status'] ?? 'reading'),
                isset($row['total_pages']) ? (int)$row['total_pages'] : null, (int)($row['current_page'] ?? 0),
                $row['next_reading_goal'] ?? null, $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 10. Todos & Reminders
        $insTodo = $db->prepare('INSERT INTO todos (id, user_id, project_id, title, notes, target_date, priority, completed, completed_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['todos'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['title'])) continue;
            $pid = !empty($row['project_id']) && !empty($projectIds[(string)$row['project_id']]) ? (string)$row['project_id'] : null;
            $todoIds[(string)$row['id']] = true;
            $insTodo->execute([
                (string)$row['id'], $userId, $pid, (string)$row['title'], $row['notes'] ?? null,
                (string)($row['target_date'] ?? date('Y-m-d')), (string)($row['priority'] ?? 'medium'),
                (int)($row['completed'] ?? 0), $row['completed_at'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        $insRem = $db->prepare('INSERT INTO reminders (id, user_id, todo_id, type, title, remind_at, is_read, action_url, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['reminders'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['title'])) continue;
            $tid = !empty($row['todo_id']) && !empty($todoIds[(string)$row['todo_id']]) ? (string)$row['todo_id'] : null;
            $insRem->execute([
                (string)$row['id'], $userId, $tid, (string)($row['type'] ?? 'task'),
                (string)$row['title'], (string)($row['remind_at'] ?? $now), (int)($row['is_read'] ?? 0),
                $row['action_url'] ?? null, $row['created_at'] ?? $now,
            ]);
        }

        // 11. Habits & Habit Logs
        $habitIds = [];
        $insHabit = $db->prepare('INSERT INTO habits (id, user_id, title, target_time, category, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['habits'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['title'])) continue;
            $habitIds[(string)$row['id']] = true;
            $insHabit->execute([
                (string)$row['id'], $userId, (string)$row['title'], $row['target_time'] ?? null,
                (string)($row['category'] ?? 'routine'), (int)($row['is_active'] ?? 1),
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        $insHabitLog = $db->prepare('INSERT INTO habit_logs (id, habit_id, user_id, log_date, status, miss_reason, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['habit_logs'] ?? [] as $row) {
            if (empty($row['id']) || empty($habitIds[(string)($row['habit_id'] ?? '')]) || empty($row['log_date'])) continue;
            $insHabitLog->execute([
                (string)$row['id'], (string)$row['habit_id'], $userId, (string)$row['log_date'],
                (string)($row['status'] ?? 'done'), $row['miss_reason'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 12. Night Sleep Logs
        $insSleep = $db->prepare('INSERT INTO sleep_logs (id, user_id, sleep_date, bedtime, wake_time, note, logged_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['sleep_logs'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['sleep_date']) || empty($row['bedtime'])) continue;
            $insSleep->execute([
                (string)$row['id'], $userId, (string)$row['sleep_date'], (string)$row['bedtime'],
                $row['wake_time'] ?? null, $row['note'] ?? null, $row['logged_at'] ?? $now,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 13. Contacts & Project Contacts
        $contactIds = [];
        $insContact = $db->prepare('INSERT INTO contacts (id, user_id, name, role, context, phone_or_handle, project_id, notes, last_contacted, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['contacts'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['name'])) continue;
            $pId = !empty($row['project_id']) && !empty($projectIds[(string)$row['project_id']]) ? (string)$row['project_id'] : null;
            $contactIds[(string)$row['id']] = true;
            $insContact->execute([
                (string)$row['id'], $userId, (string)$row['name'], $row['role'] ?? null,
                (string)($row['context'] ?? 'personal'), $row['phone_or_handle'] ?? null, $pId,
                $row['notes'] ?? null, $row['last_contacted'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }
        $insPc = $db->prepare('INSERT INTO project_contacts (id, project_id, contact_id, relationship_note, created_at) VALUES (?, ?, ?, ?, ?)');
        foreach ($d['project_contacts'] ?? [] as $row) {
            if (empty($row['id']) || empty($projectIds[(string)($row['project_id'] ?? '')]) || empty($contactIds[(string)($row['contact_id'] ?? '')])) continue;
            $insPc->execute([
                (string)$row['id'], (string)$row['project_id'], (string)$row['contact_id'],
                $row['relationship_note'] ?? null, $row['created_at'] ?? $now,
            ]);
        }

        // 14a. Finance Accounts & Budgets
        $accountIds = [];
        $insAcc = $db->prepare('INSERT INTO finance_accounts (id, user_id, name, account_type, opening_balance, is_default, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['finance_accounts'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['name'])) continue;
            $accountIds[(string)$row['id']] = true;
            $insAcc->execute([
                (string)$row['id'], $userId, (string)$row['name'],
                (string)($row['account_type'] ?? 'bank'), (float)($row['opening_balance'] ?? 0),
                (int)($row['is_default'] ?? 0), $row['notes'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }
        $insBud = $db->prepare('INSERT INTO finance_budgets (id, user_id, category, month_key, limit_inr, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['finance_budgets'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['category'])) continue;
            $insBud->execute([
                (string)$row['id'], $userId, (string)$row['category'],
                (string)($row['month_key'] ?? 'default'), (float)($row['limit_inr'] ?? 0),
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 14b. Ledger Entries
        $insLedger = $db->prepare('INSERT INTO ledger_entries (id, user_id, type, amount_inr, category, title, project_id, account_id, payment_method, status, entry_date, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['ledger_entries'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['title'])) continue;
            $pId = !empty($row['project_id']) && !empty($projectIds[(string)$row['project_id']]) ? (string)$row['project_id'] : null;
            $aId = !empty($row['account_id']) && !empty($accountIds[(string)$row['account_id']]) ? (string)$row['account_id'] : null;
            $insLedger->execute([
                (string)$row['id'], $userId, (string)($row['type'] ?? 'expense'),
                (float)($row['amount_inr'] ?? 0), (string)($row['category'] ?? 'General'),
                (string)$row['title'], $pId, $aId, (string)($row['payment_method'] ?? 'upi'),
                (string)($row['status'] ?? 'paid'),
                (string)($row['entry_date'] ?? date('Y-m-d')), $row['notes'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 15. Vault Snippets
        $insVault = $db->prepare('INSERT INTO vault_snippets (id, user_id, title, type, project_id, content, tags, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['vault_snippets'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['title'])) continue;
            $pId = !empty($row['project_id']) && !empty($projectIds[(string)$row['project_id']]) ? (string)$row['project_id'] : null;
            $insVault->execute([
                (string)$row['id'], $userId, (string)$row['title'], (string)($row['type'] ?? 'architecture_note'),
                $pId, (string)($row['content'] ?? ''), $row['tags'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 16. Daily Logs
        $insDaily = $db->prepare('INSERT INTO daily_logs (id, user_id, log_date, energy_level, win_of_the_day, blocker, reflection, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['daily_logs'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['log_date'])) continue;
            $insDaily->execute([
                (string)$row['id'], $userId, (string)$row['log_date'],
                max(1, min(5, (int)($row['energy_level'] ?? 3))),
                $row['win_of_the_day'] ?? null, $row['blocker'] ?? null, $row['reflection'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 17. Academic Tracker
        $insAcad = $db->prepare('INSERT INTO academic_tracker (id, user_id, course_code, course_title, semester, item_type, due_date, status, score, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['academic_tracker'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['course_code'])) continue;
            $insAcad->execute([
                (string)$row['id'], $userId, (string)$row['course_code'], $row['course_title'] ?? null,
                max(1, (int)($row['semester'] ?? 1)), (string)($row['item_type'] ?? 'assignment'),
                $row['due_date'] ?? null, (string)($row['status'] ?? 'pending'),
                $row['score'] ?? null, $row['notes'] ?? null,
                $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // 18. Maintenance Logs
        $insMaint = $db->prepare('INSERT INTO maintenance_logs (id, user_id, asset_name, service_type, odometer_or_metric, performed_date, next_due_date, cost_inr, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($d['maintenance_logs'] ?? [] as $row) {
            if (empty($row['id']) || empty($row['asset_name']) || empty($row['service_type'])) continue;
            $insMaint->execute([
                (string)$row['id'], $userId, (string)$row['asset_name'], (string)$row['service_type'],
                $row['odometer_or_metric'] ?? null, (string)($row['performed_date'] ?? date('Y-m-d')),
                $row['next_due_date'] ?? null, isset($row['cost_inr']) && $row['cost_inr'] !== null ? (float)$row['cost_inr'] : null,
                $row['notes'] ?? null, $row['created_at'] ?? $now, $row['updated_at'] ?? $now,
            ]);
        }

        // Preserve connected cloud backup credentials while restoring module toggles
        $restoredFeatures = $d['profile']['preferences']['features'] ?? null;
        if (is_array($restoredFeatures)) {
            $uStmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$userId]);
            $currRaw = $uStmt->fetchColumn();
            $currPrefs = $currRaw ? json_decode((string)$currRaw, true) : [];
            if (!is_array($currPrefs)) $currPrefs = [];
            $currPrefs['features'] = $restoredFeatures;
            $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
                ->execute([json_encode($currPrefs, JSON_UNESCAPED_UNICODE), $now, $userId]);
        }

        $db->commit();
        return [
            'projects' => count($projectIds),
            'goals' => count($goalIds),
            'ideas' => count($d['ideas'] ?? []),
            'todos' => count($todoIds),
            'readings' => count($d['reading_items'] ?? []),
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function saveLocalSnapshot(string $userId, array $payload): string
{
    $dir = __DIR__ . '/../database/backups/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId);
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $rootGuard = __DIR__ . '/../database/backups/.htaccess';
    if (!is_file($rootGuard)) {
        @file_put_contents($rootGuard, "Require all denied\nDeny from all\n");
    }

    $filename = 'doto-backup-' . gmdate('Y-m-d-His') . '.json';
    $path = $dir . '/' . $filename;
    file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);

    // Keep latest 10 local snapshots
    $files = glob($dir . '/doto-backup-*.json') ?: [];
    rsort($files);
    foreach (array_slice($files, 10) as $old) {
        @unlink($old);
    }

    return $filename;
}

function listLocalSnapshots(string $userId): array
{
    $dir = __DIR__ . '/../database/backups/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId);
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . '/doto-backup-*.json') ?: [];
    rsort($files);
    $out = [];
    foreach ($files as $file) {
        $out[] = [
            'name' => basename($file),
            'size' => filesize($file) ?: 0,
            'modified' => filemtime($file) ?: 0,
        ];
    }
    return $out;
}

// -----------------------------------------------------------------------------
// Google Drive OAuth2 & Drive v3 REST API (15 GB Free)
// -----------------------------------------------------------------------------

function getGoogleDriveAccessToken(PDO $db, string $userId, array $cfg): string
{
    if (empty($cfg['gdrive_client_id']) || empty($cfg['gdrive_client_secret']) || empty($cfg['gdrive_refresh_token'])) {
        throw new RuntimeException('Google Drive is not connected yet.');
    }

    $body = http_build_query([
        'client_id' => $cfg['gdrive_client_id'],
        'client_secret' => $cfg['gdrive_client_secret'],
        'refresh_token' => $cfg['gdrive_refresh_token'],
        'grant_type' => 'refresh_token',
    ]);
    $res = backupHttpRequest('POST', 'https://oauth2.googleapis.com/token', [
        'Content-Type: application/x-www-form-urlencoded',
    ], $body);

    $json = json_decode($res['body'], true);
    if ($res['status'] !== 200 || empty($json['access_token'])) {
        $msg = $json['error_description'] ?? ($json['error'] ?? ($res['error'] ?: 'Token refresh failed'));
        throw new RuntimeException('Google Drive auth failed: ' . $msg);
    }
    return (string)$json['access_token'];
}

function ensureGoogleDriveFolder(PDO $db, string $userId, string $accessToken, array $cfg): string
{
    if (!empty($cfg['gdrive_folder_id'])) {
        $check = backupHttpRequest('GET', 'https://www.googleapis.com/drive/v3/files/' . rawurlencode($cfg['gdrive_folder_id']) . '?fields=id,trashed', [
            'Authorization: Bearer ' . $accessToken,
        ]);
        $checkData = json_decode($check['body'], true);
        if ($check['status'] === 200 && empty($checkData['trashed'])) {
            return (string)$checkData['id'];
        }
    }

    $q = "mimeType='application/vnd.google-apps.folder' and name='DOTO Backups' and trashed=false";
    $search = backupHttpRequest('GET', 'https://www.googleapis.com/drive/v3/files?q=' . rawurlencode($q) . '&fields=files(id,name)', [
        'Authorization: Bearer ' . $accessToken,
    ]);
    $searchJson = json_decode($search['body'], true);
    if (!empty($searchJson['files'][0]['id'])) {
        $folderId = (string)$searchJson['files'][0]['id'];
        saveBackupSettings($db, $userId, ['gdrive_folder_id' => $folderId]);
        return $folderId;
    }

    $create = backupHttpRequest('POST', 'https://www.googleapis.com/drive/v3/files', [
        'Authorization: Bearer ' . $accessToken,
        'Content-Type: application/json',
    ], json_encode([
        'name' => 'DOTO Backups',
        'mimeType' => 'application/vnd.google-apps.folder',
    ]));
    $createJson = json_decode($create['body'], true);
    if ($create['status'] < 200 || $create['status'] >= 300 || empty($createJson['id'])) {
        throw new RuntimeException('Failed to create DOTO Backups folder in Google Drive.');
    }

    $folderId = (string)$createJson['id'];
    saveBackupSettings($db, $userId, ['gdrive_folder_id' => $folderId]);
    return $folderId;
}

function uploadBackupToGoogleDrive(PDO $db, string $userId, array $payload): array
{
    $cfg = getBackupSettings($db, $userId);
    $accessToken = getGoogleDriveAccessToken($db, $userId, $cfg);
    $folderId = ensureGoogleDriveFolder($db, $userId, $accessToken, $cfg);

    $filename = 'doto-backup-' . gmdate('Y-m-d-His') . '.json';
    $metadata = json_encode([
        'name' => $filename,
        'parents' => [$folderId],
        'mimeType' => 'application/json',
    ]);
    $jsonContent = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $boundary = 'doto_' . bin2hex(random_bytes(12));
    $multipartBody = "--{$boundary}\r\n"
        . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
        . $metadata . "\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
        . $jsonContent . "\r\n"
        . "--{$boundary}--";

    $res = backupHttpRequest(
        'POST',
        'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,name,size,createdTime,webViewLink',
        [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: multipart/related; boundary=' . $boundary,
        ],
        $multipartBody,
        30
    );

    $data = json_decode($res['body'], true);
    if ($res['status'] < 200 || $res['status'] >= 300 || empty($data['id'])) {
        $err = $data['error']['message'] ?? ($res['error'] ?: 'Upload failed');
        throw new RuntimeException('Google Drive upload failed: ' . $err);
    }

    saveBackupSettings($db, $userId, [
        'last_backup_at' => gmdate('c'),
        'last_backup_target' => 'Google Drive',
        'last_backup_status' => 'ok',
    ]);

    return $data;
}

function listGoogleDriveBackups(PDO $db, string $userId): array
{
    $cfg = getBackupSettings($db, $userId);
    if (empty($cfg['gdrive_refresh_token'])) {
        return [];
    }
    $accessToken = getGoogleDriveAccessToken($db, $userId, $cfg);
    $folderId = ensureGoogleDriveFolder($db, $userId, $accessToken, $cfg);

    $q = "'" . $folderId . "' in parents and trashed=false and mimeType='application/json'";
    $res = backupHttpRequest(
        'GET',
        'https://www.googleapis.com/drive/v3/files?q=' . rawurlencode($q) . '&orderBy=createdTime%20desc&pageSize=15&fields=files(id,name,size,createdTime,webViewLink)',
        ['Authorization: Bearer ' . $accessToken]
    );
    $data = json_decode($res['body'], true);
    if ($res['status'] !== 200) {
        return [];
    }
    return is_array($data['files'] ?? null) ? $data['files'] : [];
}

function downloadGoogleDriveBackup(PDO $db, string $userId, string $fileId): array
{
    $cfg = getBackupSettings($db, $userId);
    $accessToken = getGoogleDriveAccessToken($db, $userId, $cfg);
    $res = backupHttpRequest(
        'GET',
        'https://www.googleapis.com/drive/v3/files/' . rawurlencode($fileId) . '?alt=media',
        ['Authorization: Bearer ' . $accessToken],
        null,
        30
    );
    if ($res['status'] !== 200) {
        throw new RuntimeException('Could not download backup file from Google Drive.');
    }
    $payload = json_decode($res['body'], true);
    if (!is_array($payload)) {
        throw new RuntimeException('Google Drive file is not valid JSON.');
    }
    return $payload;
}

// -----------------------------------------------------------------------------
// GitHub Private Gist Backup (Free Forever, Zero-OAuth)
// -----------------------------------------------------------------------------

function uploadBackupToGitHubGist(PDO $db, string $userId, array $payload): array
{
    $cfg = getBackupSettings($db, $userId);
    $token = $cfg['github_token'];
    if ($token === '') {
        throw new RuntimeException('Add a GitHub Personal Access Token (gist scope) first.');
    }

    $body = json_encode([
        'description' => 'DOTO Workspace Backup (' . gmdate('Y-m-d H:i') . ' UTC)',
        'public' => false,
        'files' => [
            'doto-backup.json' => [
                'content' => json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ],
        ],
    ]);

    $headers = [
        'Authorization: Bearer ' . $token,
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
        'Content-Type: application/json',
    ];

    $gistId = $cfg['github_gist_id'];
    if ($gistId !== '') {
        $res = backupHttpRequest('PATCH', 'https://api.github.com/gists/' . rawurlencode($gistId), $headers, $body, 25);
        if ($res['status'] === 404) {
            $gistId = ''; // Recreate if user deleted gist on GitHub
        }
    }

    if ($gistId === '') {
        $res = backupHttpRequest('POST', 'https://api.github.com/gists', $headers, $body, 25);
    }

    $data = json_decode($res['body'], true);
    if ($res['status'] < 200 || $res['status'] >= 300 || empty($data['id'])) {
        $msg = $data['message'] ?? ($res['error'] ?: 'GitHub Gist upload failed');
        throw new RuntimeException('GitHub Gist error: ' . $msg);
    }

    saveBackupSettings($db, $userId, [
        'github_gist_id' => (string)$data['id'],
        'github_gist_url' => (string)($data['html_url'] ?? ''),
        'last_backup_at' => gmdate('c'),
        'last_backup_target' => 'GitHub Private Gist',
        'last_backup_status' => 'ok',
    ]);

    return $data;
}

function downloadBackupFromGitHubGist(PDO $db, string $userId): array
{
    $cfg = getBackupSettings($db, $userId);
    if ($cfg['github_token'] === '' || $cfg['github_gist_id'] === '') {
        throw new RuntimeException('No GitHub Gist backup found to restore.');
    }
    $res = backupHttpRequest('GET', 'https://api.github.com/gists/' . rawurlencode($cfg['github_gist_id']), [
        'Authorization: Bearer ' . $cfg['github_token'],
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
    ], null, 25);

    $data = json_decode($res['body'], true);
    $rawContent = $data['files']['doto-backup.json']['content'] ?? '';
    if ($rawContent === '' && !empty($data['files']['doto-backup.json']['raw_url'])) {
        $rawRes = backupHttpRequest('GET', (string)$data['files']['doto-backup.json']['raw_url'], [
            'Authorization: Bearer ' . $cfg['github_token'],
        ], null, 25);
        $rawContent = $rawRes['body'];
    }

    $payload = json_decode((string)$rawContent, true);
    if (!is_array($payload)) {
        throw new RuntimeException('Could not parse backup JSON from GitHub Gist.');
    }
    return $payload;
}
