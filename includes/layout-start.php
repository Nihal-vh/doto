<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

$user = requireAuth();
$userFeatures = getUserFeatures($user);
$activeNav = $activeNav ?? 'dashboard';

// Fetch quick counts for badges
$todayTodosCount = 0;
$overdueTodosCount = 0;
try {
    $db = Database::getInstance();
    $today = getTodayDate();
    
    $stmt = $db->prepare('SELECT COUNT(*) FROM todos WHERE user_id = ? AND target_date = ? AND completed = 0');
    $stmt->execute([$user['id'], $today]);
    $todayTodosCount = (int)$stmt->fetchColumn();

    $stmt = $db->prepare('SELECT COUNT(*) FROM todos WHERE user_id = ? AND target_date < ? AND completed = 0');
    $stmt->execute([$user['id'], $today]);
    $overdueTodosCount = (int)$stmt->fetchColumn();

    $notificationsData = getPendingNotifications($user['id'], $userFeatures);
    $notifCount = (int)($notificationsData['count'] ?? 0);
} catch (PDOException $e) {
    // Silently fall back
    $notificationsData = ['count' => 0, 'items' => []];
    $notifCount = 0;
}

$flash = getFlash();

$allNavItems = [
    [
        'id' => 'dashboard',
        'feature' => null,
        'label' => 'Focus Dashboard',
        'icon' => 'layout-dashboard',
        'url' => 'index.php',
        'badge' => null
    ],
    [
        'id' => 'todos',
        'feature' => null,
        'label' => 'Daily Tasks',
        'icon' => 'check-square',
        'url' => 'todos.php',
        'badge' => $todayTodosCount > 0 ? (string)$todayTodosCount : null,
        'badgeColor' => 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 font-mono'
    ],
    [
        'id' => 'plan',
        'feature' => 'plan',
        'label' => 'Plan Tomorrow',
        'icon' => 'calendar-plus',
        'url' => 'plan-tomorrow.php',
        'badge' => null
    ],
    [
        'id' => 'projects',
        'feature' => 'projects',
        'label' => 'Projects',
        'icon' => 'folder-kanban',
        'url' => 'projects.php',
        'badge' => null
    ],
    [
        'id' => 'habits',
        'feature' => 'habits',
        'label' => 'Daily Habits',
        'icon' => 'repeat',
        'url' => 'habits.php',
        'badge' => null
    ],
    [
        'id' => 'goals',
        'feature' => 'goals',
        'label' => 'Goals',
        'icon' => 'target',
        'url' => 'goals.php',
        'badge' => null
    ],
    [
        'id' => 'ideas',
        'feature' => 'ideas',
        'label' => 'Ideas',
        'icon' => 'lightbulb',
        'url' => 'ideas.php',
        'badge' => null
    ],
    [
        'id' => 'learning',
        'feature' => 'learning',
        'label' => 'Learning Roadmaps',
        'icon' => 'graduation-cap',
        'url' => 'learning.php',
        'badge' => null
    ],
    [
        'id' => 'readings',
        'feature' => 'readings',
        'label' => 'Readings',
        'icon' => 'book-open',
        'url' => 'readings.php',
        'badge' => null
    ],
    [
        'id' => 'analytics',
        'feature' => 'analytics',
        'label' => 'Analytics',
        'icon' => 'bar-chart-3',
        'url' => 'analytics.php',
        'badge' => null
    ],
    [
        'id' => 'contacts',
        'feature' => 'contacts',
        'label' => 'Contacts',
        'icon' => 'users',
        'url' => 'contacts.php',
        'badge' => null
    ],
    [
        'id' => 'ledger',
        'feature' => 'ledger',
        'label' => 'Ledger (INR)',
        'icon' => 'indian-rupee',
        'url' => 'ledger.php',
        'badge' => null
    ],
    [
        'id' => 'vault',
        'feature' => 'vault',
        'label' => 'Vault & Snippets',
        'icon' => 'terminal',
        'url' => 'vault.php',
        'badge' => null
    ],
    [
        'id' => 'journal',
        'feature' => 'journal',
        'label' => 'Daily Journal',
        'icon' => 'notebook-pen',
        'url' => 'journal.php',
        'badge' => null
    ],
    [
        'id' => 'academics',
        'feature' => 'academics',
        'label' => 'Academics (BCA)',
        'icon' => 'book-marked',
        'url' => 'academics.php',
        'badge' => null
    ],
    [
        'id' => 'maintenance',
        'feature' => 'maintenance',
        'label' => 'Maintenance',
        'icon' => 'wrench',
        'url' => 'maintenance.php',
        'badge' => null
    ],
];

