<div class="w-full space-y-5 min-w-0">
    <!-- Header Area -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <span class="text-[10px] font-mono px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400 font-medium">
                    Evening plan
                </span>
                <span class="text-xs text-zinc-400 dark:text-zinc-500">Scheduled for <?= formatDate($tomorrow, 'l, F j') ?></span>
            </div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white mt-1">
                Plan Tomorrow
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Set up your day before shutting down to eliminate morning decision fatigue.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="index.php" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer flex items-center gap-1.5">
                <span>Done planning</span>
                <i data-lucide="check" class="w-3.5 h-3.5"></i>
            </a>
        </div>
    </div>

    <!-- Two Column Wizard Layout (Full Screen Width) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 w-full">
        <!-- Left Column: Source Candidates (7 cols) -->
        <div class="lg:col-span-7 space-y-5">
            <!-- Source 1: Active Projects (Borderless Card) -->
            <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
                <div class="flex items-center gap-2 text-xs font-semibold text-zinc-900 dark:text-white">
                    <i data-lucide="folder-kanban" class="w-4 h-4 text-zinc-500"></i>
                    <h3>Pick from active projects</h3>
                </div>

                <?php if (empty($activeProjects)): ?>
                    <div class="text-xs text-zinc-400 py-4 text-center">
                        No active projects currently in progress.
                    </div>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($activeProjects as $p): ?>
                            <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <h4 class="text-xs font-semibold text-zinc-900 dark:text-white">
                                        <?= e($p['name']) ?>
                                    </h4>
                                    <a href="project-detail.php?id=<?= urlencode($p['id']) ?>" class="text-[11px] text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-300">
                                        Details &rarr;
                                    </a>
                                </div>

                                <!-- Resume Next Action pointer -->
                                <?php if (!empty($p['resume_next_action'])): ?>
                                    <div class="flex items-center justify-between p-2.5 rounded-xl bg-white dark:bg-[#18181b] gap-2 shadow-2xs">
                                        <div class="min-w-0 flex-1">
                                            <div class="text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">
                                                Next action pointer
                                            </div>
                                            <div class="text-xs font-medium text-zinc-800 dark:text-zinc-200 truncate">
                                                <?= e($p['resume_next_action']) ?>
                                            </div>
                                        </div>
                                        <form action="actions.php?action=create_todo" method="POST" class="shrink-0">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="title" value="<?= e($p['resume_next_action']) ?>">
                                            <input type="hidden" name="target_date" value="<?= $tomorrow ?>">
                                            <input type="hidden" name="priority" value="high">
                                            <input type="hidden" name="project_id" value="<?= e($p['id']) ?>">
                                            <input type="hidden" name="redirect_to" value="plan-tomorrow.php">
                                            <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-2xs cursor-pointer">
                                                <i data-lucide="plus" class="w-3 h-3"></i>
                                                <span>Add</span>
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>

                                <!-- Pending Milestone Tasks -->
                                <?php if (!empty($projectTasks[$p['id']])): ?>
                                    <div class="space-y-1 pt-1">
                                        <div class="text-[10px] text-zinc-400 font-medium">Pending milestone tasks</div>
                                        <?php foreach ($projectTasks[$p['id']] as $pt): ?>
                                            <div class="flex items-center justify-between py-1 px-2 rounded-lg hover:bg-white/70 dark:hover:bg-[#18181b]/70 text-xs transition">
                                                <span class="text-zinc-700 dark:text-zinc-300 truncate mr-2 font-normal">
                                                    <?= e($pt['title']) ?>
                                                </span>
                                                <form action="actions.php?action=create_todo" method="POST" class="shrink-0">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="title" value="<?= e($pt['title']) ?>">
                                                    <input type="hidden" name="target_date" value="<?= $tomorrow ?>">
                                                    <input type="hidden" name="priority" value="medium">
                                                    <input type="hidden" name="project_id" value="<?= e($p['id']) ?>">
                                                    <input type="hidden" name="redirect_to" value="plan-tomorrow.php">
                                                    <button type="submit" class="w-6 h-6 rounded-md text-zinc-400 hover:text-zinc-900 dark:hover:text-white flex items-center justify-center cursor-pointer">
                                                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Source 2: Learning Roadmaps (Borderless Card) -->
            <?php if (!empty($candidateLearnings)): ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
                    <div class="flex items-center gap-2 text-xs font-semibold text-zinc-900 dark:text-white">
                        <i data-lucide="graduation-cap" class="w-4 h-4 text-zinc-500"></i>
                        <h3>Continue learning roadmaps</h3>
                    </div>

                    <div class="space-y-2">
                        <?php foreach ($candidateLearnings as $cl): ?>
                            <div class="flex items-center justify-between p-3 rounded-xl bg-zinc-50 dark:bg-[#202023] gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="text-xs font-semibold text-zinc-900 dark:text-white truncate">
                                        <?= e($cl['title']) ?>
                                    </div>
                                    <div class="text-[11px] text-zinc-400 truncate">
                                        <?= e($cl['current_resource'] ?? $cl['current_topic'] ?? 'Active Study') ?>
                                    </div>
                                </div>
                                <form action="actions.php?action=create_todo" method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="title" value="Study <?= e($cl['title']) ?>: <?= e($cl['current_resource'] ?? $cl['current_topic'] ?? 'Next Module') ?>">
                                    <input type="hidden" name="target_date" value="<?= $tomorrow ?>">
                                    <input type="hidden" name="priority" value="medium">
                                    <input type="hidden" name="redirect_to" value="plan-tomorrow.php">
                                    <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-2xs cursor-pointer">
                                        <i data-lucide="plus" class="w-3 h-3"></i>
                                        <span>Add</span>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Source 3: Readings (Borderless Card) -->
            <?php if (!empty($candidateReadings)): ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
                    <div class="flex items-center gap-2 text-xs font-semibold text-zinc-900 dark:text-white">
                        <i data-lucide="book-open" class="w-4 h-4 text-zinc-500"></i>
                        <h3>Readings &amp; chapters</h3>
                    </div>

                    <div class="space-y-2">
                        <?php foreach ($candidateReadings as $cr): ?>
                            <div class="flex items-center justify-between p-3 rounded-xl bg-zinc-50 dark:bg-[#202023] gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="text-xs font-semibold text-zinc-900 dark:text-white truncate">
                                        <?= e($cr['title']) ?>
                                    </div>
                                    <div class="text-[11px] text-zinc-400 truncate">
                                        <?= e($cr['next_reading_goal'] ?? 'Continue from page ' . $cr['current_page']) ?>
                                    </div>
                                </div>
                                <form action="actions.php?action=create_todo" method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="title" value="Read <?= e($cr['title']) ?> (<?= e($cr['next_reading_goal'] ?? 'Next Chapter') ?>)">
                                    <input type="hidden" name="target_date" value="<?= $tomorrow ?>">
                                    <input type="hidden" name="priority" value="medium">
                                    <input type="hidden" name="redirect_to" value="plan-tomorrow.php">
                                    <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-2xs cursor-pointer">
                                        <i data-lucide="plus" class="w-3 h-3"></i>
                                        <span>Add</span>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Right Column: Tomorrow's Agenda Plan (5 cols) (Borderless Card) -->
        <div class="lg:col-span-5 space-y-5">
            <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4 sticky top-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <i data-lucide="calendar-check" class="w-4 h-4 text-emerald-500"></i>
                        <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Tomorrow's Agenda</h3>
                    </div>
                    <span class="text-xs font-mono font-medium px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400">
                        <?= count($tomorrowTodos) ?> items
                    </span>
                </div>

                <!-- Custom Quick Add Input (Borderless) -->
                <form action="actions.php?action=create_todo" method="POST" class="space-y-2">
                    <?= csrfField() ?>
                    <input type="hidden" name="target_date" value="<?= $tomorrow ?>">
                    <input type="hidden" name="redirect_to" value="plan-tomorrow.php">
                    <div class="flex items-center gap-2">
                        <input type="text" name="title" required placeholder="+ Custom item for tomorrow..." class="flex-1 px-3.5 py-2 rounded-xl border-0 bg-zinc-100/70 dark:bg-[#202023] text-zinc-900 dark:text-zinc-100 text-xs focus:outline-none focus:bg-zinc-100 dark:focus:bg-[#202023] transition-colors">
                        <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                            Add
                        </button>
                    </div>
                </form>

                <!-- Tomorrow's Tasks List -->
                <div class="space-y-1 max-h-[480px] overflow-y-auto pr-1 divide-y divide-zinc-100/60 dark:divide-zinc-800/40">
                    <?php if (empty($tomorrowTodos)): ?>
                        <div class="text-center py-10 space-y-2">
                            <div class="w-8 h-8 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                                <i data-lucide="sparkles" class="w-4 h-4"></i>
                            </div>
                            <div class="text-xs text-zinc-400">
                                Click <span class="font-medium text-zinc-700 dark:text-zinc-300">+ Add</span> on items from the left or enter a custom task above.
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($tomorrowTodos as $t): ?>
                            <div class="group flex items-center justify-between py-2 px-2 rounded-xl hover:bg-zinc-50 dark:hover:bg-zinc-800/30 transition-colors">
                                <div class="min-w-0 flex-1 space-y-0.5 pr-2">
                                    <div class="text-xs font-medium text-zinc-800 dark:text-zinc-200 truncate">
                                        <?= e($t['title']) ?>
                                    </div>
                                    <div class="flex items-center gap-2 text-[10px] text-zinc-400">
                                        <?php if (!empty($t['project_name'])): ?>
                                            <span><?= e($t['project_name']) ?></span>
                                        <?php endif; ?>
                                        <?php if ($t['priority'] === 'high'): ?>
                                            <span class="text-rose-600 font-semibold font-mono">high</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <form action="actions.php?action=delete_todo" method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($t['id']) ?>">
                                    <input type="hidden" name="redirect_to" value="plan-tomorrow.php">
                                    <button type="submit" class="w-6 h-6 rounded-md text-zinc-400 hover:text-rose-500 transition opacity-0 group-hover:opacity-100 flex items-center justify-center cursor-pointer">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Footer Summary -->
                <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800/60 flex items-center justify-between">
                    <span class="text-xs text-zinc-400">All set for tomorrow?</span>
                    <a href="index.php" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                        Confirm &amp; relax
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
