<div class="w-full space-y-6 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Backups &amp; Cloud Sync
            </h1>
            <p class="text-xs text-zinc-400 mt-0.5">
                Back up tasks, projects, parts, goals, ideas, and books to Google Drive, a private GitHub Gist, or portable JSON.
            </p>
        </div>

        <a href="backups.php?download=1" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs active:scale-95 shrink-0">
            <i data-lucide="download" class="w-3.5 h-3.5"></i>
            <span>Download Full JSON</span>
        </a>
    </div>

    <!-- Workspace Summary Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2.5">
        <?php foreach ([
            'Projects' => $summary['projects'],
            'Parts' => $summary['parts'],
            'Goals' => $summary['goals'],
            'Ideas' => $summary['ideas'],
            'Tasks' => $summary['todos'],
            'Books' => $summary['readings'],
            'Roadmaps' => $summary['learning'],
        ] as $label => $count): ?>
            <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-3.5">
                <div class="text-[11px] text-zinc-400"><?= e($label) ?></div>
                <div class="text-lg font-bold font-mono text-zinc-900 dark:text-white mt-0.5"><?= (int)$count ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($cfg['last_backup_at'])): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2 text-zinc-600 dark:text-zinc-300">
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                <span>Last backup to <strong><?= e($cfg['last_backup_target']) ?></strong></span>
            </div>
            <span class="font-mono text-[11px] text-zinc-400"><?= formatRelativeTime($cfg['last_backup_at']) ?> (<?= e($cfg['last_backup_at']) ?>)</span>
        </div>
    <?php endif; ?>

    <!-- Two-Column Grid: Cloud Providers -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
        <!-- 1. Google Drive Backup (15 GB Free) -->
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-[#202023] text-zinc-800 dark:text-zinc-100 flex items-center justify-center shrink-0">
                        <i data-lucide="hard-drive" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Google Drive Backup</h2>
                        <p class="text-[11px] text-zinc-400">Free 15 GB &middot; Saves into a <code class="font-mono">DOTO Backups</code> folder</p>
                    </div>
                </div>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold <?= $gdriveConnected ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400' ?>">
                    <?= $gdriveConnected ? 'Connected' : 'Not connected' ?>
                </span>
            </div>

            <?php if ($gdriveConnected): ?>
                <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="min-w-0">
                        <div class="text-[10px] text-zinc-400">Connected Google Account</div>
                        <div class="font-medium text-zinc-900 dark:text-white truncate"><?= e($cfg['gdrive_email'] ?: 'Authorized Drive access') ?></div>
                    </div>
                    <div class="flex items-center gap-2">
                        <form method="POST" action="backups.php">
                            <?= csrfField() ?>
                            <input type="hidden" name="op" value="backup_gdrive_now">
                            <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 cursor-pointer transition">
                                Back Up Now
                            </button>
                        </form>
                        <form method="POST" action="backups.php">
                            <?= csrfField() ?>
                            <input type="hidden" name="op" value="disconnect_gdrive">
                            <button type="submit" class="px-3 py-2 rounded-xl text-xs font-medium bg-zinc-200/70 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:text-rose-500 cursor-pointer transition">
                                Disconnect
                            </button>
                        </form>
                    </div>
                </div>

                <?php if ($gdriveListError): ?>
                    <p class="text-xs text-rose-500"><?= e($gdriveListError) ?></p>
                <?php elseif (!empty($gdriveBackups)): ?>
                    <div class="space-y-2">
                        <div class="text-[11px] font-medium text-zinc-500">Recent Drive Snapshots</div>
                        <div class="divide-y divide-zinc-100 dark:divide-zinc-800/60">
                            <?php foreach ($gdriveBackups as $gf): ?>
                                <div class="py-2 flex items-center justify-between gap-2 text-xs">
                                    <div class="min-w-0">
                                        <div class="font-mono text-[11px] text-zinc-800 dark:text-zinc-200 truncate"><?= e($gf['name']) ?></div>
                                        <div class="text-[10px] text-zinc-400">
                                            <?= e(formatDate($gf['createdTime'] ?? '', 'M j, Y H:i')) ?>
                                            <?php if (!empty($gf['size'])): ?>
                                                &middot; <?= round(((int)$gf['size']) / 1024, 1) ?> KB
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <form method="POST" action="backups.php" onsubmit="return confirm('Replace your current workspace with this Google Drive backup?')" class="flex items-center gap-1.5 shrink-0">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="op" value="restore_gdrive">
                                        <input type="hidden" name="file_id" value="<?= e($gf['id']) ?>">
                                        <input type="hidden" name="confirm_replace" value="1">
                                        <button type="submit" class="px-2.5 py-1 rounded-lg text-[11px] font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-700 dark:text-zinc-200 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">
                                            Restore
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="text-xs text-zinc-400">No Drive snapshots yet. Click <strong>Back Up Now</strong> to create your first cloud backup.</p>
                <?php endif; ?>
            <?php endif; ?>

            <details class="rounded-xl bg-zinc-50 dark:bg-[#202023] p-3.5" <?= !$gdriveConnected ? 'open' : '' ?>>
                <summary class="text-xs font-semibold text-zinc-800 dark:text-zinc-200 cursor-pointer select-none">
                    <?= $gdriveConnected ? 'Google OAuth App Credentials' : 'Setup Free Google Drive OAuth (One-Time)' ?>
                </summary>
                <div class="mt-3 space-y-3">
                    <ol class="text-[11px] text-zinc-500 dark:text-zinc-400 space-y-1 list-decimal list-inside leading-relaxed">
                        <li>Open Google Cloud Console &rarr; <strong>APIs &amp; Services</strong> &rarr; enable <strong>Google Drive API</strong>.</li>
                        <li>Create an <strong>OAuth 2.0 Client ID</strong> (Web application) and add yourself under Test Users.</li>
                        <li>Copy this Authorized Redirect URI into your Google OAuth Client:</li>
                    </ol>
                    <div class="flex items-center gap-1.5">
                        <input type="text" readonly value="<?= e($redirectUri) ?>" id="gdrive-redirect-uri" class="flex-1 min-w-0 rounded-lg bg-white dark:bg-[#18181b] px-2.5 py-1.5 text-[11px] font-mono text-zinc-700 dark:text-zinc-300 border-0">
                        <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('gdrive-redirect-uri').value); if(window.showToast) window.showToast('Redirect URI copied', 'success');" class="px-2.5 py-1.5 rounded-lg text-[11px] font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer shrink-0">
                            Copy
                        </button>
                    </div>

                    <form method="POST" action="backups.php" class="space-y-2.5 pt-1">
                        <?= csrfField() ?>
                        <input type="hidden" name="op" value="save_gdrive_config">
                        <div>
                            <label class="block text-[11px] font-medium text-zinc-500 mb-1">Google Client ID</label>
                            <input type="text" name="gdrive_client_id" value="<?= e($cfg['gdrive_client_id']) ?>" placeholder="123456-abc.apps.googleusercontent.com" class="w-full rounded-xl bg-white dark:bg-[#18181b] px-3 py-2 text-xs font-mono text-zinc-900 dark:text-white border-0 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-zinc-500 mb-1">Google Client Secret <?= $cfg['gdrive_client_secret'] !== '' ? '(saved · leave blank to keep)' : '' ?></label>
                            <input type="password" name="gdrive_client_secret" placeholder="<?= $cfg['gdrive_client_secret'] !== '' ? '••••••••••••' : 'GOCSPX-...' ?>" class="w-full rounded-xl bg-white dark:bg-[#18181b] px-3 py-2 text-xs font-mono text-zinc-900 dark:text-white border-0 focus:outline-none">
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-200 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-200 hover:bg-zinc-300 dark:hover:bg-zinc-700 cursor-pointer transition">
                                Save Credentials
                            </button>
                        </div>
                    </form>

                    <?php if ($cfg['gdrive_client_id'] !== '' && $cfg['gdrive_client_secret'] !== ''): ?>
                        <form method="POST" action="backups.php">
                            <?= csrfField() ?>
                            <input type="hidden" name="op" value="connect_gdrive">
                            <button type="submit" class="w-full py-2.5 px-4 rounded-xl text-xs font-semibold bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 cursor-pointer transition">
                                <?= $gdriveConnected ? 'Reconnect Google Drive' : 'Authorize & Connect Google Drive' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </details>
        </div>

        <!-- 2. GitHub Private Gist Backup (Zero-OAuth, Instant & Free) -->
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-[#202023] text-zinc-800 dark:text-zinc-100 flex items-center justify-center shrink-0">
                        <i data-lucide="cloud" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">GitHub Private Gist</h2>
                        <p class="text-[11px] text-zinc-400">Free forever · No OAuth app needed · Automatic version history</p>
                    </div>
                </div>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold <?= $githubConnected ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400' ?>">
                    <?= $githubConnected ? 'Ready' : 'Not set' ?>
                </span>
            </div>

            <?php if ($githubConnected): ?>
                <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div>
                            <div class="text-[10px] text-zinc-400">Private Gist Target</div>
                            <?php if ($cfg['github_gist_url'] !== ''): ?>
                                <a href="<?= e($cfg['github_gist_url']) ?>" target="_blank" rel="noopener noreferrer" class="font-mono text-[11px] text-zinc-800 dark:text-zinc-200 underline underline-offset-2">
                                    View Secret Gist (<?= e(substr($cfg['github_gist_id'], 0, 8)) ?>...) &rarr;
                                </a>
                            <?php else: ?>
                                <div class="text-xs text-zinc-600 dark:text-zinc-300">Will create a secret Gist on first backup</div>
                            <?php endif; ?>
                        </div>
                        <form method="POST" action="backups.php">
                            <?= csrfField() ?>
                            <input type="hidden" name="op" value="backup_github_now">
                            <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 cursor-pointer transition">
                                Back Up Now
                            </button>
                        </form>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-zinc-200/70 dark:border-zinc-700/50">
                        <?php if ($cfg['github_gist_id'] !== ''): ?>
                            <form method="POST" action="backups.php" onsubmit="return confirm('Replace your current workspace with the latest Private Gist snapshot?')">
                                <?= csrfField() ?>
                                <input type="hidden" name="op" value="restore_github">
                                <input type="hidden" name="confirm_replace" value="1">
                                <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-medium bg-white dark:bg-[#18181b] text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-600 cursor-pointer">
                                    Restore from Gist
                                </button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" action="backups.php">
                            <?= csrfField() ?>
                            <input type="hidden" name="op" value="disconnect_github">
                            <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-medium text-zinc-500 hover:text-rose-500 cursor-pointer">
                                Remove Token
                            </button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" action="backups.php" class="rounded-xl bg-zinc-50 dark:bg-[#202023] p-3.5 space-y-2.5">
                <?= csrfField() ?>
                <input type="hidden" name="op" value="save_github_config">
                <div class="text-[11px] text-zinc-500 dark:text-zinc-400 leading-relaxed">
                    Easiest 30-second free cloud option: create a GitHub Classic Token with only the <code class="font-mono text-zinc-700 dark:text-zinc-200">gist</code> scope and paste it below. Every backup updates one secret Gist with full revision history.
                </div>
                <div class="flex items-center gap-2">
                    <input type="password" name="github_token" required placeholder="<?= $githubConnected ? 'Paste new token to replace...' : 'ghp_...' ?>" class="flex-1 min-w-0 rounded-xl bg-white dark:bg-[#18181b] px-3 py-2 text-xs font-mono text-zinc-900 dark:text-white border-0 focus:outline-none">
                    <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 cursor-pointer shrink-0">
                        Save Token
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bottom Row: Portable JSON Import, Server Snapshots & Automated Hostinger Cron -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
        <!-- Upload & Restore JSON + Server Snapshots -->
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white flex items-center gap-2">
                <i data-lucide="rotate-ccw" class="w-4 h-4 text-zinc-400"></i>
                <span>Manual Restore &amp; Server Snapshots</span>
            </h2>

            <form method="POST" action="backups.php" enctype="multipart/form-data" class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-3">
                <?= csrfField() ?>
                <input type="hidden" name="op" value="upload_restore">
                <div>
                    <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-300 mb-1.5">Restore from downloaded .json file</label>
                    <input type="file" name="backup_file" accept=".json,application/json" required class="block w-full text-xs text-zinc-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-zinc-700 file:text-white dark:file:bg-zinc-200 dark:file:text-zinc-900 cursor-pointer">
                </div>
                <label class="flex items-center gap-2 text-[11px] text-zinc-500 dark:text-zinc-400 cursor-pointer">
                    <input type="checkbox" name="confirm_replace" value="1" required class="rounded">
                    <span>Replace my current workspace data with this backup file</span>
                </label>
                <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 cursor-pointer transition">
                    Import &amp; Restore
                </button>
            </form>

            <div class="flex items-center justify-between pt-1">
                <span class="text-xs font-medium text-zinc-600 dark:text-zinc-300">Server Snapshots (keeps last 10)</span>
                <form method="POST" action="backups.php">
                    <?= csrfField() ?>
                    <input type="hidden" name="op" value="create_local_snapshot">
                    <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-800 dark:text-zinc-200 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">
                        + Snapshot Now
                    </button>
                </form>
            </div>

            <?php if (empty($localSnapshots)): ?>
                <p class="text-xs text-zinc-400">No server snapshots saved yet.</p>
            <?php else: ?>
                <div class="divide-y divide-zinc-100 dark:divide-zinc-800/60">
                    <?php foreach ($localSnapshots as $snap): ?>
                        <div class="py-2 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <div class="font-mono text-[11px] text-zinc-800 dark:text-zinc-200 truncate"><?= e($snap['name']) ?></div>
                                <div class="text-[10px] text-zinc-400"><?= round($snap['size'] / 1024, 1) ?> KB</div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <a href="backups.php?download_local=<?= urlencode($snap['name']) ?>" class="px-2.5 py-1 rounded-lg text-[11px] bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white">
                                    Download
                                </a>
                                <form method="POST" action="backups.php" onsubmit="return confirm('Restore this server snapshot?')">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="op" value="restore_local_snapshot">
                                    <input type="hidden" name="snapshot_name" value="<?= e($snap['name']) ?>">
                                    <input type="hidden" name="confirm_replace" value="1">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg text-[11px] font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                                        Restore
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Automatic Scheduled Backups (Hostinger Cron) -->
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white flex items-center gap-2">
                <i data-lucide="clock" class="w-4 h-4 text-zinc-400"></i>
                <span>Automatic Daily Backups (Hostinger Cron)</span>
            </h2>
            <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">
                Generate a private webhook URL to trigger automatic daily backups via <strong>Hostinger hPanel &rarr; Cron Jobs</strong> (or any free cron service). Each run saves a server snapshot and pushes to Google Drive and/or GitHub Gist automatically.
            </p>

            <?php if ($cronUrl !== ''): ?>
                <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-2.5">
                    <div class="text-[11px] font-medium text-zinc-500">Hostinger Cron Command (once a day)</div>
                    <div class="flex items-center gap-1.5">
                        <input type="text" readonly id="cron-cmd-input" value='curl -fsS "<?= e($cronUrl) ?>" > /dev/null' class="flex-1 min-w-0 rounded-lg bg-white dark:bg-[#18181b] px-2.5 py-1.5 text-[11px] font-mono text-zinc-700 dark:text-zinc-300 border-0">
                        <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('cron-cmd-input').value); if(window.showToast) window.showToast('Cron command copied', 'success');" class="px-2.5 py-1.5 rounded-lg text-[11px] font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer shrink-0">
                            Copy
                        </button>
                    </div>
                    <div class="flex items-center gap-2 pt-1">
                        <form method="POST" action="backups.php">
                            <?= csrfField() ?>
                            <input type="hidden" name="op" value="generate_cron_key">
                            <button type="submit" class="px-3 py-1.5 rounded-lg text-[11px] font-medium bg-zinc-200 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 cursor-pointer">
                                Rotate URL
                            </button>
                        </form>
                        <form method="POST" action="backups.php">
                            <?= csrfField() ?>
                            <input type="hidden" name="op" value="revoke_cron_key">
                            <button type="submit" class="px-3 py-1.5 rounded-lg text-[11px] font-medium text-zinc-500 hover:text-rose-500 cursor-pointer">
                                Revoke URL
                            </button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <form method="POST" action="backups.php">
                    <?= csrfField() ?>
                    <input type="hidden" name="op" value="generate_cron_key">
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 cursor-pointer transition">
                        Generate Auto-Backup Cron URL
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
