<?php
declare(strict_types=1);
$userFeatures = $userFeatures ?? getUserFeatures($user ?? null);
$isMoreActive = in_array($activeNav ?? '', ['habits', 'goals', 'ideas', 'learning', 'plan', 'analytics', 'contacts', 'ledger', 'vault', 'journal', 'academics', 'maintenance', 'backups', 'profile'], true);
?>
        </main>
    </div>
</div>

<!-- Native-Style Mobile Bottom Tab Bar (visible only on md:hidden) -->
<nav class="md:hidden fixed bottom-0 inset-x-0 bg-white/90 dark:bg-[#141416]/90 backdrop-blur-xl border-t border-zinc-200/70 dark:border-zinc-800/70 px-2 pt-1.5 pb-1.5 safe-bottom flex items-center justify-around z-40 select-none">
    <a href="index.php" class="flex flex-col items-center justify-center gap-0.5 py-1 px-3 rounded-xl transition active:scale-95 <?= ($activeNav ?? '') === 'dashboard' ? 'text-zinc-900 dark:text-white font-semibold' : 'text-zinc-400 dark:text-zinc-500' ?>">
        <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
        <span class="text-[10px]">Today</span>
    </a>
    <a href="todos.php" class="flex flex-col items-center justify-center gap-0.5 py-1 px-3 rounded-xl relative transition active:scale-95 <?= ($activeNav ?? '') === 'todos' ? 'text-zinc-900 dark:text-white font-semibold' : 'text-zinc-400 dark:text-zinc-500' ?>">
        <i data-lucide="check-square" class="w-5 h-5"></i>
        <span class="text-[10px]">Tasks</span>
        <?php if (!empty($todayTodosCount)): ?>
            <span class="absolute top-1 right-2.5 w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
        <?php endif; ?>
    </a>
    <?php if (!empty($userFeatures['projects'])): ?>
        <a href="projects.php" class="flex flex-col items-center justify-center gap-0.5 py-1 px-3 rounded-xl transition active:scale-95 <?= ($activeNav ?? '') === 'projects' ? 'text-zinc-900 dark:text-white font-semibold' : 'text-zinc-400 dark:text-zinc-500' ?>">
            <i data-lucide="folder-kanban" class="w-5 h-5"></i>
            <span class="text-[10px]">Projects</span>
        </a>
    <?php endif; ?>
    <?php if (!empty($userFeatures['readings'])): ?>
        <a href="readings.php" class="flex flex-col items-center justify-center gap-0.5 py-1 px-3 rounded-xl transition active:scale-95 <?= ($activeNav ?? '') === 'readings' ? 'text-zinc-900 dark:text-white font-semibold' : 'text-zinc-400 dark:text-zinc-500' ?>">
            <i data-lucide="book-open" class="w-5 h-5"></i>
            <span class="text-[10px]">Books</span>
        </a>
    <?php endif; ?>
    <button type="button" onclick="openMobileMoreSheet()" class="flex flex-col items-center justify-center gap-0.5 py-1 px-3 rounded-xl transition active:scale-95 cursor-pointer <?= $isMoreActive ? 'text-zinc-900 dark:text-white font-semibold' : 'text-zinc-400 dark:text-zinc-500' ?>">
        <i data-lucide="layout-grid" class="w-5 h-5"></i>
        <span class="text-[10px]">More</span>
    </button>
</nav>

