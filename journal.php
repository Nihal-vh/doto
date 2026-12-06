<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireAuth();
$userId = $user['id'];
$db = Database::getInstance();

$todayDate = getTodayDate();
$selectedDate = trim((string)($_GET['date'] ?? ''));
if ($selectedDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = '';
}
$energyFilter = isset($_GET['energy']) && $_GET['energy'] !== '' ? (int)$_GET['energy'] : 0;
if ($energyFilter < 1 || $energyFilter > 5) {
    $energyFilter = 0;
}

$activeNav = 'journal';
$pageTitle = 'Daily Journal & Energy';

// Fetch today's log (or selectedDate if editing a specific date in the quick composer)
$editorDate = $selectedDate !== '' ? $selectedDate : $todayDate;
$tStmt = $db->prepare('SELECT * FROM daily_logs WHERE user_id = ? AND log_date = ? LIMIT 1');
$tStmt->execute([$userId, $editorDate]);
$editorLog = $tStmt->fetch() ?: null;

// Fetch history logs (last 60 matching entries)
$sql = 'SELECT * FROM daily_logs WHERE user_id = ?';
$params = [$userId];
if ($selectedDate !== '') {
    $sql .= ' AND log_date = ?';
    $params[] = $selectedDate;
}
if ($energyFilter > 0) {
    $sql .= ' AND energy_level = ?';
    $params[] = $energyFilter;
}
$sql .= ' ORDER BY log_date DESC LIMIT 60';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Compute 14-day stats
$fourteenDaysAgo = date('Y-m-d', strtotime('-13 days'));
$sStmt = $db->prepare('SELECT energy_level, log_date FROM daily_logs WHERE user_id = ? AND log_date >= ? ORDER BY log_date DESC');
$sStmt->execute([$userId, $fourteenDaysAgo]);
$recentRows = $sStmt->fetchAll();
$avgEnergy14 = 0.0;
if (count($recentRows) > 0) {
    $sum = 0;
    foreach ($recentRows as $r) {
        $sum += (int)$r['energy_level'];
    }
    $avgEnergy14 = round($sum / count($recentRows), 1);
}

$totalStmt = $db->prepare('SELECT COUNT(*) FROM daily_logs WHERE user_id = ?');
$totalStmt->execute([$userId]);
$totalLogsCount = (int)$totalStmt->fetchColumn();

$energyLabels = [
    1 => 'Drained (1/5)',
    2 => 'Low (2/5)',
    3 => 'Steady (3/5)',
    4 => 'High (4/5)',
    5 => 'Peak (5/5)',
];

$energyDots = function (int $level): string {
    $out = '';
    for ($i = 1; $i <= 5; $i++) {
        $filled = $i <= $level
            ? 'bg-zinc-900 dark:bg-white'
            : 'bg-zinc-200 dark:bg-zinc-800';
        $out .= '<span class="inline-block w-2 h-2 rounded-full ' . $filled . '"></span>';
    }
    return $out;
};

require_once __DIR__ . '/includes/layout-start.php';
?>

