<div class="w-full space-y-5 min-w-0">
    <!-- Header with Action -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Projects
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Manage milestones, track continuity pointers, and log focused work sessions.
            </p>
        </div>
        <button type="button" onclick="openCreateProjectModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>New project</span>
        </button>
    </div>

    <!-- Scope & Status Filters (Borderless) -->
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] shadow-card overflow-x-auto">
            <?php
                $scopeTabs = [
                    'all' => 'All',
                    'personal' => 'My Own',
                    'freelance' => 'Freelance',
                    'company' => 'Company',
                ];
            ?>
            <?php foreach ($scopeTabs as $sKey => $sLabel): ?>
                <?php $isScopeActive = ($scopeFilter === $sKey); ?>
                <a href="projects.php?scope=<?= $sKey ?>&status=<?= urlencode($statusFilter) ?>"
                   class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $isScopeActive ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900 shadow-2xs' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                    <?= $sLabel ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] shadow-card overflow-x-auto">
            <?php
                $tabs = [
                    'all' => 'All statuses',
                    'in_progress' => 'In progress',
                    'completed' => 'Completed',
                    'on_hold' => 'On hold'
                ];
            ?>
            <?php foreach ($tabs as $key => $label): ?>
                <?php $isActive = ($statusFilter === $key); ?>
                <a href="projects.php?scope=<?= urlencode($scopeFilter) ?>&status=<?= $key ?>"
                   class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $isActive ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900 shadow-2xs' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                    <?= $label ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Projects Grid (Borderless Cards) -->
    <?php if (empty($projects)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-10 text-center space-y-3">
            <div class="w-8 h-8 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                <i data-lucide="folder" class="w-4 h-4"></i>
            </div>
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-white">No projects found</h3>
            <p class="text-xs text-zinc-400 max-w-sm mx-auto">
                <?= $statusFilter === 'all' ? 'Create your first project to organize milestone goals.' : 'No projects found with status "' . e($statusFilter) . '".' ?>
            </p>
            <button type="button" onclick="openCreateProjectModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Create project</span>
            </button>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5 w-full">
            <?php foreach ($projects as $project): ?>
                <?php 
                    $tot = (int)$project['total_tasks'];
                    $comp = (int)$project['completed_tasks'];
                    $pct = ($tot > 0) ? (int)round(($comp / $tot) * 100) : 0;
                ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 flex flex-col justify-between hover:shadow-md transition-all group">
                    <div class="space-y-3">
                        <!-- Top meta -->
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <?php
                                    $pScope = $project['project_scope'] ?? 'personal';
                                    $scopeLabels = ['personal' => 'Own', 'freelance' => 'Freelance', 'company' => 'Company'];
                                    $scopeBadgeClass = $pScope === 'freelance'
                                        ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                        : ($pScope === 'company'
                                            ? 'bg-zinc-200/80 dark:bg-zinc-700/70 text-zinc-700 dark:text-zinc-200'
                                            : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400');
                                    $scopeDisplay = ($scopeLabels[$pScope] ?? 'Own') . (!empty($project['client_name']) ? ' · ' . $project['client_name'] : '');
                                ?>
                                <span class="text-[10px] font-mono font-medium px-2 py-0.5 rounded-full <?= $scopeBadgeClass ?>">
                                    <?= e($scopeDisplay) ?>
                                </span>
                                <span class="text-[10px] font-mono font-medium px-2 py-0.5 rounded-full <?= $project['status'] === 'in_progress' ? 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400' : ($project['status'] === 'completed' ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-500') ?>">
                                    <?= str_replace('_', ' ', e($project['status'])) ?>
                                </span>
                                <?php if (($project['project_type'] ?? 'software') === 'hardware'): ?>
                                    <span class="text-[10px] font-mono font-semibold px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 flex items-center gap-1">
                                        <i data-lucide="cpu" class="w-2.5 h-2.5"></i> Hardware
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if ($project['priority'] === 'high'): ?>
                                <span class="text-[10px] font-mono text-rose-600 font-semibold flex items-center gap-1">
                                    <i data-lucide="flag" class="w-3 h-3"></i> high
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- Title and description -->
                        <div>
                            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white group-hover:underline">
                                <a href="project-detail.php?id=<?= urlencode($project['id']) ?>">
                                    <?= e($project['name']) ?>
                                </a>
                            </h3>
                            <?php if (!empty($project['description'])): ?>
                                <p class="text-xs text-zinc-400 mt-1 line-clamp-2">
                                    <?= e($project['description']) ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <!-- Resume Next Action Banner (Borderless Inset) -->
                        <?php if (!empty($project['resume_next_action'])): ?>
                            <div class="p-2.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-0.5">
                                <div class="text-[10px] font-medium text-emerald-600 dark:text-emerald-400 flex items-center gap-1">
                                    <i data-lucide="arrow-right-circle" class="w-3 h-3"></i>
                                    <span>Next action</span>
                                </div>
                                <div class="text-xs text-zinc-700 dark:text-zinc-300 line-clamp-2">
                                    <?= e($project['resume_next_action']) ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Tasks Progress (Monospace) -->
                        <div class="space-y-1 pt-1">
                            <div class="flex justify-between text-[11px] font-mono text-zinc-400">
                                <span><?= $comp ?> / <?= $tot ?> tasks<?php if ((int)($project['total_parts'] ?? 0) > 0): ?> &middot; <?= (int)$project['collected_parts'] ?>/<?= (int)$project['total_parts'] ?> parts<?php endif; ?></span>
                                <span class="font-semibold text-zinc-700 dark:text-zinc-300"><?= $pct ?>%</span>
                            </div>
                            <div class="w-full bg-zinc-100 dark:bg-zinc-800 h-1.5 rounded-full overflow-hidden">
                                <div class="bg-zinc-700 dark:bg-zinc-200 h-1.5 rounded-full transition-all" style="width: <?= $pct ?>%"></div>
                            </div>
                        </div>

                        <!-- Last session snippet -->
                        <?php if (!empty($project['latest_session_summary'])): ?>
                            <div class="text-[11px] text-zinc-400 pt-1 border-t border-zinc-100 dark:border-zinc-800/60 truncate">
                                <span class="font-medium text-zinc-500">Session:</span> <?= e($project['latest_session_summary']) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Bottom Bar -->
                    <div class="pt-3 mt-3 border-t border-zinc-100 dark:border-zinc-800/60 flex items-center justify-between">
                        <a href="project-detail.php?id=<?= urlencode($project['id']) ?>" class="text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white flex items-center gap-1 transition">
                            <span>Open details</span>
                            <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                        </a>

                        <button type="button" onclick="openLogSessionModal('<?= e($project['id']) ?>')" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-600 flex items-center justify-center transition-colors cursor-pointer" title="Log session">
                            <i data-lucide="history" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Create Project Modal (Borderless Dialog with Soft Shadow) -->
<div id="create-project-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeCreateProjectModal()">
    <div class="relative w-full max-w-lg rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Create new project</h3>
            <button type="button" onclick="closeCreateProjectModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=create_project" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="projects.php">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Project name</label>
                <input type="text" name="name" required placeholder="e.g. Website API Redesign" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none focus:bg-zinc-100 dark:focus:bg-[#202023] transition-colors">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Ownership</label>
                    <select name="project_scope" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="personal" <?= $scopeFilter === 'personal' ? 'selected' : '' ?>>My Own Project</option>
                        <option value="freelance" <?= $scopeFilter === 'freelance' ? 'selected' : '' ?>>Freelance / Client</option>
                        <option value="company" <?= $scopeFilter === 'company' ? 'selected' : '' ?>>Company / Work</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Client / Company (opt)</label>
                    <input type="text" name="client_name" placeholder="e.g. Acme Corp, Upwork" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Project type</label>
                    <select name="project_type" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="software">Software / App</option>
                        <option value="hardware">Hardware Build</option>
                        <option value="research">Research</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Priority</label>
                    <select name="priority" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="medium">Normal</option>
                        <option value="high">High</option>
                        <option value="low">Low</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category</label>
                    <input type="text" name="category" placeholder="e.g. Robotics, IoT" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">First immediate next action</label>
                <input type="text" name="resume_next_action" placeholder="What is the first step?" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Description</label>
                <textarea name="description" rows="2" placeholder="Goals and deliverables..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeCreateProjectModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-600 transition cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                    Create project
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateProjectModal() {
        document.getElementById('create-project-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeCreateProjectModal() {
        document.getElementById('create-project-modal').classList.add('hidden');
    }
</script>