<!-- Mobile "More" Bottom Sheet Menu -->
<div id="mobile-more-sheet-backdrop" class="hidden fixed inset-0 z-50 bg-zinc-950/40 backdrop-blur-xs flex items-end justify-center md:hidden" onclick="if (event.target === this) closeMobileMoreSheet()">
    <div class="w-full max-w-lg rounded-t-3xl bg-white dark:bg-[#18181b] shadow-2xl p-5 pb-8 safe-bottom space-y-4 mobile-sheet">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto"></div>

        <!-- User & Offline Sync Status (links to Profile & Settings) -->
        <div class="flex items-center justify-between px-1">
            <a href="profile.php" class="flex items-center gap-2.5 flex-1 min-w-0">
                <div class="w-9 h-9 rounded-full bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 flex items-center justify-center font-bold text-xs font-mono shrink-0">
                    <?= !empty($user['name']) ? strtoupper(substr($user['name'], 0, 1)) : 'D' ?>
                </div>
                <div class="min-w-0">
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white truncate"><?= e($user['name'] ?? 'Developer') ?></div>
                    <div id="more-offline-text" class="text-[11px] text-zinc-400 font-mono truncate">Profile &amp; Settings</div>
                </div>
            </a>
            <button type="button" onclick="closeMobileMoreSheet()" class="w-8 h-8 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-500 flex items-center justify-center cursor-pointer shrink-0">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <!-- Navigation Shortcuts Grid -->
        <div class="grid grid-cols-2 gap-2.5">
            <?php if (!empty($userFeatures['habits'])): ?>
                <a href="habits.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="repeat" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Daily Habits</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['goals'])): ?>
                <a href="goals.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="target" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Goals</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['ideas'])): ?>
                <a href="ideas.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="lightbulb" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Ideas</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['learning'])): ?>
                <a href="learning.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="graduation-cap" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Roadmaps</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['plan'])): ?>
                <a href="plan-tomorrow.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="calendar-plus" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Plan Tomorrow</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['analytics'])): ?>
                <a href="analytics.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="bar-chart-3" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Analytics</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['contacts'])): ?>
                <a href="contacts.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="users" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Contacts</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['ledger'])): ?>
                <a href="ledger.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="indian-rupee" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Finances</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['vault'])): ?>
                <a href="vault.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="terminal" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Vault</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['journal'])): ?>
                <a href="journal.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="notebook-pen" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Daily Journal</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['academics'])): ?>
                <a href="academics.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="book-marked" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Academics</div>
                </a>
            <?php endif; ?>
            <?php if (!empty($userFeatures['maintenance'])): ?>
                <a href="maintenance.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                        <i data-lucide="wrench" class="w-4 h-4"></i>
                    </div>
                    <div class="text-xs font-semibold text-zinc-900 dark:text-white">Maintenance</div>
                </a>
            <?php endif; ?>
            <button type="button" onclick="closeMobileMoreSheet(); openNotificationsDrawer();" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition text-left cursor-pointer">
                <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                    <i data-lucide="bell" class="w-4 h-4"></i>
                </div>
                <div class="text-xs font-semibold text-zinc-900 dark:text-white">Reminders</div>
            </button>
            <a href="backups.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                    <i data-lucide="hard-drive" class="w-4 h-4"></i>
                </div>
                <div class="text-xs font-semibold text-zinc-900 dark:text-white">Cloud Backups</div>
            </a>
            <a href="profile.php" class="flex items-center gap-2.5 p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] active:scale-[0.98] transition">
                <div class="w-8 h-8 rounded-xl bg-white dark:bg-[#18181b] shadow-2xs flex items-center justify-center text-zinc-700 dark:text-zinc-200">
                    <i data-lucide="settings" class="w-4 h-4"></i>
                </div>
                <div class="text-xs font-semibold text-zinc-900 dark:text-white">Profile &amp; Modules</div>
            </a>
        </div>

        <!-- Install / Theme / Sign out -->
        <div class="space-y-2 pt-1">
            <button type="button" id="android-server-settings-btn" onclick="closeMobileMoreSheet(); if (window.DotoAndroid) window.DotoAndroid.openSettings();" class="hidden w-full flex items-center justify-between p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] text-zinc-800 dark:text-zinc-200 text-xs font-semibold cursor-pointer active:scale-[0.99] transition">
                <span class="flex items-center gap-2">
                    <i data-lucide="server" class="w-4 h-4"></i>
                    <span>Server &amp; Mobile Notifications</span>
                </span>
                <i data-lucide="chevron-right" class="w-4 h-4 text-zinc-400"></i>
            </button>

            <a href="download-apk?v=2.2.0" download="doto-v2.2.0.apk" id="android-apk-download-btn" class="w-full flex items-center justify-between p-3.5 rounded-2xl bg-zinc-50 dark:bg-[#202023] text-zinc-800 dark:text-zinc-200 text-xs font-semibold active:scale-[0.99] transition">
                <span class="flex items-center gap-2">
                    <i data-lucide="smartphone" class="w-4 h-4"></i>
                    <span>Download Android App (.apk · v2.2.0)</span>
                </span>
                <i data-lucide="download" class="w-4 h-4 text-zinc-400"></i>
            </a>

            <button type="button" onclick="closeMobileMoreSheet(); installDotoApp();" class="pwa-install-btn hidden w-full flex items-center justify-between p-3.5 rounded-2xl bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 text-xs font-semibold cursor-pointer active:scale-[0.99] transition">
                <span class="flex items-center gap-2">
                    <i data-lucide="smartphone" class="w-4 h-4"></i>
                    <span>Install DOTO Mobile App</span>
                </span>
                <i data-lucide="download" class="w-4 h-4"></i>
            </button>

            <div class="grid grid-cols-2 gap-2.5">
                <button type="button" onclick="toggleTheme()" class="flex items-center justify-center gap-2 p-3 rounded-2xl bg-zinc-100 dark:bg-[#202023] text-xs font-medium text-zinc-800 dark:text-zinc-200 cursor-pointer active:scale-[0.98] transition">
                    <i data-lucide="sun" class="w-4 h-4 hidden dark:block"></i>
                    <i data-lucide="moon" class="w-4 h-4 block dark:hidden"></i>
                    <span>Switch Theme</span>
                </button>
                <a href="logout.php" class="flex items-center justify-center gap-2 p-3 rounded-2xl bg-rose-50 dark:bg-rose-950/30 text-xs font-medium text-rose-600 dark:text-rose-400 active:scale-[0.98] transition">
                    <i data-lucide="log-out" class="w-4 h-4"></i>
                    <span>Sign Out</span>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Global Modals & Notifications Drawer -->