<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Daily Journal &amp; Energy
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Daily check-ins, 1–5 energy tracking, wins, blockers, and reflections.
            </p>
        </div>
        <button type="button" onclick="openJournalModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer self-start sm:self-auto">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>Log another date</span>
        </button>
    </div>

    <!-- Summary Strip -->
    <div class="grid grid-cols-3 gap-3">
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium">14-Day Avg Energy</div>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span class="text-lg sm:text-xl font-bold font-mono text-zinc-900 dark:text-white"><?= count($recentRows) > 0 ? number_format($avgEnergy14, 1) : '—' ?></span>
                <span class="text-xs font-mono text-zinc-400">/ 5</span>
            </div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium">Last 14 Days</div>
            <div class="mt-1 text-lg sm:text-xl font-bold font-mono text-zinc-900 dark:text-white"><?= count($recentRows) ?> <span class="text-xs font-normal text-zinc-400">days logged</span></div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium">Total Entries</div>
            <div class="mt-1 text-lg sm:text-xl font-bold font-mono text-zinc-900 dark:text-white"><?= $totalLogsCount ?></div>
        </div>
    </div>

    <!-- Upsert Composer Card (Today or Selected Date) -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <div class="flex items-center gap-2">
                <i data-lucide="book-open-check" class="w-4 h-4 text-zinc-500"></i>
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">
                    <?= $editorDate === $todayDate ? "Today's Check-in" : 'Check-in for ' . e(formatDate($editorDate, 'D, M j, Y')) ?>
                </h2>
                <span class="text-[11px] font-mono px-2 py-0.5 rounded-md bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300"><?= e($editorDate) ?></span>
            </div>
            <?php if ($selectedDate !== ''): ?>
                <a href="journal.php" class="text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-white">Back to today</a>
            <?php endif; ?>
        </div>

        <form action="actions.php?action=upsert_daily_log" method="POST" class="mt-4 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'journal.php') ?>">
            <input type="hidden" name="log_date" value="<?= e($editorDate) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-2">Energy level (1–5)</label>
                <?php $currentEnergy = (int)($editorLog['energy_level'] ?? 3); ?>
                <div class="grid grid-cols-5 gap-2">
                    <?php for ($lvl = 1; $lvl <= 5; $lvl++): ?>
                        <label class="cursor-pointer">
                            <input type="radio" name="energy_level" value="<?= $lvl ?>" class="peer sr-only" <?= $currentEnergy === $lvl ? 'checked' : '' ?>>
                            <div class="text-center py-2 px-2 rounded-xl border border-zinc-200/80 dark:border-zinc-800/80 text-xs font-mono text-zinc-600 dark:text-zinc-400 peer-checked:bg-zinc-900 peer-checked:text-white dark:peer-checked:bg-zinc-100 dark:peer-checked:text-zinc-900 peer-checked:border-zinc-900 dark:peer-checked:border-zinc-100 transition">
                                <?= $lvl ?>
                            </div>
                        </label>
                    <?php endfor; ?>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Win of the day</label>
                    <textarea name="win_of_the_day" rows="2" placeholder="What moved the needle today?" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"><?= e($editorLog['win_of_the_day'] ?? '') ?></textarea>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Blocker / friction</label>
                    <textarea name="blocker" rows="2" placeholder="What slowed you down or needs unblocking?" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"><?= e($editorLog['blocker'] ?? '') ?></textarea>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Reflection &amp; notes</label>
                <textarea name="reflection" rows="3" placeholder="Honest retrospective, mental state, next-day adjustment..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"><?= e($editorLog['reflection'] ?? '') ?></textarea>
            </div>

            <div class="flex items-center justify-between pt-2">
                <span class="text-[11px] text-zinc-400 dark:text-zinc-500">
                    <?= $editorLog ? 'Existing check-in will be updated cleanly (one entry per day).' : 'No check-in logged yet for this date.' ?>
                </span>
                <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition cursor-pointer">
                    <i data-lucide="check" class="w-3.5 h-3.5"></i>
                    <span><?= $editorLog ? 'Update check-in' : 'Save check-in' ?></span>
                </button>
            </div>
        </form>
    </div>

    <!-- History Filters -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 overflow-x-auto self-start">
            <a href="journal.php<?= $selectedDate ? '?date=' . urlencode($selectedDate) : '' ?>"
               class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $energyFilter === 0 ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                All energy
            </a>
            <?php for ($i = 5; $i >= 1; $i--): ?>
                <a href="journal.php?energy=<?= $i ?><?= $selectedDate ? '&date=' . urlencode($selectedDate) : '' ?>"
                   class="px-3 py-1.5 rounded-xl text-xs font-mono font-medium whitespace-nowrap transition-all <?= $energyFilter === $i ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                    <?= $i ?>/5
                </a>
            <?php endfor; ?>
        </div>

        <form method="GET" action="journal.php" class="flex items-center gap-2">
            <?php if ($energyFilter > 0): ?>
                <input type="hidden" name="energy" value="<?= $energyFilter ?>">
            <?php endif; ?>
            <input type="date" name="date" value="<?= e($selectedDate) ?>" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-1.5 text-xs font-mono text-zinc-900 dark:text-white focus:outline-none">
            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 cursor-pointer">Filter</button>
            <?php if ($selectedDate !== '' || $energyFilter > 0): ?>
                <a href="journal.php" class="text-xs text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Timeline List -->
    <?php if (empty($logs)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-10 text-center">
            <i data-lucide="book-open" class="w-6 h-6 text-zinc-300 dark:text-zinc-600 mx-auto mb-2"></i>
            <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">No journal entries found</p>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-1">Use the check-in card above to record today's energy, win, and reflection.</p>
        </div>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($logs as $log): ?>
                <?php $lvl = (int)$log['energy_level']; ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span class="text-sm font-semibold text-zinc-900 dark:text-white"><?= e(formatDate($log['log_date'], 'D, M j, Y')) ?></span>
                            <?php if ($log['log_date'] === $todayDate): ?>
                                <span class="text-[10px] font-mono uppercase tracking-wider px-2 py-0.5 rounded-md bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900">Today</span>
                            <?php endif; ?>
                            <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg bg-zinc-100 dark:bg-zinc-800/80">
                                <span class="inline-flex items-center gap-1"><?= $energyDots($lvl) ?></span>
                                <span class="text-[11px] font-mono text-zinc-600 dark:text-zinc-300"><?= e($energyLabels[$lvl] ?? ($lvl . '/5')) ?></span>
                            </div>
                        </div>

                        <div class="flex items-center gap-1 shrink-0">
                            <button type="button" onclick='openJournalModal(<?= json_encode([
                                "log_date" => $log["log_date"],
                                "energy_level" => (int)$log["energy_level"],
                                "win_of_the_day" => $log["win_of_the_day"] ?? "",
                                "blocker" => $log["blocker"] ?? "",
                                "reflection" => $log["reflection"] ?? "",
                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' class="p-1.5 rounded-lg text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer" title="Edit check-in">
                                <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                            </button>
                            <form action="actions.php?action=delete_daily_log" method="POST" onsubmit="return confirm('Delete this journal entry?')" class="inline">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($log['id']) ?>">
                                <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'journal.php') ?>">
                                <button type="submit" class="p-1.5 rounded-lg text-zinc-400 hover:text-red-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer" title="Delete entry">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </form>
                        </div>
                    </div>

                    <?php if (!empty($log['win_of_the_day']) || !empty($log['blocker'])): ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            <?php if (!empty($log['win_of_the_day'])): ?>
                                <div class="rounded-xl bg-zinc-50 dark:bg-zinc-900/60 border border-zinc-200/60 dark:border-zinc-800/60 p-3">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-zinc-400 mb-1">Win of the day</div>
                                    <p class="text-zinc-700 dark:text-zinc-200 whitespace-pre-line"><?= e($log['win_of_the_day']) ?></p>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($log['blocker'])): ?>
                                <div class="rounded-xl bg-zinc-50 dark:bg-zinc-900/60 border border-zinc-200/60 dark:border-zinc-800/60 p-3">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-zinc-400 mb-1">Blocker</div>
                                    <p class="text-zinc-700 dark:text-zinc-200 whitespace-pre-line"><?= e($log['blocker']) ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($log['reflection'])): ?>
                        <p class="text-xs text-zinc-600 dark:text-zinc-300 leading-relaxed whitespace-pre-line"><?= e($log['reflection']) ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Backfill / Edit Journal Modal -->
