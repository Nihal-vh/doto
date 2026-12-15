<?php require APP_ROOT . '/app/Views/layouts/header.php';
?>

<div class="min-h-screen flex flex-col justify-center py-12 sm:px-6 lg:px-8 relative">
    <!-- Top Right Theme Switcher -->
    <div class="absolute top-4 right-4">
        <button type="button" onclick="toggleTheme()" class="p-2 rounded-xl bg-white dark:bg-[#18181b] text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white transition shadow-sm active:scale-95 touch-manipulation cursor-pointer border-0">
            <i data-lucide="sun" class="w-4 h-4 hidden dark:block"></i>
            <i data-lucide="moon" class="w-4 h-4 block dark:hidden"></i>
        </button>
    </div>

    <div class="sm:mx-auto sm:w-full sm:max-w-md px-4">
        <!-- Logo -->
        <div class="flex justify-center mb-3">
            <div class="w-10 h-10 rounded-2xl bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-950 flex items-center justify-center shadow-md p-2">
                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M5.5 14.5V6.8C5.5 6.08203 6.08203 5.5 6.8 5.5H11.5C15.6421 5.5 19 8.85786 19 13C19 17.1421 15.6421 20.5 11.5 20.5H9.6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M9.4 13L11.2 14.8L15 10.8" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>
                    <circle cx="5.5" cy="19.5" r="1.75" fill="#10b981"/>
                </svg>
            </div>
        </div>
        <h2 class="text-center text-base sm:text-lg font-semibold tracking-tight text-zinc-900 dark:text-white">
            Sign in to DOTO
        </h2>
        <p class="mt-0.5 text-center text-xs text-zinc-400">
            Next-action continuity operating system
        </p>
    </div>

    <div class="mt-5 sm:mx-auto sm:w-full sm:max-w-sm px-4">
        <div class="bg-white dark:bg-[#18181b] py-6 px-5 sm:px-6 shadow-card rounded-2xl border-0">
            <?php if ($flash): ?>
                <div class="mb-4 p-3 rounded-xl text-xs flex items-center gap-2 font-medium <?= $flash['type'] === 'error' ? 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' ?>">
                    <i data-lucide="<?= $flash['type'] === 'error' ? 'alert-circle' : 'check-circle-2' ?>" class="w-3.5 h-3.5 shrink-0"></i>
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <form action="actions.php?action=login" method="POST" class="space-y-3.5">
                <?= csrfField() ?>
                <input type="hidden" name="redirect" value="<?= e($redirect) ?>">

                <div>
                    <label for="email" class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">
                        Email address
                    </label>
                    <input id="email" name="email" type="email" autocomplete="email" required placeholder="you@example.com" class="w-full rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition">
                </div>

                <div>
                    <label for="password" class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">
                        Password
                    </label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required placeholder="••••••••" class="w-full rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition">
                </div>

                <div class="pt-1.5">
                    <button type="submit" class="w-full py-2 px-3 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-950 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-sm active:scale-[0.98] touch-manipulation cursor-pointer flex items-center justify-center gap-1.5">
                        <span>Sign in</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </button>
                </div>
            </form>

            <div class="mt-4 pt-3 border-t border-zinc-100 dark:border-zinc-800/60 text-center text-xs text-zinc-400">
                Don't have an account yet? 
                <a href="register.php" class="font-medium text-zinc-800 dark:text-white underline underline-offset-4 hover:opacity-80 ml-0.5">
                    Sign up
                </a>
                <div id="android-login-download-wrap" class="mt-2.5">
                    <a href="download-apk?v=2.2.0" download="doto-v2.2.0.apk" class="text-[11px] font-mono text-zinc-400 hover:text-zinc-800 dark:hover:text-white underline underline-offset-4">
                        Download Android App (.apk · v2.2.0)
                    </a>
                </div>
                <div id="android-login-server-wrap" class="hidden mt-2.5">
                    <button type="button" onclick="if (window.DotoAndroid) window.DotoAndroid.openSettings();" class="text-[11px] font-mono text-zinc-400 hover:text-zinc-800 dark:hover:text-white underline underline-offset-4 cursor-pointer">
                        Server URL &amp; App Settings
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function toggleTheme() {
        const isDark = document.documentElement.classList.contains('dark');
        if (isDark) {
            document.documentElement.classList.remove('dark');
            localStorage.setItem('doto_theme', 'light');
            if (window.DotoAndroid && window.DotoAndroid.setTheme) window.DotoAndroid.setTheme(false);
        } else {
            document.documentElement.classList.add('dark');
            localStorage.setItem('doto_theme', 'dark');
            if (window.DotoAndroid && window.DotoAndroid.setTheme) window.DotoAndroid.setTheme(true);
        }
        if (window.lucide) lucide.createIcons();
    }
    document.addEventListener('DOMContentLoaded', function() {
        if (window.lucide) lucide.createIcons();
        if (window.DotoAndroid) {
            if (typeof window.DotoAndroid.setTheme === 'function') {
                window.DotoAndroid.setTheme(document.documentElement.classList.contains('dark'));
            }
            if (typeof window.DotoAndroid.clearSessionToken === 'function') {
                window.DotoAndroid.clearSessionToken();
            }
            const wrap = document.getElementById('android-login-server-wrap');
            if (wrap) wrap.classList.remove('hidden');
            const dlWrap = document.getElementById('android-login-download-wrap');
            if (dlWrap) dlWrap.classList.add('hidden');
        }
    });
</script>
</body>
</html>
