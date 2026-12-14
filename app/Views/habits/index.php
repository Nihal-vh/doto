<div class="w-full space-y-5 min-w-0">
    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Daily Habits
            </h1>
            <p class="text-xs text-zinc-400 mt-0.5">
                Track daily non-negotiables like waking up at 5 AM, and log reasons whenever a day slips.
            </p>
        </div>

        <button type="button" onclick="openCreateHabitModal()" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer shrink-0">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>New habit</span>
        </button>
    </div>

    <!-- Date Switcher & Daily Score -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] shadow-card overflow-x-auto">
            <a href="habits.php?date=<?= $yesterday ?>" class="px-3 py-1.5 rounded-xl text-xs font-medium transition <?= $selectedDate === $yesterday ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                Yesterday
            </a>
            <a href="habits.php?date=<?= $today ?>" class="px-3 py-1.5 rounded-xl text-xs font-medium transition <?= $selectedDate === $today ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                Today
            </a>
            <form method="GET" action="habits.php" class="flex items-center">
                <input type="date" name="date" value="<?= e($selectedDate) ?>" onchange="this.form.submit()" class="bg-transparent text-xs font-mono text-zinc-600 dark:text-zinc-300 px-2.5 py-1 rounded-xl border-0 focus:outline-none cursor-pointer">
            </form>
        </div>

        <?php if (!empty($habits)): ?>
            <div class="px-3.5 py-2 rounded-2xl bg-white dark:bg-[#18181b] shadow-card text-xs font-mono text-zinc-600 dark:text-zinc-300 flex items-center gap-3">
                <span class="text-emerald-600 dark:text-emerald-400 font-semibold"><?= $doneSelected ?> done</span>
                <span class="text-zinc-300 dark:text-zinc-700">/</span>
                <span class="<?= $missedSelected > 0 ? 'text-rose-500 font-semibold' : 'text-zinc-400' ?>"><?= $missedSelected ?> missed</span>
                <span class="text-zinc-300 dark:text-zinc-700">/</span>
                <span><?= count($habits) ?> total</span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Habits List -->
    <?php if (empty($habits)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-10 text-center space-y-3">
            <div class="w-9 h-9 rounded-2xl bg-zinc-100 dark:bg-[#202023] text-zinc-500 flex items-center justify-center mx-auto">
                <i data-lucide="repeat" class="w-4 h-4"></i>
            </div>
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">No daily habits yet</h3>
            <p class="text-xs text-zinc-400 max-w-sm mx-auto">
                Add things you do every day—like waking up at 5:00 AM, reading, or training. If you ever miss one, log why so patterns stand out.
            </p>
            <button type="button" onclick="openCreateHabitModal()" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Create first habit</span>
            </button>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <?php foreach ($habits as $h): ?>
                <?php
                    $hid = $h['id'];
                    $dayLog = $logsByHabitDate[$hid][$selectedDate] ?? null;
                    $dayStatus = $dayLog['status'] ?? '';
                    $missReason = $dayLog['miss_reason'] ?? '';

                    // Calculate current streak up to today (or yesterday if today not logged yet)
                    $streak = 0;
                    $checkDate = isset($logsByHabitDate[$hid][$today]) ? $today : $yesterday;
                    for ($step = 0; $step < 30; $step++) {
                        $dStr = date('Y-m-d', strtotime($checkDate . " -{$step} days"));
                        if (($logsByHabitDate[$hid][$dStr]['status'] ?? '') === 'done') {
                            $streak++;
                        } else {
                            break;
                        }
                    }

                    // 30-day completion rate among logged days
                    $logged30 = $logsByHabitDate[$hid] ?? [];
                    $doneCount = 0;
                    foreach ($logged30 as $l) {
                        if ($l['status'] === 'done') $doneCount++;
                    }
                    $rate = count($logged30) > 0 ? (int)round(($doneCount / count($logged30)) * 100) : 0;

                    $catLabels = [
                        'morning' => 'Morning',
                        'health' => 'Health',
                        'focus' => 'Focus',
                        'learning' => 'Learning',
                        'routine' => 'Routine',
                    ];
                ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="space-y-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-300">
                                    <?= e($catLabels[$h['category']] ?? ucfirst($h['category'])) ?>
                                </span>
                                <?php if (!empty($h['target_time'])): ?>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 flex items-center gap-1">
                                        <i data-lucide="clock" class="w-2.5 h-2.5"></i>
                                        <?= e($h['target_time']) ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($streak > 0): ?>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                        <?= $streak ?>d streak
                                    </span>
                                <?php endif; ?>
                            </div>

                            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white leading-snug pt-0.5">
                                <?= e($h['title']) ?>
                            </h3>
                        </div>

                        <div class="flex items-center gap-1 shrink-0">
                            <button type="button" onclick="openEditHabitModal('<?= e($hid) ?>', '<?= e($h['title']) ?>', '<?= e($h['target_time'] ?? '') ?>', '<?= e($h['category']) ?>')" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-700 flex items-center justify-center cursor-pointer transition" title="Edit habit">
                                <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                            </button>
                            <form action="actions.php?action=delete_habit" method="POST" onsubmit="return confirm('Delete this daily habit and all its logs?');">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($hid) ?>">
                                <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">
                                <button type="submit" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30 flex items-center justify-center cursor-pointer transition" title="Delete habit">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Status Banner + Actions for Selected Date -->
                    <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="text-xs font-medium">
                                <?php if ($dayStatus === 'done'): ?>
                                    <span class="inline-flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400 font-semibold">
                                        <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                                        Completed on <?= formatDate($selectedDate, 'M j') ?>
                                    </span>
                                <?php elseif ($dayStatus === 'missed'): ?>
                                    <span class="inline-flex items-center gap-1.5 text-rose-600 dark:text-rose-400 font-semibold">
                                        <i data-lucide="x-circle" class="w-4 h-4"></i>
                                        Missed on <?= formatDate($selectedDate, 'M j') ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-zinc-500 dark:text-zinc-400">Not logged yet for <?= formatDate($selectedDate, 'M j') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <?php if ($dayStatus !== 'done'): ?>
                                    <form action="actions.php?action=log_habit" method="POST">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="habit_id" value="<?= e($hid) ?>">
                                        <input type="hidden" name="log_date" value="<?= e($selectedDate) ?>">
                                        <input type="hidden" name="status" value="done">
                                        <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition cursor-pointer flex items-center gap-1">
                                            <i data-lucide="check" class="w-3.5 h-3.5"></i>
                                            <span>Done</span>
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <button type="button" onclick="openMissReasonModal('<?= e($hid) ?>', '<?= e($h['title']) ?>', '<?= e($selectedDate) ?>', '<?= e($missReason) ?>')" class="px-3 py-1.5 rounded-lg text-xs font-medium <?= $dayStatus === 'missed' ? 'bg-rose-100 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300' : 'bg-white dark:bg-[#18181b] text-zinc-600 dark:text-zinc-300 hover:text-rose-600' ?> transition cursor-pointer flex items-center gap-1">
                                    <i data-lucide="message-square-warning" class="w-3.5 h-3.5"></i>
                                    <span><?= $dayStatus === 'missed' ? 'Edit reason' : 'Missed' ?></span>
                                </button>

                                <?php if ($dayStatus !== ''): ?>
                                    <form action="actions.php?action=clear_habit_log" method="POST">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="habit_id" value="<?= e($hid) ?>">
                                        <input type="hidden" name="log_date" value="<?= e($selectedDate) ?>">
                                        <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">
                                        <button type="submit" class="px-2 py-1.5 rounded-lg text-[11px] text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 cursor-pointer" title="Clear log for this date">
                                            Undo
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($dayStatus === 'missed' && $missReason !== ''): ?>
                            <div class="p-2.5 rounded-lg bg-white dark:bg-[#18181b] text-xs text-zinc-700 dark:text-zinc-300">
                                <span class="font-semibold text-rose-600 dark:text-rose-400">Reason:</span> <?= e($missReason) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Last 14-Day Dot Matrix -->
                    <div class="flex items-center justify-between gap-2 pt-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <?php foreach ($last14Days as $d): ?>
                                <?php
                                    $l = $logged30[$d] ?? null;
                                    $st = $l['status'] ?? '';
                                    $tip = formatDate($d, 'M j') . ($st === 'done' ? ': Done' : ($st === 'missed' ? ': Missed — ' . ($l['miss_reason'] ?? '') : ': Not logged'));
                                    $dotClass = $st === 'done'
                                        ? 'bg-emerald-500'
                                        : ($st === 'missed' ? 'bg-rose-500' : 'bg-zinc-200 dark:bg-zinc-700');
                                ?>
                                <a href="habits.php?date=<?= $d ?>" title="<?= e($tip) ?>" class="w-3 h-3 rounded-full <?= $dotClass ?> hover:scale-125 transition-transform"></a>
                            <?php endforeach; ?>
                        </div>
                        <span class="text-[11px] font-mono text-zinc-400 shrink-0"><?= $rate ?>% rate</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Night Sleep / Bedtime Tracker -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-white flex items-center gap-2">
                    <i data-lucide="moon" class="w-4 h-4 text-zinc-500"></i>
                    <span>Night Sleep Time</span>
                </h2>
                <p class="text-[11px] text-zinc-400 mt-0.5">
                    Log what time you go to sleep each night (target: <?= e(date('g:i A', strtotime('2026-01-01 ' . $sleepTarget))) ?>).
                </p>
            </div>

            <form action="actions.php?action=set_sleep_target" method="POST" class="flex items-center gap-1.5">
                <?= csrfField() ?>
                <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">
                <span class="text-[11px] text-zinc-400">Target:</span>
                <input type="time" name="sleep_target" value="<?= e($sleepTarget) ?>" class="rounded-lg bg-zinc-100/70 dark:bg-[#202023] px-2 py-1 text-xs font-mono text-zinc-900 dark:text-white border-0">
                <button type="submit" class="px-2.5 py-1 rounded-lg text-[11px] font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">Save</button>
            </form>
        </div>

        <form action="actions.php?action=log_sleep" method="POST" class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] flex flex-col lg:flex-row items-stretch lg:items-center gap-2.5">
            <?= csrfField() ?>
            <input type="hidden" name="sleep_date" value="<?= e($selectedDate) ?>">
            <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-medium text-zinc-600 dark:text-zinc-300 shrink-0"><?= formatDate($selectedDate, 'M j') ?> sleep:</span>
                <input type="time" name="bedtime" value="<?= e($todaySleepLog['bedtime'] ?? date('H:i')) ?>" required class="rounded-lg bg-white dark:bg-[#18181b] px-2.5 py-1.5 text-xs font-mono font-semibold text-zinc-900 dark:text-white border-0" title="Bedtime">
                <span class="text-zinc-400 text-xs">&rarr;</span>
                <input type="time" name="wake_time" value="<?= e($todaySleepLog['wake_time'] ?? '') ?>" class="rounded-lg bg-white dark:bg-[#18181b] px-2.5 py-1.5 text-xs font-mono font-semibold text-zinc-900 dark:text-white border-0" title="Wake-up time (optional)">
            </div>
            <input type="text" name="note" value="<?= e($todaySleepLog['note'] ?? '') ?>" placeholder="Optional note (e.g. winding down early...)" class="flex-1 rounded-lg bg-white dark:bg-[#18181b] px-3 py-1.5 text-xs text-zinc-900 dark:text-white border-0 focus:outline-none">
            <button type="submit" class="px-3.5 py-1.5 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 cursor-pointer shrink-0">
                <?= $todaySleepLog ? 'Update sleep log' : 'Going to Sleep' ?>
            </button>
        </form>

        <?php if (!empty($sleepLogs)): ?>
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800/60">
                <?php foreach ($sleepLogs as $sl): ?>
                    <?php
                        [$bh, $bm] = array_map('intval', explode(':', $sl['bedtime']));
                        [$th, $tm] = array_map('intval', explode(':', $sleepTarget));
                        $bedMin = ($bh < 6 ? $bh + 24 : $bh) * 60 + $bm;
                        $tgtMin = ($th < 6 ? $th + 24 : $th) * 60 + $tm;
                        $diffMin = $bedMin - $tgtMin;
                        $prettyBed = date('g:i A', strtotime('2026-01-01 ' . $sl['bedtime']));
                        $prettyWake = !empty($sl['wake_time']) ? date('g:i A', strtotime('2026-01-01 ' . $sl['wake_time'])) : null;
                        $durLabel = null;
                        if (!empty($sl['wake_time'])) {
                            [$wh, $wm] = array_map('intval', explode(':', $sl['wake_time']));
                            $bRaw = $bh * 60 + $bm;
                            $wRaw = $wh * 60 + $wm;
                            if ($wRaw <= $bRaw) $wRaw += 1440;
                            $dMin = $wRaw - $bRaw;
                            $durLabel = intdiv($dMin, 60) . 'h ' . ($dMin % 60) . 'm';
                        }
                    ?>
                    <div class="py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="flex flex-wrap items-center gap-2 min-w-0">
                            <span class="font-mono text-[11px] text-zinc-400 shrink-0"><?= formatDate($sl['sleep_date'], 'M j') ?></span>
                            <span class="font-mono font-semibold text-zinc-900 dark:text-white shrink-0">
                                <?= e($prettyBed) ?><?= $prettyWake ? ' &rarr; ' . e($prettyWake) : '' ?>
                            </span>
                            <?php if ($durLabel): ?>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200"><?= e($durLabel) ?></span>
                            <?php else: ?>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-zinc-100 dark:bg-zinc-800 text-zinc-500">Wake-up pending</span>
                            <?php endif; ?>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono <?= $diffMin <= 0 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300' ?>">
                                <?= $diffMin <= 0 ? 'On target' : '+' . $diffMin . 'm late' ?>
                            </span>
                            <?php if (!empty($sl['note'])): ?>
                                <span class="text-zinc-500 dark:text-zinc-400 truncate"><?= e($sl['note']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <?php if (empty($sl['wake_time'])): ?>
                                <form action="actions.php?action=log_wakeup" method="POST" class="flex items-center gap-1">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="sleep_date" value="<?= e($sl['sleep_date']) ?>">
                                    <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">
                                    <input type="time" name="wake_time" value="<?= date('H:i') ?>" required class="rounded-lg bg-zinc-100 dark:bg-[#202023] px-2 py-1 text-[11px] font-mono text-zinc-900 dark:text-white border-0">
                                    <button type="submit" class="px-2 py-1 rounded-lg text-[11px] font-medium bg-emerald-600 text-white hover:bg-emerald-700 cursor-pointer">Woke up</button>
                                </form>
                            <?php endif; ?>
                            <form action="actions.php?action=delete_sleep_log" method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($sl['id']) ?>">
                                <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">
                                <button type="submit" class="text-zinc-400 hover:text-rose-500 p-1 cursor-pointer" title="Delete log">
                                    <i data-lucide="trash-2" class="w-3 h-3"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Recent Miss Reasons Log -->
    <?php if (!empty($missedTimeline)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-white flex items-center gap-2">
                    <i data-lucide="file-text" class="w-4 h-4 text-rose-500"></i>
                    <span>Recent Misses &amp; Reasons (Last 30 Days)</span>
                </h2>
                <span class="text-xs font-mono text-zinc-400"><?= count($missedTimeline) ?> logged</span>
            </div>

            <div class="divide-y divide-zinc-100 dark:divide-zinc-800/60">
                <?php foreach (array_slice($missedTimeline, 0, 15) as $m): ?>
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 text-xs">
                        <div class="min-w-0">
                            <span class="font-semibold text-zinc-900 dark:text-white"><?= e($habitNameMap[$m['habit_id']] ?? 'Habit') ?></span>
                            <span class="text-zinc-400 mx-1">&middot;</span>
                            <span class="text-zinc-600 dark:text-zinc-300"><?= e($m['miss_reason'] ?: 'No reason noted') ?></span>
                        </div>
                        <span class="font-mono text-[11px] text-zinc-400 shrink-0"><?= formatDate($m['log_date'], 'M j, Y') ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Create Habit Modal -->
<div id="create-habit-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeCreateHabitModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Add Daily Habit</h3>
            <button type="button" onclick="closeCreateHabitModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=create_habit" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Daily non-negotiable</label>
                <input type="text" name="title" required placeholder="e.g. Wake up at 5:00 AM" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Target time / cue (opt)</label>
                    <input type="text" name="target_time" placeholder="e.g. 05:00 AM" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category</label>
                    <select name="category" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="morning">Morning</option>
                        <option value="health">Health</option>
                        <option value="focus">Focus</option>
                        <option value="learning">Learning</option>
                        <option value="routine" selected>Routine</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeCreateHabitModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-700 cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 shadow-xs cursor-pointer">
                    Save habit
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Habit Modal -->
<div id="edit-habit-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeEditHabitModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Edit Habit</h3>
            <button type="button" onclick="closeEditHabitModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=update_habit" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="edit-habit-id">
            <input type="hidden" name="is_active" value="1">
            <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Habit name</label>
                <input type="text" name="title" id="edit-habit-title" required class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Target time / cue</label>
                    <input type="text" name="target_time" id="edit-habit-time" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category</label>
                    <select name="category" id="edit-habit-category" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="morning">Morning</option>
                        <option value="health">Health</option>
                        <option value="focus">Focus</option>
                        <option value="learning">Learning</option>
                        <option value="routine">Routine</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeEditHabitModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-700 cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 shadow-xs cursor-pointer">
                    Update
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Missed Habit Reason Modal -->
<div id="miss-reason-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeMissReasonModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <div>
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Why was this missed?</h3>
                <p id="miss-habit-label" class="text-[11px] text-zinc-400 mt-0.5"></p>
            </div>
            <button type="button" onclick="closeMissReasonModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=log_habit" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="habit_id" id="miss-habit-id">
            <input type="hidden" name="log_date" id="miss-habit-date">
            <input type="hidden" name="status" value="missed">
            <input type="hidden" name="redirect_to" value="habits.php?date=<?= urlencode($selectedDate) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Reason for missing</label>
                <textarea name="miss_reason" id="miss-habit-reason" rows="3" required placeholder="e.g. Stayed up late fixing production, slept through alarm..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeMissReasonModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-700 cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-rose-600 text-white hover:bg-rose-700 shadow-xs cursor-pointer">
                    Save missed log
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateHabitModal() {
        document.getElementById('create-habit-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeCreateHabitModal() {
        document.getElementById('create-habit-modal').classList.add('hidden');
    }
    function openEditHabitModal(id, title, time, cat) {
        document.getElementById('edit-habit-id').value = id;
        document.getElementById('edit-habit-title').value = title;
        document.getElementById('edit-habit-time').value = time;
        document.getElementById('edit-habit-category').value = cat;
        document.getElementById('edit-habit-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeEditHabitModal() {
        document.getElementById('edit-habit-modal').classList.add('hidden');
    }
    function openMissReasonModal(id, title, dateStr, existingReason) {
        document.getElementById('miss-habit-id').value = id;
        document.getElementById('miss-habit-date').value = dateStr;
        document.getElementById('miss-habit-label').textContent = title + ' (' + dateStr + ')';
        document.getElementById('miss-habit-reason').value = existingReason || '';
        document.getElementById('miss-reason-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeMissReasonModal() {
        document.getElementById('miss-reason-modal').classList.add('hidden');
    }
</script>
