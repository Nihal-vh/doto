<?php require APP_ROOT . '/app/Views/layouts/header.php'; ?>
<div class="min-h-screen flex items-center justify-center p-4 bg-[#f4f4f5] dark:bg-[#111113]">
    <div class="w-full max-w-md rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-6 sm:p-7 space-y-5">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-2xl bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 flex items-center justify-center shrink-0">
                <i data-lucide="shield-check" class="w-5 h-5"></i>
            </div>
            <div>
                <h1 class="text-base font-bold text-zinc-900 dark:text-white">Connect <?= e($client['client_name']) ?></h1>
                <p class="text-xs text-zinc-400">Signed in as <?= e($user['email']) ?></p>
            </div>
        </div>

        <div class="p-4 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-2 text-xs text-zinc-600 dark:text-zinc-300">
            <div class="font-semibold text-zinc-900 dark:text-white">Requested permissions:</div>
            <ul class="space-y-1.5 list-disc list-inside text-[11px] text-zinc-500 dark:text-zinc-400">
                <li>Read tasks, projects, hardware parts, goals, ideas, books, and learning roadmaps</li>
                <li>Create and edit tasks, goals, progress logs, ideas, and project items</li>
            </ul>
        </div>

        <form method="POST" action="<?= e($baseUrl) ?>/oauth/authorize" class="flex items-center gap-2.5 pt-1">
            <?= csrfField() ?>
            <input type="hidden" name="client_id" value="<?= e($clientId) ?>">
            <input type="hidden" name="redirect_uri" value="<?= e($redirectUri) ?>">
            <input type="hidden" name="response_type" value="<?= e($responseType) ?>">
            <input type="hidden" name="state" value="<?= e($state) ?>">
            <input type="hidden" name="scope" value="<?= e($scope) ?>">
            <input type="hidden" name="code_challenge" value="<?= e($codeChallenge) ?>">
            <input type="hidden" name="code_challenge_method" value="<?= e($codeChallengeMethod) ?>">

            <button type="submit" name="decision" value="deny" class="flex-1 py-2.5 px-4 rounded-xl text-xs font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700 transition cursor-pointer">
                Cancel
            </button>
            <button type="submit" name="decision" value="approve" class="flex-1 py-2.5 px-4 rounded-xl text-xs font-semibold bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition cursor-pointer">
                Authorize Access
            </button>
        </form>
    </div>
</div>
<script>document.addEventListener('DOMContentLoaded', () => { if (window.lucide) lucide.createIcons(); });</script>
</body>
</html>