$navItems = array_values(array_filter($allNavItems, function ($item) use ($userFeatures) {
    return $item['feature'] === null || !empty($userFeatures[$item['feature']]);
}));
?>
<?php require_once __DIR__ . '/header.php'; ?>

<div class="flex h-screen overflow-hidden">
    <!-- Desktop Collapsible Micro-Rail Sidebar (SimpleCRM style: w-11 collapsed -> hover:w-48) -->
    <aside id="app-micro-rail-placeholder" class="hidden md:block w-11 shrink-0 h-screen sticky top-0 z-40">
        <div id="app-micro-rail" class="fixed top-0 left-0 bottom-0 w-11 hover:w-48 bg-white/95 dark:bg-[#141416]/95 backdrop-blur-md border-r border-zinc-200/80 dark:border-zinc-800/80 flex flex-col justify-between items-start py-2.5 px-1 z-40 shadow-xs hover:shadow-xl transition-all duration-200 group/rail overflow-hidden select-none">
            
            <!-- Top: Brand Favicon & Title -->
            <div class="w-full flex items-center gap-2 px-1 mb-2.5 shrink-0">
                <a href="index.php" class="flex items-center gap-2 shrink-0" title="DOTO Continuity OS">
                    <div class="w-6 h-6 rounded-lg bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-950 flex items-center justify-center shadow-xs shrink-0 p-1">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M5.5 14.5V6.8C5.5 6.08203 6.08203 5.5 6.8 5.5H11.5C15.6421 5.5 19 8.85786 19 13C19 17.1421 15.6421 20.5 11.5 20.5H9.6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9.4 13L11.2 14.8L15 10.8" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>
                            <circle cx="5.5" cy="19.5" r="1.75" fill="#10b981"/>
                        </svg>
                    </div>
                    <div class="flex flex-col opacity-0 group-hover/rail:opacity-100 transition-opacity duration-150 whitespace-nowrap overflow-hidden">
                        <span class="text-xs font-bold text-zinc-900 dark:text-white leading-none">DOTO</span>
                        <span class="text-[9px] font-mono text-zinc-400 mt-0.5">Continuity OS</span>
                    </div>
                </a>
            </div>

            <!-- Middle: Vertical Navigation Rail -->
            <nav class="flex-1 w-full space-y-0.5 overflow-y-auto scrollbar-none py-1">
                <?php foreach ($navItems as $item): ?>
                    <?php $isActive = ($activeNav === $item['id']); ?>
                    <a href="<?= e($item['url']) ?>" 
                       class="flex items-center gap-2 px-1.5 py-1.5 rounded-lg text-xs font-medium transition-all relative group/item <?= $isActive ? 'bg-zinc-700 text-white dark:bg-zinc-100 dark:text-zinc-900 shadow-2xs' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100/80 dark:hover:bg-zinc-800/60' ?>" 
                       title="<?= e($item['label']) ?>">
                        <div class="w-5 h-5 flex items-center justify-center shrink-0">
                            <i data-lucide="<?= e($item['icon']) ?>" class="w-3.5 h-3.5 <?= $isActive ? 'stroke-[2.2]' : 'stroke-[1.8]' ?>"></i>
                        </div>
                        <div class="flex-1 flex items-center justify-between opacity-0 group-hover/rail:opacity-100 transition-opacity duration-150 whitespace-nowrap">
                            <span class="text-[11px]"><?= e($item['label']) ?></span>
                            <?php if ($item['badge']): ?>
                                <span class="text-[9px] font-mono font-bold px-1.5 py-0.2 rounded <?= $isActive ? 'bg-white/20 text-white dark:bg-black/20 dark:text-zinc-900' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300' ?>">
                                    <?= e($item['badge']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Bottom: Offline Status, Install App, Reminders, Quick Task, Theme & Profile -->
            <div class="w-full pt-2 border-t border-zinc-200/80 dark:border-zinc-800/80 space-y-0.5 shrink-0">
                <!-- Sync / Offline Indicator -->
                <div class="w-full flex items-center gap-2 px-1.5 py-1 rounded-lg text-[10px] text-zinc-400 select-none" title="Offline Sync Status">
                    <div class="w-5 h-5 flex items-center justify-center shrink-0">
                        <span id="desktop-offline-dot" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    </div>
                    <span id="desktop-offline-label" class="opacity-0 group-hover/rail:opacity-100 transition-opacity duration-150 whitespace-nowrap font-mono truncate">Synced · Ready offline</span>
                </div>

                <!-- Install PWA App (shown when browser supports install) -->
                <button type="button" onclick="installDotoApp()" class="pwa-install-btn hidden w-full flex items-center gap-2 px-1.5 py-1.5 rounded-lg text-xs font-medium text-emerald-600 dark:text-emerald-400 hover:bg-emerald-50/70 dark:hover:bg-emerald-950/30 transition-colors cursor-pointer" title="Install DOTO App">
                    <div class="w-5 h-5 flex items-center justify-center shrink-0">
                        <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    </div>
                    <span class="text-[11px] opacity-0 group-hover/rail:opacity-100 transition-opacity duration-150 whitespace-nowrap">Install App</span>
                </button>

                <!-- Notifications & Reminders Button -->
                <button type="button" onclick="openNotificationsDrawer()" class="w-full flex items-center gap-2 px-1.5 py-1.5 rounded-lg text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100/80 dark:hover:bg-zinc-800/60 transition-colors cursor-pointer relative" title="Reminders & Alerts">
                    <div class="w-5 h-5 flex items-center justify-center shrink-0 relative">
                        <i data-lucide="bell" class="w-3.5 h-3.5"></i>
                        <span id="desktop-bell-dot" class="<?= $notifCount > 0 ? '' : 'hidden ' ?>absolute 0.5 top-0.5 right-0.5 w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                    </div>
                    <div class="flex-1 flex items-center justify-between opacity-0 group-hover/rail:opacity-100 transition-opacity duration-150 whitespace-nowrap">
                        <span class="text-[11px]">Reminders</span>
                        <span id="desktop-bell-count" class="<?= $notifCount > 0 ? '' : 'hidden ' ?>text-[9px] font-mono font-bold px-1.5 py-0.2 rounded-full bg-rose-500 text-white">
                            <?= $notifCount ?>
                        </span>
                    </div>
                </button>

                <!-- Add Task -->
                <button type="button" onclick="openQuickTodoModal()" class="w-full flex items-center gap-2 px-1.5 py-1.5 rounded-lg text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100/80 dark:hover:bg-zinc-800/60 transition-colors cursor-pointer" title="Add task">
                    <div class="w-5 h-5 flex items-center justify-center shrink-0">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    </div>
                    <span class="text-[11px] opacity-0 group-hover/rail:opacity-100 transition-opacity duration-150 whitespace-nowrap">Add task</span>
                </button>

                <!-- Theme Switcher -->
                <button type="button" onclick="toggleTheme()" class="w-full flex items-center gap-2 px-1.5 py-1.5 rounded-lg text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100/80 dark:hover:bg-zinc-800/60 transition-colors cursor-pointer" title="Toggle theme">
                    <div class="w-5 h-5 flex items-center justify-center shrink-0">
                        <i data-lucide="sun" class="w-3.5 h-3.5 hidden dark:block"></i>
                        <i data-lucide="moon" class="w-3.5 h-3.5 block dark:hidden"></i>
                    </div>
                    <span class="text-[11px] opacity-0 group-hover/rail:opacity-100 transition-opacity duration-150 whitespace-nowrap">Toggle theme</span>
                </button>

                <!-- User Profile & Settings -->
                <a href="profile.php" class="w-full flex items-center gap-2 px-1.5 py-1.5 rounded-lg text-xs font-medium transition-colors <?= $activeNav === 'profile' ? 'bg-zinc-700 text-white dark:bg-zinc-100 dark:text-zinc-900 shadow-2xs' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100/80 dark:hover:bg-zinc-800/60' ?>" title="Profile &amp; Settings (<?= e($user['name']) ?>)">
                    <div class="w-5 h-5 flex items-center justify-center shrink-0">
                        <div class="w-4 h-4 rounded <?= $activeNav === 'profile' ? 'bg-white/20 text-white dark:bg-black/20 dark:text-zinc-900' : 'bg-zinc-200 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-200' ?> flex items-center justify-center text-[9px] font-bold font-mono">
                            <?= strtoupper(substr($user['name'], 0, 1)) ?>
                        </div>
                    </div>
                    <div class="flex flex-col opacity-0 group-hover/rail:opacity-100 transition-opacity duration-150 whitespace-nowrap overflow-hidden">
                        <span class="text-[11px] font-medium truncate"><?= e($user['name']) ?></span>
                        <span class="text-[9px] opacity-60">Profile &amp; Settings</span>
                    </div>
                </a>
            </div>
        </div>
    </aside>

    <!-- Main Content Canvas (Header Removed, Full Screen Width) -->
    <div class="flex-1 flex flex-col min-w-0 min-h-screen overflow-hidden">
        
        <!-- Mobile Native App Top Header (visible on < md) -->
        <header class="md:hidden sticky top-0 z-30 safe-top bg-white/85 dark:bg-[#141416]/85 backdrop-blur-xl border-b border-zinc-200/70 dark:border-zinc-800/70 shrink-0">
            <div class="flex items-center justify-between px-4 py-2.5">
                <div class="flex items-center gap-2.5 min-w-0">
                    <a href="index.php" class="w-7 h-7 rounded-xl bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-950 flex items-center justify-center shadow-xs shrink-0 p-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M5.5 14.5V6.8C5.5 6.08203 6.08203 5.5 6.8 5.5H11.5C15.6421 5.5 19 8.85786 19 13C19 17.1421 15.6421 20.5 11.5 20.5H9.6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9.4 13L11.2 14.8L15 10.8" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>
                            <circle cx="5.5" cy="19.5" r="1.75" fill="#10b981"/>
                        </svg>
                    </a>
                    <span class="font-semibold text-sm tracking-tight text-zinc-900 dark:text-white truncate"><?= e($pageTitle ?? 'DOTO') ?></span>
                    <span id="pwa-status-pill" class="hidden"></span>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <button type="button" onclick="openNotificationsDrawer()" class="w-8 h-8 rounded-full text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-600 flex items-center justify-center cursor-pointer relative active:scale-95 transition" title="Reminders & Alerts">
                        <i data-lucide="bell" class="w-4 h-4"></i>
                        <span id="mobile-bell-dot" class="<?= $notifCount > 0 ? '' : 'hidden ' ?>absolute top-1.5 right-1.5 w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span>
                    </button>
                    <button type="button" onclick="openQuickTodoModal()" class="w-8 h-8 rounded-full bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 flex items-center justify-center shadow-xs cursor-pointer active:scale-90 transition" title="Quick add task">
                        <i data-lucide="plus" class="w-4 h-4"></i>
                    </button>
                </div>
            </div>
        </header>

        <!-- Main Full-Width Content Container -->
        <main class="flex-1 overflow-y-auto w-full min-w-0 px-4 sm:px-6 lg:px-8 py-4 sm:py-5 pb-28 md:pb-8">
