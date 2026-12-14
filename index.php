<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireAuth();
$userId = $user['id'];
$userFeatures = getUserFeatures($user);
$db = Database::getInstance();

$today = getTodayDate();
$tomorrow = getTomorrowDate();
$activeNav = 'dashboard';
$pageTitle = 'Focus Dashboard';

// 1. Overdue Todos
$stmt = $db->prepare('SELECT id, title, target_date, priority FROM todos WHERE user_id = ? AND target_date < ? AND completed = 0 ORDER BY target_date ASC');
$stmt->execute([$userId, $today]);
$overdueTodos = $stmt->fetchAll();

// 2. Active Projects
$stmt = $db->prepare('
    SELECT p.*, 
           (SELECT s.summary FROM project_sessions s WHERE s.project_id = p.id ORDER BY s.created_at DESC LIMIT 1) as last_session_summary,
           (SELECT s.next_action FROM project_sessions s WHERE s.project_id = p.id ORDER BY s.created_at DESC LIMIT 1) as last_session_next_action,
           (SELECT s.created_at FROM project_sessions s WHERE s.project_id = p.id ORDER BY s.created_at DESC LIMIT 1) as last_session_date
    FROM projects p
    WHERE p.user_id = ? AND p.status = "in_progress"
    ORDER BY COALESCE(p.last_worked_on, p.updated_at) DESC
    LIMIT 6
');
$stmt->execute([$userId]);
$activeProjects = $stmt->fetchAll();

// Selected project for Hero
$selectedProjectId = $_GET['project_id'] ?? ($activeProjects[0]['id'] ?? null);
$primaryProject = null;
foreach ($activeProjects as $proj) {
    if ($proj['id'] === $selectedProjectId) {
        $primaryProject = $proj;
        break;
    }
}
if (!$primaryProject && !empty($activeProjects)) {
    $primaryProject = $activeProjects[0];
}

// 3. Active Learning Item (pick first uncompleted step in roadmap order)
$stmt = $db->prepare('
    SELECT l.id, l.title, l.category,
           (SELECT COUNT(*) FROM learning_topics lt WHERE lt.learning_id = l.id) as total_topics,
           (SELECT COUNT(*) FROM learning_topics lt WHERE lt.learning_id = l.id AND lt.completed = 1) as completed_topics,
           (SELECT lt.title FROM learning_topics lt WHERE lt.learning_id = l.id AND lt.completed = 0 ORDER BY lt.order_index ASC, lt.created_at ASC LIMIT 1) as current_topic_title,
           (SELECT lt.phase FROM learning_topics lt WHERE lt.learning_id = l.id AND lt.completed = 0 ORDER BY lt.order_index ASC, lt.created_at ASC LIMIT 1) as current_topic_phase
    FROM learning_items l
    WHERE l.user_id = ? AND l.status = "in_progress"
    ORDER BY l.updated_at DESC
    LIMIT 1
');
$stmt->execute([$userId]);
$activeLearning = $stmt->fetch();

// 4. Active Reading Item
$stmt = $db->prepare('
    SELECT * FROM reading_items
    WHERE user_id = ? AND status = "reading"
    ORDER BY updated_at DESC
    LIMIT 1
');
$stmt->execute([$userId]);
$activeReading = $stmt->fetch();

// 5. Today's Todos
$stmt = $db->prepare('
    SELECT t.*, p.name as project_name
    FROM todos t
    LEFT JOIN projects p ON t.project_id = p.id
    WHERE t.user_id = ? AND t.target_date = ?
    ORDER BY t.completed ASC, t.priority = "high" DESC, t.created_at ASC
');
$stmt->execute([$userId, $today]);
$todayTodos = $stmt->fetchAll();

// 6. Tomorrow's Todos
$stmt = $db->prepare('
    SELECT t.*, p.name as project_name
    FROM todos t
    LEFT JOIN projects p ON t.project_id = p.id
    WHERE t.user_id = ? AND t.target_date = ?
    ORDER BY t.completed ASC, t.priority = "high" DESC, t.created_at ASC
');
$stmt->execute([$userId, $tomorrow]);
$tomorrowTodos = $stmt->fetchAll();

// 7. Active Goals (top 3 for Focus continuity)
$activeGoals = [];
if (!empty($userFeatures['goals'])) {
    $stmt = $db->prepare('
        SELECT id, title, horizon, category, start_value, current_value, target_value, unit
        FROM goals
        WHERE user_id = ? AND status = "active"
        ORDER BY CASE WHEN horizon = "short" THEN 0 ELSE 1 END, updated_at DESC
        LIMIT 3
    ');
    $stmt->execute([$userId]);
    $activeGoals = $stmt->fetchAll();
}

// 8. Pinned / Recent Ideas (top 2)
$topIdeas = [];
if (!empty($userFeatures['ideas'])) {
    $stmt = $db->prepare('
        SELECT id, title, category, stage, is_pinned
        FROM ideas
        WHERE user_id = ?
        ORDER BY is_pinned DESC, updated_at DESC
        LIMIT 2
    ');
    $stmt->execute([$userId]);
    $topIdeas = $stmt->fetchAll();
}

// 9. Daily Habits & Today Check-ins
$todayHabits = [];
$todayHabitLogs = [];
if (!empty($userFeatures['habits'])) {
    $stmt = $db->prepare('SELECT id, title, target_time, category FROM habits WHERE user_id = ? AND is_active = 1 ORDER BY created_at ASC');
    $stmt->execute([$userId]);
    $todayHabits = $stmt->fetchAll();

    $lStmt = $db->prepare('SELECT habit_id, status, miss_reason FROM habit_logs WHERE user_id = ? AND log_date = ?');
    $lStmt->execute([$userId, $today]);
    foreach ($lStmt->fetchAll() as $hl) {
        $todayHabitLogs[$hl['habit_id']] = $hl;
    }
}

// 10. Night Sleep & Wake-Up State (detect open sleep session needing wake-up)
$yesterday = getYesterdayDate();
$sStmt = $db->prepare('SELECT sleep_date, bedtime, wake_time, note FROM sleep_logs WHERE user_id = ? AND sleep_date IN (?, ?) ORDER BY sleep_date DESC');
$sStmt->execute([$userId, $today, $yesterday]);
$sleepLogsByDate = [];
$openSleepLog = null;
foreach ($sStmt->fetchAll() as $sl) {
    $sleepLogsByDate[$sl['sleep_date']] = $sl;
    if ($openSleepLog === null && empty($sl['wake_time'])) {
        $openSleepLog = $sl;
    }
}
$userPrefsArr = !empty($user['preferences']) ? (json_decode((string)$user['preferences'], true) ?: []) : [];
$sleepTarget = (string)($userPrefsArr['sleep_target'] ?? '22:30');

// 11. This Month's Personal Finance Snapshot
$dashFinance = ['income' => 0.0, 'expense' => 0.0, 'net' => 0.0, 'accounts' => [], 'default_account_id' => ''];
if (!empty($userFeatures['ledger'])) {
    $curMonth = substr($today, 0, 7);
    $fStmt = $db->prepare('SELECT type, status, amount_inr FROM ledger_entries WHERE user_id = ? AND substr(entry_date, 1, 7) = ?');
    $fStmt->execute([$userId, $curMonth]);
    foreach ($fStmt->fetchAll() as $fr) {
        $amt = (float)$fr['amount_inr'];
        if ($fr['type'] === 'income' || ($fr['type'] === 'receivable' && $fr['status'] === 'paid')) {
            $dashFinance['income'] += $amt;
        } elseif ($fr['type'] === 'expense') {
            $dashFinance['expense'] += $amt;
        }
    }
    $dashFinance['net'] = $dashFinance['income'] - $dashFinance['expense'];

    $faStmt = $db->prepare('SELECT id, name, is_default FROM finance_accounts WHERE user_id = ? ORDER BY is_default DESC, name ASC');
    $faStmt->execute([$userId]);
    $dashFinance['accounts'] = $faStmt->fetchAll();
    foreach ($dashFinance['accounts'] as $fa) {
        if ((int)$fa['is_default'] === 1 || $dashFinance['default_account_id'] === '') {
            $dashFinance['default_account_id'] = $fa['id'];
            if ((int)$fa['is_default'] === 1) break;
        }
    }
}

require_once __DIR__ . '/includes/layout-start.php';
?>

<div class="w-full space-y-5 min-w-0">
    <!-- Top Row: Minimal Header & Quick Actions -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Focus
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 font-normal mt-0.5">
                <?= date('l, F j') ?> &middot; Good <?= (int)date('H') < 12 ? 'morning' : ((int)date('H') < 17 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $user['name'])[0]) ?>
            </p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" onclick="openNightSleepCard(false)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-200/50 dark:hover:bg-zinc-800/50 transition cursor-pointer" title="Log sleep or wake-up time">
                <i data-lucide="<?= $openSleepLog ? 'sunrise' : 'moon' ?>" class="w-3.5 h-3.5"></i>
                <span><?= $openSleepLog ? 'Log Wake-up' : 'Sleep' ?></span>
            </button>
            <?php if (!empty($userFeatures['plan'])): ?>
                <a href="plan-tomorrow.php" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-200/50 dark:hover:bg-zinc-800/50 transition cursor-pointer">
                    <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                    <span>Plan tomorrow</span>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['projects'])): ?>
                <button type="button" onclick="openLogSessionModal(<?= $primaryProject ? "'" . e($primaryProject['id']) . "'" : 'null' ?>)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs active:scale-[0.98] cursor-pointer">
                    <i data-lucide="history" class="w-3.5 h-3.5"></i>
                    <span>Log session</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Overdue Alert (if any) - Borderless Pill Banner -->
    <?php if (!empty($overdueTodos)): ?>
        <div class="p-3.5 rounded-2xl bg-amber-500/10 text-amber-900 dark:text-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
            <div class="flex items-center gap-2.5">
                <i data-lucide="alert-circle" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0"></i>
                <div class="text-xs">
                    <span class="font-semibold"><?= count($overdueTodos) ?> overdue <?= count($overdueTodos) === 1 ? 'task' : 'tasks' ?></span> pending from past days.
                </div>
            </div>
            <div class="flex items-center gap-2 self-end sm:self-center">
                <form action="actions.php?action=carry_forward_todos" method="POST">
                    <?= csrfField() ?>
                    <button type="submit" class="px-3 py-1 rounded-lg text-xs font-medium bg-amber-600 text-white hover:bg-amber-700 transition cursor-pointer">
                        Carry forward
                    </button>
                </form>
                <form action="actions.php?action=skip_todos" method="POST" onsubmit="return confirm('Dismiss all overdue tasks?');">
                    <?= csrfField() ?>
                    <button type="submit" class="px-2 py-1 rounded-lg text-xs font-medium text-amber-800 dark:text-amber-300 hover:bg-amber-500/20 transition cursor-pointer">
                        Dismiss
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- Sleep & Wake-Up Card (shows Going to Sleep at night, then flips Wake-Up right to the front once sleep is toggled) -->
    <div id="night-sleep-card" class="<?= $openSleepLog ? '' : 'hidden ' ?>rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 space-y-3.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div id="sleep-card-icon-box" class="w-8 h-8 rounded-xl bg-zinc-100 dark:bg-[#202023] text-zinc-700 dark:text-zinc-200 flex items-center justify-center shrink-0">
                    <i data-lucide="<?= $openSleepLog ? 'sunrise' : 'moon' ?>" class="w-4 h-4"></i>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900 dark:text-white" id="night-sleep-heading">
                        <?= $openSleepLog ? 'Log Wake-up Time' : 'Going to sleep?' ?>
                    </h2>
                    <p class="text-[11px] text-zinc-400" id="night-sleep-sub">
                        <?php if ($openSleepLog): ?>
                            Went to sleep on <?= formatDate($openSleepLog['sleep_date'], 'M j') ?> at <?= e(date('g:i A', strtotime('2026-01-01 ' . $openSleepLog['bedtime']))) ?>
                        <?php else: ?>
                            Target bedtime: <?= e(date('g:i A', strtotime('2026-01-01 ' . $sleepTarget))) ?> &middot; Toggling sets wake-up ready up front
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <?php if ($openSleepLog): ?>
                    <button type="button" onclick="switchSleepCardToBedtime()" class="text-[11px] text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 underline cursor-pointer">
                        Edit bedtime
                    </button>
                <?php endif; ?>
                <button type="button" onclick="document.getElementById('night-sleep-card').classList.add('hidden')" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 flex items-center justify-center cursor-pointer" title="Hide for now">
                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                </button>
            </div>
        </div>

        <!-- Panel 1: Log Going-to-Sleep (Night) -->
        <form id="sleep-bedtime-form" action="actions.php?action=log_sleep" method="POST" class="<?= $openSleepLog ? 'hidden ' : '' ?>space-y-3">
            <?= csrfField() ?>
            <input type="hidden" name="sleep_date" id="night-sleep-date" value="<?= e($openSleepLog['sleep_date'] ?? $today) ?>">
            <input type="hidden" name="redirect_to" value="index.php">

            <div class="flex flex-wrap items-center gap-2">
                <input type="time" name="bedtime" id="night-sleep-time" value="<?= e($openSleepLog['bedtime'] ?? '') ?>" required class="rounded-xl bg-zinc-100/70 dark:bg-[#202023] px-3 py-2 text-xs font-mono font-semibold text-zinc-900 dark:text-white border-0 focus:outline-none">
                <button type="button" onclick="setNightSleepNow()" class="px-2.5 py-1.5 rounded-lg text-[11px] font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">Now</button>
                <button type="button" onclick="setNightSleepPreset('22:30')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-mono bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-400 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">10:30 PM</button>
                <button type="button" onclick="setNightSleepPreset('23:00')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-mono bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-400 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">11:00 PM</button>
                <button type="button" onclick="setNightSleepPreset('23:30')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-mono bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-400 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">11:30 PM</button>
                <button type="button" onclick="setNightSleepPreset('00:00')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-mono bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-400 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">12:00 AM</button>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                <input type="text" name="note" id="night-sleep-note" value="<?= e($openSleepLog['note'] ?? '') ?>" placeholder="Optional note (e.g. phone away, 5 AM alarm set...)" class="flex-1 rounded-xl bg-zinc-100/70 dark:bg-[#202023] px-3 py-2 text-xs text-zinc-900 dark:text-white border-0 focus:outline-none">
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 shadow-xs cursor-pointer shrink-0">
                    Going to Sleep
                </button>
            </div>
        </form>

        <!-- Panel 2: Log Wake-up (Automatically brought to front after Going to Sleep is toggled) -->
        <form id="sleep-wakeup-form" action="actions.php?action=log_wakeup" method="POST" class="<?= $openSleepLog ? '' : 'hidden ' ?>space-y-3">
            <?= csrfField() ?>
            <input type="hidden" name="sleep_date" id="wakeup-sleep-date" value="<?= e($openSleepLog['sleep_date'] ?? $yesterday) ?>">
            <input type="hidden" name="redirect_to" value="index.php">

            <div class="flex flex-wrap items-center gap-2">
                <input type="time" name="wake_time" id="wakeup-sleep-time" required class="rounded-xl bg-zinc-100/70 dark:bg-[#202023] px-3 py-2 text-xs font-mono font-semibold text-zinc-900 dark:text-white border-0 focus:outline-none">
                <button type="button" onclick="setWakeupNow()" class="px-2.5 py-1.5 rounded-lg text-[11px] font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">Now</button>
                <button type="button" onclick="setWakeupPreset('05:00')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-mono bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-400 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">5:00 AM</button>
                <button type="button" onclick="setWakeupPreset('05:30')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-mono bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-400 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">5:30 AM</button>
                <button type="button" onclick="setWakeupPreset('06:00')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-mono bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-400 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">6:00 AM</button>
                <button type="button" onclick="setWakeupPreset('07:00')" class="px-2.5 py-1.5 rounded-lg text-[11px] font-mono bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-400 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">7:00 AM</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold bg-emerald-600 text-white hover:bg-emerald-700 shadow-xs cursor-pointer shrink-0 ml-auto">
                    Log Wake-up
                </button>
            </div>
        </form>
    </div>

    <!-- Resume Next Action Hero (Borderless Card) -->
    <?php if (!empty($userFeatures['projects']) && $primaryProject): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
            <!-- Project Chips -->
            <?php if (count($activeProjects) > 1): ?>
                <div class="flex items-center gap-1.5 overflow-x-auto pb-1 scrollbar-none">
                    <?php foreach ($activeProjects as $p): ?>
                        <?php $isSelected = ($p['id'] === $primaryProject['id']); ?>
                        <a href="index.php?project_id=<?= urlencode($p['id']) ?>" 
                           class="px-2.5 py-1 rounded-lg text-xs transition-all flex items-center gap-1.5 shrink-0 <?= $isSelected ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900 font-medium' : 'bg-zinc-100/70 dark:bg-zinc-800/40 hover:bg-zinc-100 dark:hover:bg-zinc-600 text-zinc-600 dark:text-zinc-400' ?>">
                            <span class="w-1.5 h-1.5 rounded-full <?= $isSelected ? 'bg-emerald-400' : 'bg-zinc-400' ?>"></span>
                            <span><?= e($p['name']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Main Next Action -->
            <div class="space-y-1.5">
                <div class="flex items-center justify-between text-xs text-zinc-400 dark:text-zinc-500 gap-2">
                    <span class="flex items-center gap-1.5 font-medium text-emerald-600 dark:text-emerald-400 flex-wrap">
                        <i data-lucide="arrow-right-circle" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Immediate next action &middot; <?= e($primaryProject['name']) ?></span>
                        <?php
                            $pScope = $primaryProject['project_scope'] ?? 'personal';
                            $scopeTag = $pScope === 'freelance' ? 'Freelance' : ($pScope === 'company' ? 'Company' : 'Own');
                            if (!empty($primaryProject['client_name'])) {
                                $scopeTag .= ' · ' . $primaryProject['client_name'];
                            }
                        ?>
                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-300"><?= e($scopeTag) ?></span>
                    </span>
                    <?php if (!empty($primaryProject['last_worked_on'])): ?>
                        <span class="font-mono text-[11px]">Last worked <?= formatRelativeTime($primaryProject['last_worked_on']) ?></span>
                    <?php endif; ?>
                </div>

                <?php 
                    $nextActionText = $primaryProject['resume_next_action'] 
                        ?: ($primaryProject['last_session_next_action'] 
                        ?: ($primaryProject['description'] ?: 'Open project and define your next milestone.'));
                ?>
                <p class="text-base sm:text-lg font-semibold text-zinc-900 dark:text-white leading-snug pt-0.5">
                    <?= e($nextActionText) ?>
                </p>

                <?php if (!empty($primaryProject['continuity_notes'])): ?>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400 pt-1 leading-relaxed">
                        <span class="font-medium text-zinc-700 dark:text-zinc-300">Context:</span> <?= e($primaryProject['continuity_notes']) ?>
                    </p>
                <?php endif; ?>
            </div>

            <!-- Footer Action Links -->
            <div class="flex items-center justify-between pt-2">
                <a href="project-detail.php?id=<?= urlencode($primaryProject['id']) ?>" class="inline-flex items-center gap-1 text-xs font-medium text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white transition">
                    <span>Project details</span>
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                </a>

                <button type="button" onclick="openLogSessionModal('<?= e($primaryProject['id']) ?>')" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-100 hover:bg-zinc-200/80 dark:bg-zinc-800 dark:hover:bg-zinc-700 text-zinc-800 dark:text-zinc-200 transition cursor-pointer">
                    <i data-lucide="history" class="w-3.5 h-3.5 text-zinc-500"></i>
                    <span>Log progress</span>
                </button>
            </div>
        </div>
    <?php endif; ?>

    <?php $showRightPanel = !empty($userFeatures['plan']) || !empty($userFeatures['habits']) || !empty($userFeatures['learning']) || !empty($userFeatures['readings']) || !empty($userFeatures['goals']) || !empty($userFeatures['ideas']) || !empty($userFeatures['ledger']); ?>
    <!-- Two-Column Grid: Today's Tasks & Focus Continuity -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 w-full">
        <!-- Left: Today's Tasks (Borderless Card) -->
        <div class="<?= $showRightPanel ? 'lg:col-span-7' : 'lg:col-span-12' ?> rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Today's Tasks</h2>
                    <span class="text-xs font-mono px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400 font-medium">
                        <?= count($todayTodos) ?>
                    </span>
                </div>
                <a href="todos.php" class="text-xs font-medium text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 transition">
                    View all &rarr;
                </a>
            </div>

            <!-- Seamless Quick Add Input (Borderless) -->
            <form action="actions.php?action=create_todo" method="POST" class="flex items-center gap-2">
                <?= csrfField() ?>
                <input type="hidden" name="target_date" value="<?= $today ?>">
                <div class="relative flex-1">
                    <input type="text" name="title" required placeholder="Add a task for today..." class="w-full pl-3.5 pr-3 py-2 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-zinc-900 dark:text-zinc-100 text-xs placeholder:text-zinc-400 focus:outline-none focus:bg-zinc-100 dark:focus:bg-[#202023] transition-colors border-0">
                </div>
                <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                    Add
                </button>
            </form>

            <!-- Borderless Task List -->
            <div class="space-y-0.5 divide-y divide-zinc-100/60 dark:divide-zinc-800/40">
                <?php if (empty($todayTodos)): ?>
                    <div class="text-center py-10 text-xs text-zinc-400">
                        No tasks scheduled for today. Type above to add one.
                    </div>
                <?php else: ?>
                    <?php foreach ($todayTodos as $todo): ?>
                        <div class="group py-2.5 px-2 rounded-xl hover:bg-zinc-50 dark:hover:bg-zinc-800/30 flex items-center justify-between gap-3 transition-colors">
                            <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                <form action="actions.php?action=toggle_todo" method="POST" class="inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($todo['id']) ?>">
                                    <input type="hidden" name="completed" value="<?= $todo['completed'] ? '0' : '1' ?>">
                                    <button type="submit" class="w-4 h-4 rounded-md flex items-center justify-center transition cursor-pointer active:scale-90 <?= $todo['completed'] ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900' : 'border border-zinc-300 dark:border-zinc-600 hover:border-zinc-500' ?>">
                                        <?php if ($todo['completed']): ?>
                                            <i data-lucide="check" class="w-2.5 h-2.5"></i>
                                        <?php endif; ?>
                                    </button>
                                </form>
                                <span class="text-xs truncate <?= $todo['completed'] ? 'line-through text-zinc-400 dark:text-zinc-500' : 'text-zinc-800 dark:text-zinc-200 font-medium' ?>">
                                    <?= e($todo['title']) ?>
                                </span>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <?php if ($todo['priority'] === 'high'): ?>
                                    <span class="text-[9px] font-mono font-semibold px-1.5 py-0.5 rounded-md bg-rose-500/10 text-rose-600 dark:text-rose-400">high</span>
                                <?php endif; ?>
                                <?php if (!empty($todo['project_name'])): ?>
                                    <span class="text-[11px] text-zinc-400 truncate max-w-[110px]">
                                        <?= e($todo['project_name']) ?>
                                    </span>
                                <?php endif; ?>
                                <form action="actions.php?action=delete_todo" method="POST" class="opacity-0 group-hover:opacity-100 transition inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($todo['id']) ?>">
                                    <button type="submit" class="p-1 rounded-md text-zinc-400 hover:text-rose-500 cursor-pointer">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($showRightPanel): ?>
        <!-- Right: Tomorrow's Agenda & Flow Shelf (Combined into 1 Borderless Card!) -->
        <div class="lg:col-span-5 rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-6">
            <?php if (!empty($userFeatures['plan'])): ?>
            <!-- Tomorrow's Plan Section -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Tomorrow's Plan</h2>
                        <span class="text-xs font-mono px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400 font-medium">
                            <?= count($tomorrowTodos) ?>
                        </span>
                    </div>
                    <a href="plan-tomorrow.php" class="text-xs font-medium text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 transition">
                        Plan &rarr;
                    </a>
                </div>

                <div class="space-y-1">
                    <?php if (empty($tomorrowTodos)): ?>
                        <div class="py-4 text-center text-xs text-zinc-400 space-y-2">
                            <p>Nothing planned yet for tomorrow.</p>
                            <a href="plan-tomorrow.php" class="inline-block px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 transition">
                                Prepare agenda
                            </a>
                        </div>
                    <?php else: ?>
                        <?php foreach (array_slice($tomorrowTodos, 0, 5) as $todo): ?>
                            <div class="py-1.5 px-2 rounded-lg flex items-center justify-between gap-2 text-xs">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-zinc-300 dark:bg-zinc-600"></span>
                                    <span class="text-zinc-700 dark:text-zinc-300 truncate"><?= e($todo['title']) ?></span>
                                </div>
                                <?php if (!empty($todo['project_name'])): ?>
                                    <span class="text-[10px] text-zinc-400 shrink-0 truncate max-w-[80px]"><?= e($todo['project_name']) ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($userFeatures['learning'])): ?>
            <!-- Active Learning / Roadmap Section -->
            <div class="<?= !empty($userFeatures['plan']) ? 'pt-4 border-t border-zinc-100 dark:border-zinc-800/60' : '' ?> space-y-2.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-zinc-900 dark:text-white flex items-center gap-1.5">
                        <i data-lucide="graduation-cap" class="w-3.5 h-3.5 text-zinc-500"></i>
                        <span>Learning Roadmap</span>
                    </h3>
                    <a href="learning.php" class="text-xs font-medium text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200">
                        View &rarr;
                    </a>
                </div>
                <?php if ($activeLearning): ?>
                    <?php
                        $alTotal = (int)($activeLearning['total_topics'] ?? 0);
                        $alDone = (int)($activeLearning['completed_topics'] ?? 0);
                    ?>
                    <div class="p-3 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="text-xs font-semibold text-zinc-900 dark:text-white truncate">
                                <a href="learning-detail.php?id=<?= urlencode($activeLearning['id']) ?>" class="hover:underline">
                                    <?= e($activeLearning['title']) ?>
                                </a>
                            </div>
                            <?php if ($alTotal > 0): ?>
                                <span class="text-[10px] font-mono text-zinc-400 shrink-0"><?= $alDone ?>/<?= $alTotal ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($activeLearning['current_topic_title'])): ?>
                            <div class="text-[11px] text-zinc-500 dark:text-zinc-400 truncate flex items-center gap-1">
                                <span class="text-emerald-600 dark:text-emerald-400 font-medium shrink-0">Step <?= $alDone + 1 ?>:</span>
                                <span class="truncate"><?= e($activeLearning['current_topic_title']) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <p class="text-xs text-zinc-400">No active roadmap. <a href="learning.php" class="underline">Explore</a></p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($userFeatures['readings'])): ?>
            <!-- Active Reading Section -->
            <div class="<?= (!empty($userFeatures['plan']) || !empty($userFeatures['learning'])) ? 'pt-4 border-t border-zinc-100 dark:border-zinc-800/60' : '' ?> space-y-2.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-zinc-900 dark:text-white flex items-center gap-1.5">
                        <i data-lucide="book-open" class="w-3.5 h-3.5 text-zinc-500"></i>
                        <span>Reading</span>
                    </h3>
                    <a href="readings.php" class="text-xs font-medium text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200">
                        View &rarr;
                    </a>
                </div>
                <?php if ($activeReading): ?>
                    <?php 
                        $currPage = (int)$activeReading['current_page'];
                        $totPages = (int)$activeReading['total_pages'];
                        $percentage = ($totPages > 0) ? min(100, (int)round(($currPage / $totPages) * 100)) : 0;
                    ?>
                    <div class="p-3 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-2">
                        <div class="flex items-start gap-2.5">
                            <div class="w-10 h-14 shrink-0 rounded-lg overflow-hidden shadow-2xs bg-zinc-200 dark:bg-zinc-800 flex items-center justify-center">
                                <?php if (!empty($activeReading['cover_url'])): ?>
                                    <img src="<?= e($activeReading['cover_url']) ?>" alt="<?= e($activeReading['title']) ?>" class="w-full h-full object-cover">
                                <?php else: ?>
                                    <div class="w-full h-full bg-gradient-to-br from-zinc-700 to-zinc-900 text-white flex items-center justify-center">
                                        <i data-lucide="book-open" class="w-3.5 h-3.5 opacity-60"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="flex-1 min-w-0 space-y-0.5">
                                <div class="text-xs font-semibold text-zinc-900 dark:text-white truncate">
                                    <a href="readings.php" class="hover:underline">
                                        <?= e($activeReading['title']) ?>
                                    </a>
                                </div>
                                <?php if (!empty($activeReading['author'])): ?>
                                    <div class="text-[11px] text-zinc-400 truncate">
                                        by <?= e($activeReading['author']) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="text-[10px] font-mono text-zinc-400 pt-0.5">
                                    p. <?= $currPage ?> / <?= $totPages > 0 ? $totPages : '?' ?> (<?= $percentage ?>%)
                                </div>
                            </div>
                        </div>
                        <div class="w-full bg-zinc-200 dark:bg-zinc-700 h-1 rounded-full overflow-hidden">
                            <div class="bg-zinc-700 dark:bg-zinc-200 h-1 rounded-full transition-all" style="width: <?= $percentage ?>%"></div>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="text-xs text-zinc-400">No active book. <a href="readings.php" class="underline">Add one</a></p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($userFeatures['goals'])): ?>
            <!-- Active Goals Section -->
            <div class="<?= (!empty($userFeatures['plan']) || !empty($userFeatures['learning']) || !empty($userFeatures['readings'])) ? 'pt-4 border-t border-zinc-100 dark:border-zinc-800/60' : '' ?> space-y-2.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-zinc-900 dark:text-white flex items-center gap-1.5">
                        <i data-lucide="target" class="w-3.5 h-3.5 text-zinc-500"></i>
                        <span>Goals</span>
                    </h3>
                    <a href="goals.php" class="text-xs font-medium text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200">
                        Manage &rarr;
                    </a>
                </div>
                <?php if (empty($activeGoals)): ?>
                    <p class="text-xs text-zinc-400">No active goals yet. <a href="goals.php" class="underline">Set one</a></p>
                <?php else: ?>
                    <div class="space-y-1.5">
                        <?php foreach ($activeGoals as $g): ?>
                            <?php
                                $hasMetric = $g['target_value'] !== null && $g['target_value'] !== '';
                                $metricText = '';
                                if ($hasMetric) {
                                    $c = rtrim(rtrim(number_format((float)($g['current_value'] ?? $g['start_value'] ?? 0), 2, '.', ''), '0'), '.');
                                    $t = rtrim(rtrim(number_format((float)$g['target_value'], 2, '.', ''), '0'), '.');
                                    $metricText = trim($c . ' / ' . $t . ' ' . ($g['unit'] ?? ''));
                                }
                            ?>
                            <a href="goals.php" class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-zinc-50 dark:bg-[#202023] hover:bg-zinc-100 dark:hover:bg-zinc-600 transition text-xs">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-semibold uppercase tracking-wider bg-zinc-200/70 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 shrink-0">
                                        <?= $g['horizon'] === 'long' ? 'Long' : 'Short' ?>
                                    </span>
                                    <span class="text-zinc-800 dark:text-zinc-200 font-medium truncate"><?= e($g['title']) ?></span>
                                </div>
                                <?php if ($metricText !== ''): ?>
                                    <span class="text-[11px] font-mono text-zinc-500 dark:text-zinc-400 shrink-0"><?= e($metricText) ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($userFeatures['ideas'])): ?>
            <!-- Quick Ideas Section -->
            <div class="<?= (!empty($userFeatures['plan']) || !empty($userFeatures['learning']) || !empty($userFeatures['readings']) || !empty($userFeatures['goals'])) ? 'pt-4 border-t border-zinc-100 dark:border-zinc-800/60' : '' ?> space-y-2.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-zinc-900 dark:text-white flex items-center gap-1.5">
                        <i data-lucide="lightbulb" class="w-3.5 h-3.5 text-zinc-500"></i>
                        <span>Ideas</span>
                    </h3>
                    <a href="ideas.php" class="text-xs font-medium text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200">
                        Scratchpad &rarr;
                    </a>
                </div>
                <form action="actions.php?action=create_idea" method="POST" class="flex items-center gap-1.5">
                    <?= csrfField() ?>
                    <input type="text" name="title" required placeholder="Jot a quick idea..." class="flex-1 min-w-0 px-3 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-zinc-900 dark:text-zinc-100 text-xs placeholder:text-zinc-400 focus:outline-none border-0">
                    <button type="submit" class="px-2.5 py-1.5 rounded-xl text-[11px] font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 transition cursor-pointer shrink-0">
                        Save
                    </button>
                </form>
                <?php if (!empty($topIdeas)): ?>
                    <div class="space-y-1">
                        <?php foreach ($topIdeas as $ideaItem): ?>
                            <a href="ideas.php" class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg hover:bg-zinc-50 dark:hover:bg-[#202023] transition text-xs">
                                <span class="text-zinc-700 dark:text-zinc-300 truncate"><?= e($ideaItem['title']) ?></span>
                                <span class="text-[10px] text-zinc-400 capitalize shrink-0"><?= e($ideaItem['stage']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($userFeatures['habits'])): ?>
            <!-- Daily Habits Check-In Section -->
            <div class="<?= (!empty($userFeatures['plan']) || !empty($userFeatures['learning']) || !empty($userFeatures['readings']) || !empty($userFeatures['goals']) || !empty($userFeatures['ideas'])) ? 'pt-4 border-t border-zinc-100 dark:border-zinc-800/60' : '' ?> space-y-2.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-zinc-900 dark:text-white flex items-center gap-1.5">
                        <i data-lucide="repeat" class="w-3.5 h-3.5 text-zinc-500"></i>
                        <span>Daily Habits</span>
                    </h3>
                    <a href="habits.php" class="text-xs font-medium text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200">
                        Track &rarr;
                    </a>
                </div>
                <?php if (empty($todayHabits)): ?>
                    <p class="text-xs text-zinc-400">No daily habits yet. <a href="habits.php" class="underline">Add 5 AM wakeup</a></p>
                <?php else: ?>
                    <div class="space-y-1.5">
                        <?php foreach (array_slice($todayHabits, 0, 5) as $hb): ?>
                            <?php
                                $hl = $todayHabitLogs[$hb['id']] ?? null;
                                $hst = $hl['status'] ?? '';
                                $hReason = $hl['miss_reason'] ?? '';
                            ?>
                            <div class="p-2.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-1">
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <div class="min-w-0 flex items-center gap-1.5">
                                        <?php if ($hst === 'done'): ?>
                                            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                                        <?php elseif ($hst === 'missed'): ?>
                                            <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span>
                                        <?php else: ?>
                                            <span class="w-2 h-2 rounded-full bg-zinc-300 dark:bg-zinc-600 shrink-0"></span>
                                        <?php endif; ?>
                                        <span class="font-medium text-zinc-800 dark:text-zinc-200 truncate <?= $hst === 'done' ? 'line-through text-zinc-400' : '' ?>"><?= e($hb['title']) ?></span>
                                        <?php if (!empty($hb['target_time'])): ?>
                                            <span class="text-[10px] font-mono text-zinc-400 shrink-0"><?= e($hb['target_time']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <?php if ($hst !== 'done'): ?>
                                            <form action="actions.php?action=log_habit" method="POST">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="habit_id" value="<?= e($hb['id']) ?>">
                                                <input type="hidden" name="log_date" value="<?= e($today) ?>">
                                                <input type="hidden" name="status" value="done">
                                                <input type="hidden" name="redirect_to" value="index.php">
                                                <button type="submit" class="px-2 py-0.5 rounded-md text-[10px] font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Done</button>
                                            </form>
                                        <?php endif; ?>
                                        <button type="button" onclick="openDashMissModal('<?= e($hb['id']) ?>', '<?= e($hb['title']) ?>', '<?= e($hReason) ?>')" class="px-2 py-0.5 rounded-md text-[10px] font-medium <?= $hst === 'missed' ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' : 'bg-white dark:bg-[#18181b] text-zinc-500 hover:text-rose-500' ?> cursor-pointer">
                                            <?= $hst === 'missed' ? 'Reason' : 'Missed' ?>
                                        </button>
                                    </div>
                                </div>
                                <?php if ($hst === 'missed' && $hReason !== ''): ?>
                                    <div class="text-[10px] text-rose-600 dark:text-rose-400 pl-3.5 truncate">
                                        Reason: <?= e($hReason) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($userFeatures['ledger'])): ?>
            <!-- Quick Personal Finance Snapshot -->
            <div class="<?= (!empty($userFeatures['plan']) || !empty($userFeatures['learning']) || !empty($userFeatures['readings']) || !empty($userFeatures['goals']) || !empty($userFeatures['ideas']) || !empty($userFeatures['habits'])) ? 'pt-4 border-t border-zinc-100 dark:border-zinc-800/60' : '' ?> space-y-2.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-zinc-900 dark:text-white flex items-center gap-1.5">
                        <i data-lucide="indian-rupee" class="w-3.5 h-3.5 text-zinc-500"></i>
                        <span>Finances (<?= e(date('M')) ?>)</span>
                    </h3>
                    <a href="ledger.php" class="text-xs font-medium text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200">
                        Open &rarr;
                    </a>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div class="p-2.5 rounded-xl bg-zinc-50 dark:bg-[#202023]">
                        <div class="text-[10px] font-mono text-zinc-400 uppercase">Income</div>
                        <div class="text-xs font-bold font-mono text-emerald-600 dark:text-emerald-400 truncate mt-0.5">&#8377;<?= number_format($dashFinance['income'], 0) ?></div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-zinc-50 dark:bg-[#202023]">
                        <div class="text-[10px] font-mono text-zinc-400 uppercase">Spent</div>
                        <div class="text-xs font-bold font-mono text-rose-600 dark:text-rose-400 truncate mt-0.5">&#8377;<?= number_format($dashFinance['expense'], 0) ?></div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-zinc-50 dark:bg-[#202023]">
                        <div class="text-[10px] font-mono text-zinc-400 uppercase">Net</div>
                        <div class="text-xs font-bold font-mono <?= $dashFinance['net'] < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-zinc-900 dark:text-white' ?> truncate mt-0.5"><?= $dashFinance['net'] < 0 ? '-' : '' ?>&#8377;<?= number_format(abs($dashFinance['net']), 0) ?></div>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" onclick="openDashFinanceModal('expense')" class="py-1.5 px-2.5 rounded-xl text-[11px] font-medium bg-zinc-800 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-700 dark:hover:bg-zinc-300 transition flex items-center justify-center gap-1 cursor-pointer">
                        <i data-lucide="minus-circle" class="w-3 h-3 text-rose-400 dark:text-rose-600"></i>
                        <span>Expense</span>
                    </button>
                    <button type="button" onclick="openDashFinanceModal('income')" class="py-1.5 px-2.5 rounded-xl text-[11px] font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-800 dark:text-zinc-200 hover:bg-zinc-200 dark:hover:bg-zinc-800 transition flex items-center justify-center gap-1 cursor-pointer">
                        <i data-lucide="plus-circle" class="w-3 h-3 text-emerald-500"></i>
                        <span>Income</span>
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($userFeatures['habits'])): ?>
<!-- Dashboard Missed Habit Reason Modal -->
<div id="dash-miss-habit-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) document.getElementById('dash-miss-habit-modal').classList.add('hidden')">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <div>
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Why was this missed today?</h3>
                <p id="dash-miss-label" class="text-[11px] text-zinc-400 mt-0.5"></p>
            </div>
            <button type="button" onclick="document.getElementById('dash-miss-habit-modal').classList.add('hidden')" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form action="actions.php?action=log_habit" method="POST" class="space-y-3">
            <?= csrfField() ?>
            <input type="hidden" name="habit_id" id="dash-miss-id">
            <input type="hidden" name="log_date" value="<?= e($today) ?>">
            <input type="hidden" name="status" value="missed">
            <input type="hidden" name="redirect_to" value="index.php">
            <textarea name="miss_reason" id="dash-miss-reason" rows="3" required placeholder="Add reason (e.g. slept late, alarm didn't ring...)" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('dash-miss-habit-modal').classList.add('hidden')" class="px-3 py-1.5 rounded-xl text-xs text-zinc-500 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-1.5 rounded-xl text-xs font-medium bg-rose-600 text-white hover:bg-rose-700 cursor-pointer">Save reason</button>
            </div>
        </form>
    </div>
</div>
<script>
function openDashMissModal(id, title, reason) {
    document.getElementById('dash-miss-id').value = id;
    document.getElementById('dash-miss-label').textContent = title;
    document.getElementById('dash-miss-reason').value = reason || '';
    document.getElementById('dash-miss-habit-modal').classList.remove('hidden');
}
</script>
<?php endif; ?>

<?php if (!empty($userFeatures['ledger'])): ?>
<!-- Dashboard Quick Expense / Income Modal -->
<div id="dash-finance-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) document.getElementById('dash-finance-modal').classList.add('hidden')">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="dash-fin-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">Quick Expense</h3>
            <button type="button" onclick="document.getElementById('dash-finance-modal').classList.add('hidden')" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form action="actions.php?action=create_ledger_entry" method="POST" class="space-y-3">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="index.php">
            <input type="hidden" name="type" id="dash-fin-type" value="expense">
            <input type="hidden" name="status" value="paid">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-medium text-zinc-500 mb-1">Amount (INR)</label>
                    <input type="number" step="0.01" min="0" name="amount_inr" id="dash-fin-amount" required placeholder="0.00" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-sm font-mono font-semibold text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-zinc-500 mb-1">Date</label>
                    <input type="date" name="entry_date" value="<?= e($today) ?>" required class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>
            <div>
                <label class="block text-[11px] font-medium text-zinc-500 mb-1">Title</label>
                <input type="text" name="title" required placeholder="e.g. Lunch, Petrol, Client payout..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-medium text-zinc-500 mb-1">Category</label>
                    <input type="text" name="category" id="dash-fin-category" required placeholder="Food & Dining" list="dash-fin-cat-list" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                    <datalist id="dash-fin-cat-list">
                        <option value="Food & Dining">
                        <option value="Groceries">
                        <option value="Fuel & Transport">
                        <option value="Bills & Recharges">
                        <option value="Subscriptions">
                        <option value="Shopping">
                        <option value="Health">
                        <option value="Salary / Stipend">
                        <option value="Freelance Milestone">
                        <option value="Misc Expense">
                    </datalist>
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-zinc-500 mb-1">Method</label>
                    <select name="payment_method" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="upi">UPI</option>
                        <option value="bank">Bank Transfer</option>
                        <option value="cash">Cash</option>
                        <option value="card">Card</option>
                    </select>
                </div>
            </div>
            <?php if (!empty($dashFinance['accounts'])): ?>
            <div>
                <label class="block text-[11px] font-medium text-zinc-500 mb-1">Account / Wallet</label>
                <select name="account_id" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                    <option value="">None / Unassigned</option>
                    <?php foreach ($dashFinance['accounts'] as $dfa): ?>
                        <option value="<?= e($dfa['id']) ?>" <?= $dfa['id'] === $dashFinance['default_account_id'] ? 'selected' : '' ?>><?= e($dfa['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('dash-finance-modal').classList.add('hidden')" class="px-3 py-1.5 rounded-xl text-xs text-zinc-500 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-1.5 rounded-xl text-xs font-medium bg-zinc-800 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save</button>
            </div>
        </form>
    </div>
</div>
<script>
function openDashFinanceModal(type) {
    document.getElementById('dash-fin-type').value = type;
    document.getElementById('dash-fin-modal-title').textContent = (type === 'income') ? 'Quick Income' : 'Quick Expense';
    document.getElementById('dash-fin-category').value = (type === 'income') ? 'Freelance Milestone' : 'Food & Dining';
    document.getElementById('dash-finance-modal').classList.remove('hidden');
    setTimeout(() => document.getElementById('dash-fin-amount').focus(), 50);
    if (window.lucide) lucide.createIcons();
}
</script>
<?php endif; ?>

<script>
const DOTO_SLEEP_LOGS = <?= json_encode($sleepLogsByDate, JSON_UNESCAPED_UNICODE) ?>;
const DOTO_HAS_OPEN_SLEEP = <?= $openSleepLog ? 'true' : 'false' ?>;

function getLocalNightDateAndTime() {
    const d = new Date();
    const hr = d.getHours();
    const min = d.getMinutes();
    const logical = new Date(d);
    if (hr < 5) {
        logical.setDate(logical.getDate() - 1);
    }
    const y = logical.getFullYear();
    const m = String(logical.getMonth() + 1).padStart(2, '0');
    const day = String(logical.getDate()).padStart(2, '0');
    const hhmm = String(hr).padStart(2, '0') + ':' + String(min).padStart(2, '0');
    return { sleepDate: `${y}-${m}-${day}`, hhmm, hour: hr };
}

function setNightSleepNow() {
    const info = getLocalNightDateAndTime();
    const tEl = document.getElementById('night-sleep-time');
    const dEl = document.getElementById('night-sleep-date');
    if (tEl) tEl.value = info.hhmm;
    if (dEl) dEl.value = info.sleepDate;
}

function setNightSleepPreset(hhmm) {
    const tEl = document.getElementById('night-sleep-time');
    if (tEl) tEl.value = hhmm;
}

function setWakeupNow() {
    const info = getLocalNightDateAndTime();
    const wEl = document.getElementById('wakeup-sleep-time');
    if (wEl) wEl.value = info.hhmm;
}

function setWakeupPreset(hhmm) {
    const wEl = document.getElementById('wakeup-sleep-time');
    if (wEl) wEl.value = hhmm;
}

function switchSleepCardToBedtime() {
    const bedForm = document.getElementById('sleep-bedtime-form');
    const wakeForm = document.getElementById('sleep-wakeup-form');
    const heading = document.getElementById('night-sleep-heading');
    if (bedForm) bedForm.classList.remove('hidden');
    if (wakeForm) wakeForm.classList.add('hidden');
    if (heading) heading.textContent = 'Update bedtime';
}

function openNightSleepCard(autoOnly = false) {
    const card = document.getElementById('night-sleep-card');
    if (!card) return;
    const info = getLocalNightDateAndTime();

    if (DOTO_HAS_OPEN_SLEEP) {
        setWakeupNow();
        card.classList.remove('hidden');
        return;
    }

    const existing = DOTO_SLEEP_LOGS[info.sleepDate] || null;
    if (autoOnly && (info.hour < 20 && info.hour >= 5)) {
        return;
    }
    if (autoOnly && existing) {
        return;
    }

    document.getElementById('night-sleep-date').value = info.sleepDate;
    document.getElementById('night-sleep-time').value = existing ? existing.bedtime : info.hhmm;
    const noteEl = document.getElementById('night-sleep-note');
    if (noteEl && existing && existing.note) {
        noteEl.value = existing.note;
    }
    const heading = document.getElementById('night-sleep-heading');
    if (heading) {
        heading.textContent = existing ? 'Tonight\'s sleep (' + existing.bedtime + ')' : 'Going to sleep?';
    }
    card.classList.remove('hidden');
}

document.addEventListener('DOMContentLoaded', () => {
    openNightSleepCard(true);
});
</script>

<?php require_once __DIR__ . '/includes/layout-end.php'; ?>