<?php require_once __DIR__ . '/modals.php'; ?>
<?php require_once __DIR__ . '/notifications-drawer.php'; ?>

<!-- Toast Notification Container (elevated above mobile tab bar) -->
<div id="toast-container" class="fixed bottom-20 md:bottom-5 right-4 md:right-5 left-4 md:left-auto z-50 flex flex-col items-center md:items-end gap-2 pointer-events-none select-none md:max-w-sm"></div>

<!-- Global Scripts -->
<script>
    function openMobileMoreSheet() {
        const el = document.getElementById('mobile-more-sheet-backdrop');
        if (el) {
            el.classList.remove('hidden');
            if (window.lucide) lucide.createIcons();
        }
    }

    function closeMobileMoreSheet() {
        const el = document.getElementById('mobile-more-sheet-backdrop');
        if (el) el.classList.add('hidden');
    }

    // Theme Switcher Logic
    function syncAndroidTheme(isDark) {
        if (window.DotoAndroid && typeof window.DotoAndroid.setTheme === 'function') {
            try { window.DotoAndroid.setTheme(Boolean(isDark)); } catch (_) {}
        }
    }

    function toggleTheme() {
        const isDark = document.documentElement.classList.contains('dark');
        if (isDark) {
            document.documentElement.classList.remove('dark');
            localStorage.setItem('doto_theme', 'light');
            syncAndroidTheme(false);
        } else {
            document.documentElement.classList.add('dark');
            localStorage.setItem('doto_theme', 'dark');
            syncAndroidTheme(true);
        }
        if (window.lucide) {
            lucide.createIcons();
        }
    }

    // Modern Minimal Toast Engine
    window.showToast = function(message, type = 'success', duration = 3200) {
        const container = document.getElementById('toast-container');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = 'pointer-events-auto w-full md:w-auto flex items-center gap-2.5 px-3.5 py-2.5 rounded-2xl text-xs font-medium shadow-toast bg-zinc-800/95 dark:bg-zinc-200/95 text-white dark:text-zinc-900 backdrop-blur-md transition-all duration-200 transform translate-y-3 scale-95 opacity-0 cursor-pointer';

        let iconColor = 'text-emerald-400 dark:text-emerald-600';
        let iconSvg = '<svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>';

        if (type === 'error') {
            iconColor = 'text-rose-400 dark:text-rose-600';
            iconSvg = '<svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
        } else if (type === 'warning') {
            iconColor = 'text-amber-400 dark:text-amber-600';
            iconSvg = '<svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
        } else if (type === 'info') {
            iconColor = 'text-zinc-400 dark:text-zinc-600';
            iconSvg = '<svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>';
        }

        toast.innerHTML = `
            <span class="${iconColor}">${iconSvg}</span>
            <span class="flex-1 leading-snug">${escapeHtml(message)}</span>
            <button type="button" class="text-zinc-400 hover:text-white dark:hover:text-zinc-900 transition-colors ml-1 p-0.5">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        `;

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function dismiss() {
            toast.classList.remove('translate-y-0', 'scale-100', 'opacity-100');
            toast.classList.add('translate-y-2', 'scale-95', 'opacity-0');
            setTimeout(() => toast.remove(), 200);
        }

        toast.addEventListener('click', dismiss);
        container.appendChild(toast);

        // Animate in
        requestAnimationFrame(() => {
            toast.classList.remove('translate-y-3', 'scale-95', 'opacity-0');
            toast.classList.add('translate-y-0', 'scale-100', 'opacity-100');
        });

        // Auto dismiss
        if (duration > 0) {
            setTimeout(dismiss, duration);
        }
    };

    // Initialize Lucide Icons + Native Android App Bridge Sync
    document.addEventListener('DOMContentLoaded', function() {
        if (window.lucide) {
            lucide.createIcons();
        }
        if (window.DotoAndroid) {
            syncAndroidTheme(document.documentElement.classList.contains('dark'));
            const androidBtn = document.getElementById('android-server-settings-btn');
            if (androidBtn) androidBtn.classList.remove('hidden');
            const apkDlBtn = document.getElementById('android-apk-download-btn');
            if (apkDlBtn) apkDlBtn.classList.add('hidden');
            document.querySelectorAll('.pwa-install-btn').forEach((el) => el.classList.add('hidden'));
            if (typeof window.DotoAndroid.syncSessionToken === 'function') {
                fetch('api.php?action=session_token', { credentials: 'same-origin' })
                    .then((r) => r.ok ? r.json() : null)
                    .then((data) => {
                        if (data && data.token) {
                            window.DotoAndroid.syncSessionToken(String(data.token));
                        }
                    })
                    .catch(() => {});
            }
        }
    });
</script>

<!-- PWA Offline Storage, Caching & Sync Engine -->
<script src="assets/pwa-offline.js"></script>

<?php if (!empty($flash)): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (window.showToast) {
            showToast(<?= json_encode($flash['message']) ?>, <?= json_encode($flash['type'] ?? 'success') ?>);
        }
    });
</script>
<?php endif; ?>
</body>
</html>
