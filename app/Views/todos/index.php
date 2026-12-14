<div class="w-full space-y-5 min-w-0">
    <!-- Header & Date Navigator -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                <?= $isOverdueFilter ? 'Overdue Tasks' : 'Daily Tasks' ?>
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                <?= $isOverdueFilter ? 'Tasks from past days awaiting action' : formatDate($selectedDate, 'l, F j, Y') ?>
            </p>
        </div>

        <!-- Date Navigator Pills (Borderless) -->
        <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] shadow-card overflow-x-auto self-start sm:self-auto">
            <a href="todos.php?date=<?= $yesterday ?>" class="px-3 py-1.5 rounded-xl text-xs transition-all shrink-0 <?= (!$isOverdueFilter && $selectedDate === $yesterday) ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 font-medium' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                Yesterday
            </a>
            <a href="todos.php?date=<?= $today ?>" class="px-3 py-1.5 rounded-xl text-xs transition-all shrink-0 <?= (!$isOverdueFilter && $selectedDate === $today) ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 font-medium' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                Today
            </a>
            <a href="todos.php?date=<?= $tomorrow ?>" class="px-3 py-1.5 rounded-xl text-xs transition-all shrink-0 <?= (!$isOverdueFilter && $selectedDate === $tomorrow) ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 font-medium' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                Tomorrow
            </a>

            <!-- Custom Date Selector -->
            <form action="todos.php" method="GET" class="inline-flex items-center pl-1 border-l border-zinc-100 dark:border-zinc-800">
                <input type="date" name="date" value="<?= e($selectedDate) ?>" onchange="this.form.submit()" class="text-xs font-mono px-2 py-1 bg-transparent text-zinc-700 dark:text-zinc-300 focus:outline-none cursor-pointer">
            </form>
        </div>
    </div>

    <!-- Progress Overview (Borderless) -->
    <?php if (!$isOverdueFilter && $totalCount > 0): ?>
        <div class="p-4 rounded-2xl bg-white dark:bg-[#18181b] shadow-card flex items-center justify-between gap-4">
            <div class="flex-1 space-y-1.5">
                <div class="flex justify-between text-xs font-mono text-zinc-400 dark:text-zinc-500">
                    <span><?= $completedCount ?> / <?= $totalCount ?> completed</span>
                    <span class="font-semibold text-zinc-800 dark:text-zinc-200"><?= $completionRate ?>%</span>
                </div>
                <div class="w-full bg-zinc-100 dark:bg-zinc-800 h-1.5 rounded-full overflow-hidden">
                    <div class="bg-zinc-700 dark:bg-zinc-200 h-1.5 rounded-full transition-all duration-300" style="width: <?= $completionRate ?>%"></div>
                </div>
            </div>
            <?php if ($completionRate === 100): ?>
                <div class="flex items-center gap-1.5 text-xs font-medium text-emerald-600 dark:text-emerald-400 px-2.5 py-1 rounded-xl bg-emerald-500/10">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                    <span>All done!</span>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Overdue Bulk Action Bar (Borderless) -->
    <?php if ($isOverdueFilter && !empty($todos)): ?>
        <div class="p-3.5 rounded-2xl bg-amber-500/10 flex items-center justify-between gap-3 shadow-xs">
            <div class="text-xs text-amber-900 dark:text-amber-200 font-medium">
                <?= count($todos) ?> overdue tasks pending
            </div>
            <div class="flex items-center gap-2">
                <form action="actions.php?action=carry_forward_todos" method="POST">
                    <?= csrfField() ?>
                    <button type="submit" class="px-3 py-1 rounded-lg text-xs font-medium bg-amber-600 text-white hover:bg-amber-700 transition cursor-pointer">
                        Carry all to today
                    </button>
                </form>
                <form action="actions.php?action=skip_todos" method="POST" onsubmit="return confirm('Clear all overdue tasks?');">
                    <?= csrfField() ?>
                    <button type="submit" class="px-2 py-1 rounded-lg text-xs font-medium text-amber-800 dark:text-amber-300 hover:bg-amber-500/20 transition cursor-pointer">
                        Clear all
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- Inline Quick Add Task (Borderless Card) -->
    <?php if (!$isOverdueFilter): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-4 sm:p-5">
            <form action="actions.php?action=create_todo" method="POST" class="space-y-3">
                <?= csrfField() ?>
                <input type="hidden" name="target_date" value="<?= e($selectedDate) ?>">
                <input type="hidden" name="redirect_to" value="todos.php?date=<?= urlencode($selectedDate) ?>">

                <div class="flex items-center gap-2">
                    <input type="text" name="title" required placeholder="+ Next specific action..." class="flex-1 px-3.5 py-2 rounded-xl border-0 bg-zinc-100/70 dark:bg-[#202023] text-zinc-900 dark:text-zinc-100 text-xs focus:outline-none focus:bg-zinc-100 dark:focus:bg-[#202023] transition-colors">
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                        Add task
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-3 text-xs text-zinc-500">
                    <?php if (hasFeature($user, 'projects')): ?>
                        <div class="flex items-center gap-1.5">
                            <i data-lucide="folder" class="w-3.5 h-3.5 text-zinc-400"></i>
                            <select name="project_id" class="px-2.5 py-1 rounded-lg border-0 bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-700 dark:text-zinc-300 focus:outline-none">
                                <option value="">No project</option>
                                <?php foreach ($activeProjects as $p): ?>
                                    <option value="<?= e($p['id']) ?>"><?= e($p['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="flex items-center gap-1.5">
                        <i data-lucide="flag" class="w-3.5 h-3.5 text-zinc-400"></i>
                        <select name="priority" class="px-2.5 py-1 rounded-lg border-0 bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-700 dark:text-zinc-300 focus:outline-none">
                            <option value="medium">Normal priority</option>
                            <option value="high">High priority</option>
                            <option value="low">Low priority</option>
                        </select>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Tasks List Container (Borderless Card) -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card overflow-hidden">
        <?php if (empty($todos)): ?>
            <div class="p-10 text-center space-y-2">
                <div class="w-8 h-8 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                    <i data-lucide="check-circle" class="w-4 h-4"></i>
                </div>
                <h3 class="text-xs font-semibold text-zinc-900 dark:text-white">
                    <?= $isOverdueFilter ? 'No overdue tasks' : 'No tasks scheduled' ?>
                </h3>
                <p class="text-xs text-zinc-400 max-w-sm mx-auto">
                    <?= $isOverdueFilter ? 'You have caught up on all past items.' : 'Add your tasks above or plan tomorrow evening.' ?>
                </p>
            </div>
        <?php else: ?>
            <div class="divide-y divide-zinc-100/60 dark:divide-zinc-800/40">
                <?php foreach ($todos as $todo): ?>
                    <div class="group flex items-center justify-between p-3.5 sm:px-4 hover:bg-zinc-50 dark:hover:bg-zinc-800/30 transition-colors">
                        <div class="flex items-start gap-3 min-w-0 flex-1 pr-3">
                            <!-- Checkbox Form -->
                            <form action="actions.php?action=toggle_todo" method="POST" class="mt-0.5">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($todo['id']) ?>">
                                <input type="hidden" name="completed" value="<?= $todo['completed'] ? '0' : '1' ?>">
                                <input type="hidden" name="redirect_to" value="todos.php?date=<?= urlencode($selectedDate) ?><?= $isOverdueFilter ? '&filter=overdue' : '' ?>">
                                <button type="submit" class="w-4 h-4 rounded-md flex items-center justify-center transition cursor-pointer active:scale-90 <?= $todo['completed'] ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900' : 'border border-zinc-300 dark:border-zinc-600 hover:border-zinc-500' ?>">
                                    <?php if ($todo['completed']): ?>
                                        <i data-lucide="check" class="w-2.5 h-2.5"></i>
                                    <?php endif; ?>
                                </button>
                            </form>

                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="text-xs <?= $todo['completed'] ? 'line-through text-zinc-400 dark:text-zinc-500' : 'text-zinc-800 dark:text-zinc-200 font-medium' ?>">
                                    <?= e($todo['title']) ?>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 text-[10px] text-zinc-400">
                                    <?php if (!empty($todo['project_name'])): ?>
                                        <span class="inline-flex items-center gap-1 font-medium text-zinc-600 dark:text-zinc-400">
                                            <i data-lucide="folder" class="w-3 h-3"></i>
                                            <?= e($todo['project_name']) ?>
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($todo['priority'] === 'high'): ?>
                                        <span class="px-1.5 py-0.5 rounded font-mono font-semibold bg-rose-500/10 text-rose-600 dark:text-rose-400">
                                            high
                                        </span>
                                    <?php elseif ($todo['priority'] === 'low'): ?>
                                        <span class="px-1.5 py-0.5 rounded font-mono text-zinc-400 bg-zinc-100 dark:bg-zinc-800">
                                            low
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($isOverdueFilter): ?>
                                        <span class="text-rose-600 font-mono font-medium">
                                            Due <?= formatDate($todo['target_date'], 'M j') ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($todo['notes'])): ?>
                                    <div class="text-xs text-zinc-400 pt-0.5">
                                        <?= e($todo['notes']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Actions Toolbar -->
                        <div class="flex items-center gap-1.5 shrink-0">
                            <?php if ($isOverdueFilter): ?>
                                <form action="actions.php?action=create_todo" method="POST" class="inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="title" value="<?= e($todo['title']) ?>">
                                    <input type="hidden" name="target_date" value="<?= $today ?>">
                                    <input type="hidden" name="priority" value="<?= e($todo['priority']) ?>">
                                    <input type="hidden" name="project_id" value="<?= e($todo['project_id']) ?>">
                                    <input type="hidden" name="redirect_to" value="todos.php?filter=overdue">
                                    <button type="submit" title="Carry to Today" class="px-2.5 py-1 rounded-lg text-xs font-medium bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700 active:scale-95 cursor-pointer">
                                        Move to today
                                    </button>
                                </form>
                            <?php endif; ?>

                            <form action="actions.php?action=delete_todo" method="POST" onsubmit="return confirm('Delete this task?');">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($todo['id']) ?>">
                                <input type="hidden" name="redirect_to" value="todos.php?date=<?= urlencode($selectedDate) ?><?= $isOverdueFilter ? '&filter=overdue' : '' ?>">
                                <button type="submit" class="w-6 h-6 rounded-md text-zinc-400 hover:text-rose-500 flex items-center justify-center cursor-pointer opacity-0 group-hover:opacity-100 transition-opacity">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
