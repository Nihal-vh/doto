<?php
declare(strict_types=1);

/**
 * Escapes output for safe HTML rendering.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generates and stores a CSRF token in the session if not present.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Generates an HTML hidden input for CSRF protection.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/**
 * Verifies the incoming CSRF token.
 */
function verifyCsrf(): bool
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Emits a JSON response and exits.
 */
function jsonResponse(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Redirects to a specified URL and exits.
 */
function redirect(string $url): void
{
    header("Location: $url");
    exit;
}

/**
 * Sets a flash notification message in the session.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type, // 'success', 'error', 'info', 'warning'
        'message' => $message,
    ];
}

/**
 * Retrieves and clears the flash notification.
 */
function getFlash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Formats a date string safely.
 */
function formatDate(?string $date, string $format = 'M j, Y'): string
{
    if (!$date) {
        return '';
    }
    try {
        $dt = new DateTime($date);
        return $dt->format($format);
    } catch (Exception) {
        return $date;
    }
}

/**
 * Formats relative time (e.g. "2 hours ago", "yesterday", "in 3 days").
 */
function formatRelativeTime(?string $datetime): string
{
    if (!$datetime) {
        return 'Never';
    }
    try {
        $now = new DateTime();
        $ago = new DateTime($datetime);
        $diff = $now->diff($ago);

        if ($diff->days == 0) {
            if ($diff->h == 0) {
                if ($diff->i == 0) {
                    return 'just now';
                }
                return $diff->i . 'm ago';
            }
            return $diff->h . 'h ago';
        }
        if ($diff->days == 1) {
            return $ago > $now ? 'tomorrow' : 'yesterday';
        }
        if ($diff->days < 7) {
            return $diff->days . 'd ago';
        }
        if ($diff->days < 30) {
            $weeks = (int)floor($diff->days / 7);
            return $weeks . ($weeks === 1 ? 'w ago' : 'w ago');
        }
        return $ago->format('M j, Y');
    } catch (Exception) {
        return $datetime;
    }
}

/**
 * Returns formatted today date string (Y-m-d).
 */
function getTodayDate(): string
{
    return date('Y-m-d');
}

/**
 * Returns formatted tomorrow date string (Y-m-d).
 */
function getTomorrowDate(): string
{
    return date('Y-m-d', strtotime('+1 day'));
}

/**
 * Returns formatted yesterday date string (Y-m-d).
 */
function getYesterdayDate(): string
{
    return date('Y-m-d', strtotime('-1 day'));
}

/**
 * Returns a DateTimeImmutable in the user's preferred notification timezone (falls back to PHP default timezone).
 */
function getUserLocalNow(array $userPrefs = []): DateTimeImmutable
{
    $tzName = trim((string)($userPrefs['notifications']['timezone'] ?? ''));
    if ($tzName !== '') {
        try {
            return new DateTimeImmutable('now', new DateTimeZone($tzName));
        } catch (Throwable $e) {
            // Fall back to default timezone below
        }
    }
    return new DateTimeImmutable('now');
}

/**
 * Retrieves active reminders and notification alerts for a user:
 * - Overdue incomplete tasks
 * - Tasks scheduled for today (or missing today tasks nudge)
 * - Unlogged daily habits / missing habit setup
 * - Morning wake-up check-in or night bedtime reminder
 * - Custom scheduled reminders
 * - Stagnant in-progress project continuity alerts
 * - Evening plan-tomorrow reminder
 */
function getPendingNotifications(string $userId, ?array $userFeatures = null): array
{
    $db = Database::getInstance();
    $items = [];
    $allowProjects = $userFeatures ? ($userFeatures['projects'] ?? true) : true;
    $allowPlan = $userFeatures ? ($userFeatures['plan'] ?? true) : true;
    $allowHabits = $userFeatures ? ($userFeatures['habits'] ?? true) : true;

    $prefStmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
    $prefStmt->execute([$userId]);
    $rawPrefs = $prefStmt->fetchColumn();
    $userPrefs = $rawPrefs ? (json_decode((string)$rawPrefs, true) ?: []) : [];
    $dismissed = is_array($userPrefs['dismissed_notifications'] ?? null) ? $userPrefs['dismissed_notifications'] : [];

    $localNow = getUserLocalNow($userPrefs);
    $today = $localNow->format('Y-m-d');
    $tomorrow = $localNow->modify('+1 day')->format('Y-m-d');
    $currentHour = (int)$localNow->format('G');
    $currentMinutes = ($currentHour * 60) + (int)$localNow->format('i');

    // 1. Overdue tasks
    $stmt = $db->prepare('SELECT id, title, target_date, priority, project_id FROM todos WHERE user_id = ? AND target_date < ? AND completed = 0 ORDER BY target_date ASC LIMIT 10');
    $stmt->execute([$userId, $today]);
    foreach ($stmt->fetchAll() as $t) {
        $items[] = [
            'id' => 'overdue_' . $t['id'],
            'todo_id' => $t['id'],
            'type' => 'overdue',
            'priority' => $t['priority'],
            'title' => $t['title'],
            'subtitle' => 'Overdue since ' . formatDate($t['target_date'], 'M j'),
            'badge' => 'Overdue',
            'badge_color' => 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300',
            'icon' => 'alert-circle',
            'icon_color' => 'text-rose-500',
            'action_type' => 'todo',
            'action_url' => 'todos.php?date=' . urlencode($t['target_date']),
        ];
    }

    // 2. Tasks due today (and nudge if none added yet during daytime)
    $stmt = $db->prepare('SELECT id, title, target_date, priority, project_id FROM todos WHERE user_id = ? AND target_date = ? AND completed = 0 ORDER BY (priority = "high") DESC, created_at ASC LIMIT 12');
    $stmt->execute([$userId, $today]);
    $todayPending = $stmt->fetchAll();
    foreach ($todayPending as $t) {
        $items[] = [
            'id' => 'today_' . $t['id'],
            'todo_id' => $t['id'],
            'type' => 'due_today',
            'priority' => $t['priority'],
            'title' => $t['title'],
            'subtitle' => 'Scheduled for today (' . ucfirst($t['priority']) . ' priority)',
            'badge' => 'Today',
            'badge_color' => 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
            'icon' => 'clock',
            'icon_color' => 'text-amber-500',
            'action_type' => 'todo',
            'action_url' => 'todos.php',
        ];
    }

    $emptyToday = false;
    $totTodayStmt = $db->prepare('SELECT COUNT(*) FROM todos WHERE user_id = ? AND target_date = ?');
    $totTodayStmt->execute([$userId, $today]);
    if ((int)$totTodayStmt->fetchColumn() === 0 && $currentHour >= 7) {
        $emptyToday = true;
        $emptyKey = 'empty_today_' . $today;
        if (empty($dismissed[$emptyKey])) {
            $items[] = [
                'id' => $emptyKey,
                'type' => 'empty_today',
                'title' => 'Add today\'s priorities',
                'subtitle' => 'No tasks scheduled for today yet — capture what matters most.',
                'badge' => 'Daily Setup',
                'badge_color' => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                'icon' => 'list-plus',
                'icon_color' => 'text-zinc-600 dark:text-zinc-300',
                'action_type' => 'link',
                'action_url' => 'todos.php',
            ];
        }
    }

    // 3. Daily Habits & Non-Negotiables (missing setup or unlogged today)
    $habitsPendingCount = 0;
    if ($allowHabits) {
        $hStmt = $db->prepare('SELECT id, title, target_time, category FROM habits WHERE user_id = ? AND is_active = 1 ORDER BY created_at ASC');
        $hStmt->execute([$userId]);
        $activeHabits = $hStmt->fetchAll();

        if (empty($activeHabits)) {
            $setupKey = 'habits_setup_' . $today;
            if (empty($dismissed[$setupKey])) {
                $items[] = [
                    'id' => $setupKey,
                    'type' => 'habit_setup',
                    'title' => 'Add your daily non-negotiables',
                    'subtitle' => 'No daily habits configured yet (e.g. wake up at 5 AM, exercise, reading).',
                    'badge' => 'Habits',
                    'badge_color' => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                    'icon' => 'repeat',
                    'icon_color' => 'text-zinc-600 dark:text-zinc-300',
                    'action_type' => 'link',
                    'action_url' => 'habits.php',
                ];
            }
        } else {
            $lStmt = $db->prepare('SELECT habit_id FROM habit_logs WHERE user_id = ? AND log_date = ?');
            $lStmt->execute([$userId, $today]);
            $loggedIds = array_flip($lStmt->fetchAll(PDO::FETCH_COLUMN));
            $unlogged = array_values(array_filter($activeHabits, fn($h) => !isset($loggedIds[$h['id']])));
            $habitsPendingCount = count($unlogged);
            if ($habitsPendingCount > 0) {
                $unlogKey = 'habits_unlogged_' . $today;
                if (empty($dismissed[$unlogKey])) {
                    $previewTitles = array_map(fn($h) => $h['title'], array_slice($unlogged, 0, 2));
                    $moreCount = max(0, $habitsPendingCount - count($previewTitles));
                    $summaryList = implode(', ', $previewTitles) . ($moreCount > 0 ? " (+{$moreCount} more)" : '');
                    $items[] = [
                        'id' => $unlogKey,
                        'type' => 'habit_pending',
                        'title' => $habitsPendingCount === 1 ? ('Daily habit: ' . $unlogged[0]['title']) : "{$habitsPendingCount} daily habits not logged today",
                        'subtitle' => 'Check in Done or log Miss Reason: ' . $summaryList,
                        'badge' => 'Daily',
                        'badge_color' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
                        'icon' => 'repeat',
                        'icon_color' => 'text-emerald-500',
                        'action_type' => 'link',
                        'action_url' => 'habits.php',
                    ];
                }
            }
        }
    }

    // 4. Open Morning Wake-Up Check-in / Night Bedtime Check-in
    $wakeupPending = false;
    if ($allowHabits) {
        $openSleepStmt = $db->prepare('SELECT sleep_date, bedtime FROM sleep_logs WHERE user_id = ? AND (wake_time IS NULL OR wake_time = "") ORDER BY sleep_date DESC LIMIT 1');
        $openSleepStmt->execute([$userId]);
        $openSleep = $openSleepStmt->fetch();
        if ($openSleep && $currentHour >= 5) {
            $wakeupPending = true;
            $wKey = 'wakeup_' . $openSleep['sleep_date'];
            if (empty($dismissed[$wKey])) {
                $bedFmt = date('g:i A', strtotime('2000-01-01 ' . $openSleep['bedtime']));
                $items[] = [
                    'id' => $wKey,
                    'type' => 'wakeup',
                    'title' => 'Log your wake-up time',
                    'subtitle' => "Slept at {$bedFmt} — record what time you woke up to log sleep duration.",
                    'badge' => 'Sleep Log',
                    'badge_color' => 'bg-sky-100 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300',
                    'icon' => 'sunrise',
                    'icon_color' => 'text-sky-500',
                    'action_type' => 'link',
                    'action_url' => 'index.php#night-sleep-card',
                ];
            }
        }

        // Bedtime reminder if within 20 min of sleep_target (or after 21:00) and tonight's log isn't recorded
        $sleepTarget = (string)($userPrefs['sleep_target'] ?? '22:30');
        $targetMins = 22 * 60 + 30;
        if (preg_match('/^(\d{2}):(\d{2})$/', $sleepTarget, $tm)) {
            $targetMins = ((int)$tm[1] * 60) + (int)$tm[2];
        }
        $isNearBedtime = ($targetMins >= 18 * 60 && $currentMinutes >= max(20 * 60, $targetMins - 20)) || ($targetMins < 5 * 60 && ($currentHour >= 22 || $currentHour < 5));
        if ($isNearBedtime) {
            $sleepCheckDate = $currentHour < 5 ? $localNow->modify('-1 day')->format('Y-m-d') : $today;
            $sChk = $db->prepare('SELECT id FROM sleep_logs WHERE user_id = ? AND sleep_date = ? LIMIT 1');
            $sChk->execute([$userId, $sleepCheckDate]);
            if (!$sChk->fetch()) {
                $bKey = 'bedtime_' . $sleepCheckDate;
                if (empty($dismissed[$bKey])) {
                    $tFmt = date('g:i A', strtotime('2000-01-01 ' . $sleepTarget));
                    $items[] = [
                        'id' => $bKey,
                        'type' => 'bedtime',
                        'title' => 'Log night sleep time',
                        'subtitle' => "Target bedtime {$tFmt} — log Going to Sleep before resting.",
                        'badge' => 'Night',
                        'badge_color' => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                        'icon' => 'moon',
                        'icon_color' => 'text-zinc-500',
                        'action_type' => 'link',
                        'action_url' => 'index.php#night-sleep-card',
                    ];
                }
            }
        }
    }

    // 5. Custom scheduled reminders
    $nowStr = date('Y-m-d H:i:s');
    $stmt = $db->prepare('SELECT id, todo_id, title, remind_at, action_url FROM reminders WHERE user_id = ? AND remind_at <= ? AND is_read = 0 ORDER BY remind_at DESC LIMIT 10');
    $stmt->execute([$userId, $nowStr]);
    foreach ($stmt->fetchAll() as $r) {
        $items[] = [
            'id' => 'reminder_' . $r['id'],
            'reminder_id' => $r['id'],
            'todo_id' => $r['todo_id'],
            'type' => 'reminder',
            'title' => $r['title'],
            'subtitle' => 'Reminder scheduled for ' . formatRelativeTime($r['remind_at']),
            'badge' => 'Reminder',
            'badge_color' => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
            'icon' => 'bell-ring',
            'icon_color' => 'text-zinc-600 dark:text-zinc-400',
            'action_type' => 'reminder',
            'action_url' => $r['action_url'] ?? 'todos.php',
        ];
    }

    // 6. Stagnant Projects (> 3 days with no work session)
    if ($allowProjects) {
        $threeDaysAgo = date('Y-m-d H:i:s', strtotime('-3 days'));
        $stmt = $db->prepare('SELECT id, name, resume_next_action, last_worked_on FROM projects WHERE user_id = ? AND status = "in_progress" AND (last_worked_on IS NULL OR last_worked_on < ?) LIMIT 3');
        $stmt->execute([$userId, $threeDaysAgo]);
        foreach ($stmt->fetchAll() as $p) {
            $projKey = 'proj_' . $p['id'];
            if ((int)($dismissed[$projKey] ?? 0) > time()) {
                continue;
            }
            $items[] = [
                'id' => $projKey,
                'type' => 'project',
                'title' => 'Project Continuity: ' . $p['name'],
                'subtitle' => !empty($p['resume_next_action']) ? 'Next action: ' . $p['resume_next_action'] : 'No session logged recently',
                'badge' => 'Continuity',
                'badge_color' => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                'icon' => 'folder-kanban',
                'icon_color' => 'text-zinc-600 dark:text-zinc-400',
                'action_type' => 'link',
                'action_url' => 'project-detail.php?id=' . urlencode($p['id']),
            ];
        }
    }

    // 6b. Upcoming Academic Deadlines (next 7 days or overdue)
    $allowAcademics = $userFeatures ? ($userFeatures['academics'] ?? true) : true;
    if ($allowAcademics) {
        $inSevenDays = $localNow->modify('+7 days')->format('Y-m-d');
        $aStmt = $db->prepare('SELECT id, course_code, item_type, due_date FROM academic_tracker WHERE user_id = ? AND status IN ("pending", "in_progress") AND due_date IS NOT NULL AND due_date <= ? ORDER BY due_date ASC LIMIT 3');
        $aStmt->execute([$userId, $inSevenDays]);
        foreach ($aStmt->fetchAll() as $ac) {
            $acKey = 'acad_' . $ac['id'];
            if ((int)($dismissed[$acKey] ?? 0) > time()) continue;
            $items[] = [
                'id' => $acKey,
                'type' => 'academic',
                'title' => $ac['course_code'] . ' ' . ucfirst(str_replace('_', ' ', $ac['item_type'])),
                'subtitle' => ($ac['due_date'] < $today ? 'Overdue since ' : 'Due ') . formatDate($ac['due_date'], 'M j'),
                'badge' => 'IGNOU',
                'badge_color' => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                'icon' => 'book-marked',
                'icon_color' => 'text-zinc-600 dark:text-zinc-400',
                'action_type' => 'link',
                'action_url' => 'academics.php',
            ];
        }
    }

    // 6c. Upcoming Maintenance Due Soon (next 14 days or overdue)
    $allowMaint = $userFeatures ? ($userFeatures['maintenance'] ?? true) : true;
    if ($allowMaint) {
        $inFourteenDays = $localNow->modify('+14 days')->format('Y-m-d');
        $mStmt = $db->prepare('SELECT id, asset_name, service_type, next_due_date FROM maintenance_logs WHERE user_id = ? AND next_due_date IS NOT NULL AND next_due_date <= ? ORDER BY next_due_date ASC LIMIT 3');
        $mStmt->execute([$userId, $inFourteenDays]);
        foreach ($mStmt->fetchAll() as $mt) {
            $mtKey = 'maint_' . $mt['id'];
            if ((int)($dismissed[$mtKey] ?? 0) > time()) continue;
            $items[] = [
                'id' => $mtKey,
                'type' => 'maintenance',
                'title' => $mt['asset_name'] . ': ' . $mt['service_type'],
                'subtitle' => ($mt['next_due_date'] < $today ? 'Service overdue since ' : 'Service due ') . formatDate($mt['next_due_date'], 'M j'),
                'badge' => 'Service',
                'badge_color' => 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
                'icon' => 'wrench',
                'icon_color' => 'text-amber-500',
                'action_type' => 'link',
                'action_url' => 'maintenance.php',
            ];
        }
    }

    // 7. Evening Plan-Tomorrow reminder
    if ($allowPlan && $currentHour >= 17) {
        $planKey = 'plan_' . $tomorrow;
        if (empty($dismissed[$planKey])) {
            $tStmt = $db->prepare('SELECT COUNT(*) FROM todos WHERE user_id = ? AND target_date = ?');
            $tStmt->execute([$userId, $tomorrow]);
            $tomorrowTodosCount = (int)$tStmt->fetchColumn();
            if ($tomorrowTodosCount === 0) {
                $items[] = [
                    'id' => 'plan_tomorrow',
                    'type' => 'plan',
                    'title' => 'Plan tomorrow\'s priorities',
                    'subtitle' => 'You haven\'t scheduled any focus tasks for tomorrow yet.',
                    'badge' => 'Planning',
                    'badge_color' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
                    'icon' => 'calendar-plus',
                    'icon_color' => 'text-emerald-500',
                    'action_type' => 'link',
                    'action_url' => 'plan-tomorrow.php',
                ];
            }
        }
    }

    $rawNotifPrefs = is_array($userPrefs['notifications'] ?? null) ? $userPrefs['notifications'] : [];
    $cadenceMin = (int)($rawNotifPrefs['cadence_minutes'] ?? 90);
    if (!in_array($cadenceMin, [30, 60, 90, 120, 180], true)) {
        $cadenceMin = 90;
    }

    return [
        'count' => count($items),
        'items' => $items,
        'overdue_count' => count(array_filter($items, fn($i) => $i['type'] === 'overdue')),
        'today_count' => count(array_filter($items, fn($i) => $i['type'] === 'due_today')),
        'habits_pending_count' => $habitsPendingCount,
        'wakeup_pending' => $wakeupPending,
        'empty_today' => $emptyToday,
        'cadence_minutes' => $cadenceMin,
        'notifications_enabled' => array_key_exists('enabled', $rawNotifPrefs) ? (bool)$rawNotifPrefs['enabled'] : true,
    ];
}

if (!function_exists('fmtInr')) {
    function fmtInr(float $val): string
    {
        $sign = $val < 0 ? '-' : '';
        return $sign . '₹' . number_format(abs($val), 2);
    }
}

if (!function_exists('parseTopicConcepts')) {
    function parseTopicConcepts(?string $raw): array
    {
        $raw = trim((string)$raw);
        if ($raw === '') {
            return [];
        }
        $parts = str_contains($raw, "\n") ? (preg_split('/\r\n|\r|\n/', $raw) ?: []) : explode(',', $raw);
        $clean = [];
        foreach ($parts as $p) {
            $item = trim(ltrim($p, "-*• \t"));
            if ($item !== '') {
                $clean[] = $item;
            }
        }
        return $clean;
    }
}

if (!function_exists('formatResourceSeconds')) {
    function formatResourceSeconds(int $secs): string
    {
        if ($secs <= 0) {
            return '';
        }
        $h = intdiv($secs, 3600);
        $m = intdiv($secs % 3600, 60);
        $s = $secs % 60;
        if ($h > 0) {
            return sprintf('%dh %02dm', $h, $m);
        }
        return sprintf('%d:%02d', $m, $s);
    }
}