<div id="journal-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeJournalModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="journal-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">Log daily check-in</h3>
            <button type="button" onclick="closeJournalModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=upsert_daily_log" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'journal.php') ?>">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Date</label>
                    <input type="date" name="log_date" id="journal-field-date" required value="<?= e($todayDate) ?>" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Energy (1–5)</label>
                    <select name="energy_level" id="journal-field-energy" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="1">1 — Drained</option>
                        <option value="2">2 — Low</option>
                        <option value="3" selected>3 — Steady</option>
                        <option value="4">4 — High</option>
                        <option value="5">5 — Peak</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Win of the day</label>
                <textarea name="win_of_the_day" id="journal-field-win" rows="2" placeholder="Main highlight or completed ship..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Blocker</label>
                <textarea name="blocker" id="journal-field-blocker" rows="2" placeholder="Any bottleneck or distraction..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Reflection</label>
                <textarea name="reflection" id="journal-field-reflection" rows="3" placeholder="Notes for tomorrow..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeJournalModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save entry</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openJournalModal(entry) {
        if (entry) {
            document.getElementById('journal-modal-title').innerText = 'Edit check-in (' + entry.log_date + ')';
            document.getElementById('journal-field-date').value = entry.log_date || '<?= e($todayDate) ?>';
            document.getElementById('journal-field-energy').value = String(entry.energy_level || 3);
            document.getElementById('journal-field-win').value = entry.win_of_the_day || '';
            document.getElementById('journal-field-blocker').value = entry.blocker || '';
            document.getElementById('journal-field-reflection').value = entry.reflection || '';
        } else {
            document.getElementById('journal-modal-title').innerText = 'Log daily check-in';
            document.getElementById('journal-field-date').value = '<?= e($todayDate) ?>';
            document.getElementById('journal-field-energy').value = '3';
            document.getElementById('journal-field-win').value = '';
            document.getElementById('journal-field-blocker').value = '';
            document.getElementById('journal-field-reflection').value = '';
        }
        document.getElementById('journal-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeJournalModal() {
        document.getElementById('journal-modal').classList.add('hidden');
    }
</script>

<?php require_once __DIR__ . '/includes/layout-end.php'; ?>
