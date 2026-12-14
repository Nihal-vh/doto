<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Goals &amp; Targets
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Track short-shot sprints and long-shot horizons — weight gain, hardware builds, and personal milestones.
            </p>
        </div>
        <button type="button" onclick="openCreateGoalModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer self-start sm:self-auto">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>New goal</span>
        </button>
    </div>

    <!-- Horizon Filter Pills -->
    <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] shadow-card overflow-x-auto self-start sm:self-auto">
        <?php
            $tabs = [
                'all' => 'Active (' . $counts['all'] . ')',
                'short' => 'Short-shot (' . $counts['short'] . ')',
                'long' => 'Long-shot (' . $counts['long'] . ')',
                'achieved' => 'Achieved (' . $counts['achieved'] . ')',
            ];
            foreach ($tabs as $k => $lbl):
                $isActive = ($filter === $k);
        ?>
            <a href="goals.php?filter=<?= $k ?>" class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $isActive ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900 shadow-2xs' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                <?= $lbl ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Goals Grid -->
    <?php if (empty($goals)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-10 text-center space-y-3">
            <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                <i data-lucide="target" class="w-4 h-4"></i>
            </div>
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-white">No goals here yet</h3>
            <p class="text-xs text-zinc-400 max-w-sm mx-auto">
                Create a short-shot sprint or long-shot target like weight gain, hardware builds, or savings.
            </p>
            <button type="button" onclick="openCreateGoalModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Create goal</span>
            </button>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-5 w-full items-start">
            <?php foreach ($goals as $g): ?>
                <?php
                    $items = $goalItemsMap[$g['id']] ?? [];
                    $hasMetric = $g['target_value'] !== null;
                    $metricPct = 0;
                    if ($hasMetric) {
                        $start = $g['start_value'] !== null ? (float)$g['start_value'] : 0.0;
                        $curr = $g['current_value'] !== null ? (float)$g['current_value'] : $start;
                        $target = (float)$g['target_value'];
                        $span = $target - $start;
                        if (abs($span) > 0.0001) {
                            $metricPct = (int)max(0, min(100, round((($curr - $start) / $span) * 100)));
                        } elseif ($curr >= $target) {
                            $metricPct = 100;
                        }
                    }

                    $catLabels = [
                        'health' => 'Health & Body',
                        'hardware' => 'Hardware',
                        'career' => 'Career',
                        'finance' => 'Finance',
                        'learning' => 'Learning',
                        'personal' => 'Personal',
                        'general' => 'General',
                    ];
                    $catLabel = $catLabels[$g['category']] ?? ucfirst($g['category']);
                ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 space-y-4">
                    <!-- Top Badges & Actions -->
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold <?= $g['horizon'] === 'long' ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300' ?>">
                                <?= $g['horizon'] === 'long' ? 'Long-shot' : 'Short-shot' ?>
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-zinc-100/80 dark:bg-[#202023] text-zinc-500 dark:text-zinc-400">
                                <?= e($catLabel) ?>
                            </span>
                            <?php if ($g['status'] === 'achieved'): ?>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                    Achieved
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="flex items-center gap-1 shrink-0">
                            <button type="button"
                                    data-goal="<?= e(json_encode([
                                        'id' => $g['id'],
                                        'title' => $g['title'],
                                        'description' => $g['description'] ?? '',
                                        'horizon' => $g['horizon'] ?? 'short',
                                        'category' => $g['category'] ?? 'general',
                                        'status' => $g['status'] ?? 'active',
                                        'start_value' => $g['start_value'],
                                        'current_value' => $g['current_value'],
                                        'target_value' => $g['target_value'],
                                        'unit' => $g['unit'] ?? '',
                                        'target_date' => $g['target_date'] ?? '',
                                        'project_id' => $g['project_id'] ?? '',
                                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                                    onclick="openEditGoalModal(JSON.parse(this.dataset.goal))"
                                    class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-600 flex items-center justify-center cursor-pointer transition"
                                    title="Edit goal">
                                <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                            </button>
                            <form action="actions.php?action=toggle_goal_status" method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($g['id']) ?>">
                                <input type="hidden" name="status" value="<?= $g['status'] === 'achieved' ? 'active' : 'achieved' ?>">
                                <input type="hidden" name="redirect_to" value="goals.php?filter=<?= urlencode($filter) ?>">
                                <button type="submit" class="w-7 h-7 rounded-lg flex items-center justify-center cursor-pointer transition <?= $g['status'] === 'achieved' ? 'text-emerald-600 bg-emerald-50 dark:bg-emerald-950/40' : 'text-zinc-400 hover:text-emerald-600 hover:bg-zinc-100 dark:hover:bg-zinc-600' ?>" title="<?= $g['status'] === 'achieved' ? 'Reopen goal' : 'Mark achieved' ?>">
                                    <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                                </button>
                            </form>
                            <form action="actions.php?action=delete_goal" method="POST" onsubmit="return confirm('Delete this goal?');">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($g['id']) ?>">
                                <input type="hidden" name="redirect_to" value="goals.php?filter=<?= urlencode($filter) ?>">
                                <button type="submit" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30 flex items-center justify-center cursor-pointer transition" title="Delete goal">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Title & Context -->
                    <div class="space-y-1">
                        <h3 class="text-sm font-semibold text-zinc-900 dark:text-white leading-snug">
                            <?= e($g['title']) ?>
                        </h3>
                        <?php if (!empty($g['description'])): ?>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">
                                <?= e($g['description']) ?>
                            </p>
                        <?php endif; ?>
                        <div class="flex flex-wrap items-center gap-2.5 pt-0.5 text-[11px] text-zinc-400 font-mono">
                            <?php if (!empty($g['target_date'])): ?>
                                <span class="flex items-center gap-1">
                                    <i data-lucide="calendar" class="w-3 h-3"></i>
                                    <?= formatDate($g['target_date'], 'M j, Y') ?>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($g['project_name'])): ?>
                                <a href="project-detail.php?id=<?= urlencode($g['project_id']) ?>" class="flex items-center gap-1 hover:text-zinc-800 dark:hover:text-zinc-200 underline underline-offset-2">
                                    <i data-lucide="folder" class="w-3 h-3"></i>
                                    <?= e($g['project_name']) ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Measurable Metric Tracker (e.g. Weight Gain 58 -> 62.5 / 70 kg) -->
                    <?php if ($hasMetric): ?>
                        <?php
                            $u = $g['unit'] ? ' ' . e($g['unit']) : '';
                            $currDisplay = rtrim(rtrim(number_format((float)($g['current_value'] ?? 0), 2, '.', ''), '0'), '.');
                            $targetDisplay = rtrim(rtrim(number_format((float)$g['target_value'], 2, '.', ''), '0'), '.');
                            $startDisplay = $g['start_value'] !== null ? rtrim(rtrim(number_format((float)$g['start_value'], 2, '.', ''), '0'), '.') : null;
                        ?>
                        <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-2.5">
                            <div class="flex items-baseline justify-between gap-2">
                                <div class="text-xs font-mono text-zinc-700 dark:text-zinc-200">
                                    <span class="font-bold text-sm"><?= $currDisplay ?></span>
                                    <span class="text-zinc-400">/ <?= $targetDisplay . $u ?></span>
                                    <?php if ($startDisplay !== null): ?>
                                        <span class="text-[10px] text-zinc-400 ml-1">(from <?= $startDisplay . $u ?>)</span>
                                    <?php endif; ?>
                                </div>
                                <span class="text-xs font-mono font-semibold text-zinc-900 dark:text-white"><?= $metricPct ?>%</span>
                            </div>

                            <div class="w-full bg-zinc-200 dark:bg-zinc-700 h-1.5 rounded-full overflow-hidden">
                                <div class="bg-zinc-700 dark:bg-zinc-200 h-1.5 rounded-full transition-all duration-300" style="width: <?= $metricPct ?>%"></div>
                            </div>

                            <form action="actions.php?action=update_goal_progress" method="POST" class="flex items-center gap-2 pt-0.5">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($g['id']) ?>">
                                <input type="hidden" name="redirect_to" value="goals.php?filter=<?= urlencode($filter) ?>">
                                <input type="number" step="any" name="current_value" value="<?= e((string)($g['current_value'] ?? '')) ?>" placeholder="New value" class="flex-1 min-w-0 bg-white dark:bg-[#18181b] rounded-lg px-2.5 py-1.5 text-xs font-mono text-zinc-900 dark:text-white border-0 focus:outline-none">
                                <button type="submit" class="px-3 py-1.5 rounded-lg text-[11px] font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 cursor-pointer shrink-0">
                                    Log <?= $g['unit'] ? e($g['unit']) : 'progress' ?>
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <!-- Steps / Parts Checklist -->
                    <div class="pt-2 border-t border-zinc-100 dark:border-zinc-800/60 space-y-2">
                        <?php if (!empty($items)): ?>
                            <div class="space-y-1">
                                <?php foreach ($items as $gi): ?>
                                    <div class="flex items-center justify-between gap-2 py-1 px-1.5 rounded-lg hover:bg-zinc-50 dark:hover:bg-zinc-800/40 group">
                                        <div class="flex items-center gap-2 min-w-0 flex-1">
                                            <form action="actions.php?action=toggle_goal_item" method="POST">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="id" value="<?= e($gi['id']) ?>">
                                                <input type="hidden" name="completed" value="<?= $gi['completed'] ? '0' : '1' ?>">
                                                <input type="hidden" name="redirect_to" value="goals.php?filter=<?= urlencode($filter) ?>">
                                                <button type="submit" class="w-4 h-4 rounded-md flex items-center justify-center cursor-pointer transition <?= $gi['completed'] ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900' : 'border border-zinc-300 dark:border-zinc-600' ?>">
                                                    <?php if ($gi['completed']): ?>
                                                        <i data-lucide="check" class="w-2.5 h-2.5"></i>
                                                    <?php endif; ?>
                                                </button>
                                            </form>
                                            <span class="text-xs truncate <?= $gi['completed'] ? 'line-through text-zinc-400' : 'text-zinc-700 dark:text-zinc-200' ?>">
                                                <?= e($gi['title']) ?>
                                            </span>
                                            <?php if ($gi['item_type'] === 'part'): ?>
                                                <span class="text-[9px] font-mono px-1.5 py-0.2 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-500 shrink-0">
                                                    part &times;<?= (int)$gi['quantity'] ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <form action="actions.php?action=delete_goal_item" method="POST" class="opacity-70 sm:opacity-0 group-hover:opacity-100 transition">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="id" value="<?= e($gi['id']) ?>">
                                            <input type="hidden" name="redirect_to" value="goals.php?filter=<?= urlencode($filter) ?>">
                                            <button type="submit" class="p-1 text-zinc-400 hover:text-rose-500 cursor-pointer">
                                                <i data-lucide="x" class="w-3 h-3"></i>
                                            </button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Quick Add Step / Part -->
                        <form action="actions.php?action=create_goal_item" method="POST" class="flex items-center gap-1.5 pt-1">
                            <?= csrfField() ?>
                            <input type="hidden" name="goal_id" value="<?= e($g['id']) ?>">
                            <input type="hidden" name="redirect_to" value="goals.php?filter=<?= urlencode($filter) ?>">
                            <input type="text" name="title" required placeholder="+ Add step or part..." class="flex-1 min-w-0 px-2.5 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white border-0 focus:outline-none">
                            <select name="item_type" class="px-2 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-[11px] text-zinc-600 dark:text-zinc-300 border-0 focus:outline-none">
                                <option value="step">Step</option>
                                <option value="part">Part</option>
                            </select>
                            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer shrink-0">
                                Add
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Modal: Create / Edit Goal (Bottom Sheet on Mobile) -->
<div id="create-goal-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeCreateGoalModal()">
    <div class="relative w-full max-w-lg rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="goal-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">Create goal</h3>
            <button type="button" onclick="closeCreateGoalModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="goal-modal-form" action="actions.php?action=create_goal" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="goal-field-id" value="">
            <input type="hidden" name="redirect_to" value="goals.php?filter=<?= urlencode($filter) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Goal title</label>
                <input type="text" name="title" id="goal-field-title" required placeholder="e.g. Reach 70 kg weight gain or Build Custom Drone" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Horizon</label>
                    <select name="horizon" id="goal-field-horizon" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="short">Short-shot goal</option>
                        <option value="long">Long-shot goal</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category</label>
                    <select name="category" id="goal-field-category" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="health">Health &amp; Weight</option>
                        <option value="hardware">Hardware Build</option>
                        <option value="career">Career</option>
                        <option value="finance">Finance</option>
                        <option value="learning">Learning</option>
                        <option value="personal">Personal</option>
                        <option value="general" selected>General</option>
                    </select>
                </div>
            </div>

            <div id="goal-status-wrap" class="hidden">
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Status</label>
                <select name="status" id="goal-field-status" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                    <option value="active">Active</option>
                    <option value="achieved">Achieved</option>
                    <option value="paused">Paused</option>
                </select>
            </div>

            <!-- Optional Measurable Tracker -->
            <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-2.5">
                <div class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Measurable target (optional — great for weight, savings, reps)</div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    <div>
                        <label class="block text-[10px] text-zinc-400 mb-1">Start</label>
                        <input type="number" step="any" name="start_value" id="goal-field-start" placeholder="58" class="w-full bg-white dark:bg-[#18181b] text-xs font-mono text-zinc-900 dark:text-white rounded-lg px-2.5 py-1.5 border-0 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] text-zinc-400 mb-1">Current</label>
                        <input type="number" step="any" name="current_value" id="goal-field-current" placeholder="62" class="w-full bg-white dark:bg-[#18181b] text-xs font-mono text-zinc-900 dark:text-white rounded-lg px-2.5 py-1.5 border-0 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] text-zinc-400 mb-1">Target</label>
                        <input type="number" step="any" name="target_value" id="goal-field-target" placeholder="70" class="w-full bg-white dark:bg-[#18181b] text-xs font-mono text-zinc-900 dark:text-white rounded-lg px-2.5 py-1.5 border-0 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] text-zinc-400 mb-1">Unit</label>
                        <input type="text" name="unit" id="goal-field-unit" placeholder="kg, $, hrs" class="w-full bg-white dark:bg-[#18181b] text-xs text-zinc-900 dark:text-white rounded-lg px-2.5 py-1.5 border-0 focus:outline-none">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Target date (optional)</label>
                    <input type="date" name="target_date" id="goal-field-date" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <?php if (!empty($userProjects)): ?>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Link project (optional)</label>
                    <select name="project_id" id="goal-field-project" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="">None</option>
                        <?php foreach ($userProjects as $up): ?>
                            <option value="<?= e($up['id']) ?>"><?= e($up['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Notes / Why it matters (optional)</label>
                <textarea name="description" id="goal-field-description" rows="2" placeholder="Calorie surplus 3000kcal/day, 4x gym..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeCreateGoalModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" id="goal-modal-submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs cursor-pointer">Save goal</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateGoalModal() {
        const form = document.getElementById('goal-modal-form');
        form.action = 'actions.php?action=create_goal';
        form.reset();
        document.getElementById('goal-field-id').value = '';
        document.getElementById('goal-modal-title').innerText = 'Create goal';
        document.getElementById('goal-modal-submit').innerText = 'Save goal';
        document.getElementById('goal-status-wrap').classList.add('hidden');
        document.getElementById('create-goal-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function openEditGoalModal(goal) {
        const form = document.getElementById('goal-modal-form');
        form.action = 'actions.php?action=update_goal';
        document.getElementById('goal-field-id').value = goal.id || '';
        document.getElementById('goal-field-title').value = goal.title || '';
        document.getElementById('goal-field-horizon').value = goal.horizon || 'short';
        document.getElementById('goal-field-category').value = goal.category || 'general';
        document.getElementById('goal-field-status').value = goal.status || 'active';
        document.getElementById('goal-field-start').value = goal.start_value !== null && goal.start_value !== undefined ? goal.start_value : '';
        document.getElementById('goal-field-current').value = goal.current_value !== null && goal.current_value !== undefined ? goal.current_value : '';
        document.getElementById('goal-field-target').value = goal.target_value !== null && goal.target_value !== undefined ? goal.target_value : '';
        document.getElementById('goal-field-unit').value = goal.unit || '';
        document.getElementById('goal-field-date').value = goal.target_date || '';
        const projEl = document.getElementById('goal-field-project');
        if (projEl) projEl.value = goal.project_id || '';
        document.getElementById('goal-field-description').value = goal.description || '';

        document.getElementById('goal-modal-title').innerText = 'Edit goal';
        document.getElementById('goal-modal-submit').innerText = 'Update goal';
        document.getElementById('goal-status-wrap').classList.remove('hidden');
        document.getElementById('create-goal-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeCreateGoalModal() {
        document.getElementById('create-goal-modal').classList.add('hidden');
    }
</script>
