<div class="w-full space-y-5 min-w-0">
    <!-- Breadcrumb & Top Bar -->
    <div class="flex items-center justify-between">
        <a href="projects.php" class="inline-flex items-center gap-1.5 text-xs font-medium text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white transition">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
            <span>Projects</span>
        </a>
        <div class="flex items-center gap-2">
            <button type="button" onclick="openEditProjectModal()" class="px-3 py-1.5 rounded-xl text-xs font-medium bg-white dark:bg-[#18181b] shadow-card text-zinc-700 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white transition cursor-pointer">
                Edit project
            </button>
            <button type="button" onclick="openLogSessionModal('<?= e($project['id']) ?>')" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                <i data-lucide="history" class="w-3.5 h-3.5"></i>
                <span>Log session</span>
            </button>
        </div>
    </div>

    <!-- Project Header Card (Borderless Card) -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
            <div class="space-y-1.5">
                <div class="flex items-center gap-2 flex-wrap">
                    <?php
                        $pScope = $project['project_scope'] ?? 'personal';
                        $scopeLabels = ['personal' => 'My Own', 'freelance' => 'Freelance', 'company' => 'Company'];
                        $scopeText = ($scopeLabels[$pScope] ?? 'My Own') . (!empty($project['client_name']) ? ' · ' . $project['client_name'] : '');
                    ?>
                    <span class="text-[10px] font-mono font-medium px-2 py-0.5 rounded-full <?= $pScope === 'freelance' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300' ?>">
                        <?= e($scopeText) ?>
                    </span>
                    <span class="text-[10px] font-mono font-medium px-2 py-0.5 rounded-full <?= $project['status'] === 'in_progress' ? 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-500' ?>">
                        <?= str_replace('_', ' ', e($project['status'])) ?>
                    </span>
                    <?php if (($project['project_type'] ?? 'software') === 'hardware'): ?>
                        <span class="text-[10px] font-mono font-semibold px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 flex items-center gap-1">
                            <i data-lucide="cpu" class="w-3 h-3"></i> Hardware
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($project['category'])): ?>
                        <span class="text-xs text-zinc-300 dark:text-zinc-600">&middot;</span>
                        <span class="text-xs text-zinc-400"><?= e($project['category']) ?></span>
                    <?php endif; ?>
                </div>
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                    <?= e($project['name']) ?>
                </h1>
                <?php if (!empty($project['description'])): ?>
                    <p class="text-xs text-zinc-400 max-w-2xl leading-relaxed">
                        <?= e($project['description']) ?>
                    </p>
                <?php endif; ?>
            </div>

            <!-- Progress metric (Borderless Inset) -->
            <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] min-w-[140px] space-y-1.5">
                <div class="text-[10px] text-zinc-400">Progress</div>
                <div class="text-base font-semibold font-mono text-zinc-900 dark:text-white"><?= $completedTasksCount ?> / <?= $totalTasksCount ?></div>
                <div class="w-full bg-zinc-200 dark:bg-zinc-700 h-1.5 rounded-full overflow-hidden">
                    <div class="bg-zinc-700 dark:bg-zinc-200 h-1.5 rounded-full" style="width: <?= $completionRate ?>%"></div>
                </div>
            </div>
        </div>

        <!-- Next Action Pointer Inset (Borderless) -->
        <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-1">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-1.5 text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                    <i data-lucide="compass" class="w-3.5 h-3.5"></i>
                    <span>Next action pointer</span>
                </div>
                <button type="button" onclick="openEditProjectModal()" class="text-[11px] text-zinc-400 hover:text-zinc-800 dark:hover:text-white underline cursor-pointer">
                    Edit pointer
                </button>
            </div>
            <p class="text-xs sm:text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                <?= e($project['resume_next_action'] ?: 'No next action set. Edit project to declare what to resume next.') ?>
            </p>
            <?php if (!empty($project['continuity_notes'])): ?>
                <div class="text-xs text-zinc-400 pt-1 border-t border-zinc-200/50 dark:border-zinc-800/50">
                    <strong class="font-medium text-zinc-600 dark:text-zinc-300">Context:</strong> <?= e($project['continuity_notes']) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Hardware Parts & Collecting List -->
    <div id="hardware-parts-section" class="<?= $isHardwareProject ? '' : 'hidden ' ?>space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white flex items-center gap-2">
                <i data-lucide="cpu" class="w-4 h-4 text-amber-500"></i>
                <span>Collecting Parts &amp; Components</span>
                <span class="text-[11px] font-mono px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300">
                    <?= $partsStats['collected'] ?>/<?= count($parts) ?> collected
                </span>
            </h2>
            <div class="flex items-center gap-2 text-[11px] font-mono text-zinc-400">
                <span><?= $partsStats['needed'] ?> needed</span>
                <span>&middot;</span>
                <span><?= $partsStats['ordered'] ?> ordered</span>
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 space-y-3">
            <?php if (empty($parts)): ?>
                <div class="text-xs text-zinc-400 py-2">
                    No hardware components listed yet. Add sensors, microcontrollers, cables, or tools below to track what you still need to collect.
                </div>
            <?php else: ?>
                <div class="divide-y divide-zinc-100/70 dark:divide-zinc-800/50">
                    <?php foreach ($parts as $pt): ?>
                        <?php
                            $stBadge = match ($pt['status']) {
                                'collected' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
                                'ordered' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
                                default => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                            };
                        ?>
                        <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-300 shrink-0">
                                    &times;<?= (int)$pt['quantity'] ?>
                                </span>
                                <span class="text-xs font-medium truncate <?= $pt['status'] === 'collected' ? 'line-through text-zinc-400' : 'text-zinc-900 dark:text-white' ?>">
                                    <?= e($pt['name']) ?>
                                </span>
                                <?php if (!empty($pt['price'])): ?>
                                    <span class="text-[11px] font-mono text-zinc-400 shrink-0"><?= e($pt['price']) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($pt['url'])): ?>
                                    <a href="<?= e($pt['url']) ?>" target="_blank" rel="noopener" class="text-zinc-400 hover:text-zinc-900 dark:hover:text-white shrink-0" title="Part link">
                                        <i data-lucide="external-link" class="w-3 h-3"></i>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <div class="flex items-center gap-2 self-end sm:self-auto shrink-0">
                                <form action="actions.php?action=update_part_status" method="POST" class="inline-flex items-center">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($pt['id']) ?>">
                                    <input type="hidden" name="redirect_to" value="project-detail.php?id=<?= urlencode($projectId) ?>">
                                    <select name="status" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()" class="px-2.5 py-1 rounded-lg text-[11px] font-mono font-medium border-0 focus:outline-none cursor-pointer <?= $stBadge ?>">
                                        <option value="needed" <?= $pt['status'] === 'needed' ? 'selected' : '' ?>>Needed</option>
                                        <option value="ordered" <?= $pt['status'] === 'ordered' ? 'selected' : '' ?>>Ordered</option>
                                        <option value="collected" <?= $pt['status'] === 'collected' ? 'selected' : '' ?>>Collected</option>
                                    </select>
                                </form>

                                <form action="actions.php?action=delete_project_part" method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($pt['id']) ?>">
                                    <input type="hidden" name="redirect_to" value="project-detail.php?id=<?= urlencode($projectId) ?>">
                                    <button type="submit" class="w-6 h-6 rounded-md text-zinc-400 hover:text-rose-500 flex items-center justify-center cursor-pointer transition" title="Remove part">
                                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Inline Add Hardware Part Form -->
            <form action="actions.php?action=create_project_part" method="POST" class="pt-3 border-t border-zinc-100 dark:border-zinc-800/60 grid grid-cols-1 sm:grid-cols-12 gap-2">
                <?= csrfField() ?>
                <input type="hidden" name="project_id" value="<?= e($projectId) ?>">
                <input type="hidden" name="redirect_to" value="project-detail.php?id=<?= urlencode($projectId) ?>">

                <input type="text" name="name" required placeholder="+ Part name (e.g. ESP32-S3, LiPo 3.7V, Ultrasonic sensor)" class="sm:col-span-5 px-3 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white border-0 focus:outline-none">
                <input type="number" name="quantity" value="1" min="1" placeholder="Qty" class="sm:col-span-1 px-2.5 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-center text-zinc-900 dark:text-white border-0 focus:outline-none">
                <input type="text" name="price" placeholder="Cost (opt)" class="sm:col-span-2 px-2.5 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white border-0 focus:outline-none">
                <select name="status" class="sm:col-span-2 px-2.5 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-200 border-0 focus:outline-none">
                    <option value="needed">Needed</option>
                    <option value="ordered">Ordered</option>
                    <option value="collected">Collected</option>
                </select>
                <button type="submit" class="sm:col-span-2 px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 cursor-pointer">
                    Add part
                </button>
            </form>
        </div>
    </div>

    <?php if (!$isHardwareProject): ?>
        <div class="flex justify-end">
            <button type="button" onclick="document.getElementById('hardware-parts-section').classList.remove('hidden'); this.parentElement.classList.add('hidden');" class="inline-flex items-center gap-1.5 text-xs text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 transition cursor-pointer">
                <i data-lucide="cpu" class="w-3.5 h-3.5"></i>
                <span>+ Track hardware parts for this project</span>
            </button>
        </div>
    <?php endif; ?>

    <!-- Milestones and Tasks Section -->
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white flex items-center gap-2">
                <i data-lucide="milestone" class="w-4 h-4 text-zinc-500"></i>
                <span>Milestones &amp; Tasks</span>
            </h2>
            <button type="button" onclick="openAddMilestoneModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-medium bg-white dark:bg-[#18181b] shadow-card text-zinc-700 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white transition cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Add milestone</span>
            </button>
        </div>

        <?php if (empty($milestones)): ?>
            <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-8 text-center space-y-3">
                <div class="text-xs text-zinc-400">
                    No milestones defined yet. Break this project down into target phases.
                </div>
                <button type="button" onclick="openAddMilestoneModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                    Create first milestone
                </button>
            </div>
        <?php else: ?>
            <div class="space-y-4">
                <?php foreach ($milestones as $m): ?>
                    <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 space-y-3">
                        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-2.5">
                            <div>
                                <h3 class="text-xs sm:text-sm font-semibold text-zinc-900 dark:text-white">
                                    <?= e($m['title']) ?>
                                </h3>
                                <?php if (!empty($m['description'])): ?>
                                    <p class="text-xs text-zinc-400"><?= e($m['description']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="flex items-center gap-2">
                                <?php if (!empty($m['target_date'])): ?>
                                    <span class="text-[11px] font-mono text-zinc-400 flex items-center gap-1">
                                        <i data-lucide="calendar" class="w-3 h-3"></i>
                                        <?= formatDate($m['target_date'], 'M j') ?>
                                    </span>
                                <?php endif; ?>
                                <form action="actions.php?action=delete_milestone" method="POST" onsubmit="return confirm('Delete this milestone and its tasks?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($m['id']) ?>">
                                    <input type="hidden" name="redirect_to" value="project-detail.php?id=<?= urlencode($projectId) ?>">
                                    <button type="submit" class="w-6 h-6 rounded-md text-zinc-400 hover:text-rose-500 flex items-center justify-center cursor-pointer">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- Milestone Tasks Checklist (Borderless Rows) -->
                        <div class="space-y-1 divide-y divide-zinc-100/60 dark:divide-zinc-800/40">
                            <?php $tasks = $milestoneTasks[$m['id']] ?? []; ?>
                            <?php foreach ($tasks as $task): ?>
                                <div class="flex items-center justify-between py-2 px-2 rounded-xl hover:bg-zinc-50 dark:hover:bg-zinc-800/30 transition group">
                                    <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                        <form action="actions.php?action=toggle_task" method="POST">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="id" value="<?= e($task['id']) ?>">
                                            <input type="hidden" name="completed" value="<?= $task['completed'] ? '0' : '1' ?>">
                                            <input type="hidden" name="redirect_to" value="project-detail.php?id=<?= urlencode($projectId) ?>">
                                            <button type="submit" class="w-4 h-4 rounded-md flex items-center justify-center transition cursor-pointer active:scale-90 <?= $task['completed'] ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900' : 'border border-zinc-300 dark:border-zinc-600 hover:border-zinc-500' ?>">
                                                <?php if ($task['completed']): ?>
                                                    <i data-lucide="check" class="w-2.5 h-2.5"></i>
                                                <?php endif; ?>
                                            </button>
                                        </form>
                                        <span class="text-xs truncate <?= $task['completed'] ? 'line-through text-zinc-400 dark:text-zinc-500' : 'text-zinc-800 dark:text-zinc-200 font-medium' ?>">
                                            <?= e($task['title']) ?>
                                        </span>
                                    </div>

                                    <form action="actions.php?action=delete_task" method="POST">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= e($task['id']) ?>">
                                        <input type="hidden" name="redirect_to" value="project-detail.php?id=<?= urlencode($projectId) ?>">
                                        <button type="submit" class="w-6 h-6 rounded-md text-zinc-400 hover:text-rose-500 opacity-0 group-hover:opacity-100 transition cursor-pointer flex items-center justify-center">
                                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>

                            <!-- Inline Add Task for Milestone (Borderless Input) -->
                            <form action="actions.php?action=create_task" method="POST" class="flex items-center gap-2 pt-2">
                                <?= csrfField() ?>
                                <input type="hidden" name="milestone_id" value="<?= e($m['id']) ?>">
                                <input type="hidden" name="redirect_to" value="project-detail.php?id=<?= urlencode($projectId) ?>">
                                <input type="text" name="title" required placeholder="+ Add task to milestone..." class="flex-1 px-3 py-1.5 rounded-xl border-0 bg-zinc-100/70 dark:bg-[#202023] text-zinc-900 dark:text-zinc-100 text-xs focus:outline-none focus:bg-zinc-100 dark:focus:bg-[#202023] transition-colors">
                                <button type="submit" class="px-3.5 py-1.5 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                                    Add
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Work Session History -->
    <div class="space-y-4">
        <h2 class="text-sm font-semibold text-zinc-900 dark:text-white flex items-center gap-2">
            <i data-lucide="history" class="w-4 h-4 text-zinc-500"></i>
            <span>Session History</span>
        </h2>

        <?php if (empty($sessions)): ?>
            <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-8 text-center text-xs text-zinc-400">
                No work sessions logged yet for this project. Click "Log session" to record your progress.
            </div>
        <?php else: ?>
            <div class="space-y-2.5">
                <?php foreach ($sessions as $i => $s): ?>
                    <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-4 space-y-1.5">
                        <div class="flex items-center justify-between text-xs text-zinc-400">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-zinc-700 dark:text-zinc-300 font-mono text-[11px]"><?= formatDate($s['created_at'], 'M j, Y &middot; g:i A') ?></span>
                                <?php if ($i === 0): ?>
                                    <span class="text-[9px] font-mono px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400">latest</span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($s['duration_minutes'])): ?>
                                <span class="font-mono text-[11px] text-zinc-400"><?= $s['duration_minutes'] ?>m</span>
                            <?php endif; ?>
                        </div>

                        <p class="text-xs text-zinc-800 dark:text-zinc-200 font-normal leading-relaxed">
                            <?= e($s['summary']) ?>
                        </p>

                        <?php if (!empty($s['next_action'])): ?>
                            <div class="text-[11px] text-zinc-500 flex items-center gap-1.5 pt-0.5">
                                <i data-lucide="arrow-right-circle" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                                <span>Left off at: <strong class="font-medium text-zinc-700 dark:text-zinc-300"><?= e($s['next_action']) ?></strong></span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Edit Project Modal (Borderless Dialog) -->
