<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div>
        <h1 class="text-base sm:text-lg font-semibold tracking-tight text-zinc-900 dark:text-white">
            Analytics &amp; velocity
        </h1>
        <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">
            Measure execution consistency, deep work sessions, and task momentum over time.
        </p>
    </div>

    <!-- 4 KPI Summary Cards (Borderless Surfaces) -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 w-full">
        <!-- Streak Card -->
        <div class="bg-white dark:bg-[#18181b] p-4 rounded-2xl shadow-card space-y-1">
            <div class="flex items-center justify-between text-zinc-400">
                <span class="text-[11px] font-medium text-zinc-500 dark:text-zinc-400">Streak</span>
                <i data-lucide="flame" class="w-3.5 h-3.5 text-amber-500"></i>
            </div>
            <div class="text-lg sm:text-xl font-semibold text-zinc-900 dark:text-white font-mono tracking-tight">
                <?= $streak ?> <span class="text-xs font-normal text-zinc-400">days</span>
            </div>
            <div class="text-[10px] text-zinc-400">
                <?= $streak > 0 ? 'Consecutive momentum' : 'Complete today\'s task' ?>
            </div>
        </div>

        <!-- Completed Tasks Card -->
        <div class="bg-white dark:bg-[#18181b] p-4 rounded-2xl shadow-card space-y-1">
            <div class="flex items-center justify-between text-zinc-400">
                <span class="text-[11px] font-medium text-zinc-500 dark:text-zinc-400">Completed tasks</span>
                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-500"></i>
            </div>
            <div class="text-lg sm:text-xl font-semibold text-zinc-900 dark:text-white font-mono tracking-tight">
                <?= $totalCompletedTodos ?>
            </div>
            <div class="text-[10px] text-zinc-400">
                Total actions executed
            </div>
        </div>

        <!-- Focused Time Card -->
        <div class="bg-white dark:bg-[#18181b] p-4 rounded-2xl shadow-card space-y-1">
            <div class="flex items-center justify-between text-zinc-400">
                <span class="text-[11px] font-medium text-zinc-500 dark:text-zinc-400">Deep work</span>
                <i data-lucide="timer" class="w-3.5 h-3.5 text-zinc-500"></i>
            </div>
            <div class="text-lg sm:text-xl font-semibold text-zinc-900 dark:text-white font-mono tracking-tight">
                <?= (int)round($totalMinutes / 60, 1) ?> <span class="text-xs font-normal text-zinc-400">hrs</span>
            </div>
            <div class="text-[10px] text-zinc-400">
                Across <?= $totalSessions ?> sessions
            </div>
        </div>

        <!-- Reading Volume Card -->
        <div class="bg-white dark:bg-[#18181b] p-4 rounded-2xl shadow-card space-y-1">
            <div class="flex items-center justify-between text-zinc-400">
                <span class="text-[11px] font-medium text-zinc-500 dark:text-zinc-400">Pages read</span>
                <i data-lucide="book-open" class="w-3.5 h-3.5 text-zinc-500"></i>
            </div>
            <div class="text-lg sm:text-xl font-semibold text-zinc-900 dark:text-white font-mono tracking-tight">
                <?= $totalPagesRead ?>
            </div>
            <div class="text-[10px] text-zinc-400">
                Technical book progress
            </div>
        </div>
    </div>

    <!-- 12-Week Activity Heatmap -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <div>
                <h3 class="text-xs font-semibold text-zinc-900 dark:text-white flex items-center gap-1.5">
                    <i data-lucide="activity" class="w-3.5 h-3.5 text-zinc-500"></i>
                    <span>Consistency matrix (12 weeks)</span>
                </h3>
            </div>
            <div class="flex items-center gap-1.5 text-[10px] font-mono text-zinc-400">
                <span>Less</span>
                <span class="w-2.5 h-2.5 rounded-sm bg-zinc-100 dark:bg-zinc-800"></span>
                <span class="w-2.5 h-2.5 rounded-sm bg-emerald-200 dark:bg-emerald-950"></span>
                <span class="w-2.5 h-2.5 rounded-sm bg-emerald-400 dark:bg-emerald-700"></span>
                <span class="w-2.5 h-2.5 rounded-sm bg-emerald-600 dark:bg-emerald-500"></span>
                <span>More</span>
            </div>
        </div>

        <div class="overflow-x-auto pb-1 scrollbar-none">
            <div class="grid grid-flow-col grid-rows-7 gap-1 min-w-[620px]">
                <?php foreach ($daysList as $d): ?>
                    <?php 
                        $c = $d['count'];
                        $colorClass = 'bg-zinc-100 dark:bg-zinc-800';
                        if ($c >= 5) {
                            $colorClass = 'bg-emerald-600 dark:bg-emerald-500';
                        } elseif ($c >= 3) {
                            $colorClass = 'bg-emerald-400 dark:bg-emerald-700';
                        } elseif ($c >= 1) {
                            $colorClass = 'bg-emerald-200 dark:bg-emerald-950';
                        }
                    ?>
                    <div class="w-2.5 h-2.5 rounded-[2px] transition-transform hover:scale-125 cursor-pointer <?= $colorClass ?>" title="<?= e($d['date']) ?>: <?= $c ?> completed tasks"></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- 7-Day Velocity Chart -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-white flex items-center gap-1.5">
                <i data-lucide="bar-chart-2" class="w-3.5 h-3.5 text-zinc-500"></i>
                <span>7-day velocity</span>
            </h3>
            <span class="text-[11px] font-mono text-zinc-400">Trajectory</span>
        </div>

        <div class="grid grid-cols-7 gap-3 sm:gap-6 items-end h-32 pt-2">
            <?php foreach ($last7Days as $day): ?>
                <?php
                    $hPct = $maxVelocity > 0 ? (int)round(($day['count'] / $maxVelocity) * 100) : 0;
                    $hPct = max(8, $hPct);
                ?>
                <div class="flex flex-col items-center gap-1 h-full justify-end group">
                    <span class="text-[10px] font-mono font-medium text-zinc-600 dark:text-zinc-300 opacity-0 group-hover:opacity-100 transition-opacity">
                        <?= $day['count'] ?>
                    </span>
                    <div class="w-full max-w-[28px] rounded-t-md bg-zinc-700 dark:bg-zinc-200 transition-all duration-200 group-hover:bg-zinc-700 dark:group-hover:bg-zinc-200" style="height: <?= $hPct ?>%"></div>
                    <span class="text-[11px] font-medium text-zinc-400">
                        <?= $day['label'] ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