<div id="edit-project-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeEditProjectModal()">
    <div class="relative w-full max-w-lg rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Edit project</h3>
            <button type="button" onclick="closeEditProjectModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="update-project-form" action="actions.php?action=update_project" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= e($project['id']) ?>">
            <input type="hidden" name="redirect_to" value="project-detail.php?id=<?= urlencode($projectId) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Project name</label>
                <input type="text" name="name" value="<?= e($project['name']) ?>" required class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Ownership</label>
                    <select name="project_scope" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="personal" <?= ($project['project_scope'] ?? 'personal') === 'personal' ? 'selected' : '' ?>>My Own Project</option>
                        <option value="freelance" <?= ($project['project_scope'] ?? 'personal') === 'freelance' ? 'selected' : '' ?>>Freelance / Client</option>
                        <option value="company" <?= ($project['project_scope'] ?? 'personal') === 'company' ? 'selected' : '' ?>>Company / Work</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Client / Company (opt)</label>
                    <input type="text" name="client_name" value="<?= e($project['client_name'] ?? '') ?>" placeholder="Client or org name" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Type</label>
                    <select name="project_type" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="software" <?= ($project['project_type'] ?? 'software') === 'software' ? 'selected' : '' ?>>Software</option>
                        <option value="hardware" <?= ($project['project_type'] ?? 'software') === 'hardware' ? 'selected' : '' ?>>Hardware Build</option>
                        <option value="research" <?= ($project['project_type'] ?? 'software') === 'research' ? 'selected' : '' ?>>Research</option>
                        <option value="other" <?= ($project['project_type'] ?? 'software') === 'other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Status</label>
                    <select name="status" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="in_progress" <?= $project['status'] === 'in_progress' ? 'selected' : '' ?>>In progress</option>
                        <option value="completed" <?= $project['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="on_hold" <?= $project['status'] === 'on_hold' ? 'selected' : '' ?>>On hold</option>
                        <option value="archived" <?= $project['status'] === 'archived' ? 'selected' : '' ?>>Archived</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Priority</label>
                    <select name="priority" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="high" <?= $project['priority'] === 'high' ? 'selected' : '' ?>>High</option>
                        <option value="medium" <?= $project['priority'] === 'medium' ? 'selected' : '' ?>>Medium</option>
                        <option value="low" <?= $project['priority'] === 'low' ? 'selected' : '' ?>>Low</option>
                    </select>
                </div>
            </div>
            <input type="hidden" name="category" value="<?= e($project['category'] ?? '') ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Next action pointer</label>
                <input type="text" name="resume_next_action" value="<?= e($project['resume_next_action'] ?? '') ?>" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Continuity notes</label>
                <textarea name="continuity_notes" rows="2" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"><?= e($project['continuity_notes'] ?? '') ?></textarea>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Description</label>
                <textarea name="description" rows="2" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"><?= e($project['description'] ?? '') ?></textarea>
            </div>
        </form>

        <div class="flex items-center justify-between pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
            <form action="actions.php?action=delete_project" method="POST" onsubmit="return confirm('Permanently delete project and all associated tasks?');">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= e($project['id']) ?>">
                <button type="submit" class="text-xs text-rose-600 hover:underline cursor-pointer">
                    Delete project
                </button>
            </form>
            <div class="flex items-center gap-2">
                <button type="button" onclick="closeEditProjectModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-600 cursor-pointer">
                    Cancel
                </button>
                <button type="submit" form="update-project-form" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 shadow-xs cursor-pointer">
                    Save changes
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Add Milestone Modal (Borderless Dialog) -->
<div id="add-milestone-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeAddMilestoneModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Add milestone</h3>
            <button type="button" onclick="closeAddMilestoneModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=create_milestone" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="project_id" value="<?= e($projectId) ?>">
            <input type="hidden" name="redirect_to" value="project-detail.php?id=<?= urlencode($projectId) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Milestone title</label>
                <input type="text" name="title" required placeholder="e.g. Phase 1: Core Architecture" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Target date</label>
                <input type="date" name="target_date" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Description (optional)</label>
                <textarea name="description" rows="2" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeAddMilestoneModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-600 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 shadow-xs cursor-pointer">Add milestone</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openEditProjectModal() {
        document.getElementById('edit-project-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeEditProjectModal() {
        document.getElementById('edit-project-modal').classList.add('hidden');
    }
    function openAddMilestoneModal() {
        document.getElementById('add-milestone-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeAddMilestoneModal() {
        document.getElementById('add-milestone-modal').classList.add('hidden');
    }
</script>
